<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Report\MisReport;
use App\Support\SimpleXlsx;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MIS রিপোর্ট (মালিকের অনুমোদিত তালিকা, 2026-12-03): বিভাগ বেছে রিপোর্ট, তারিখ, প্রিন্ট, CSV, Excel।
 * Shareholder/ম্যানেজার/মালিক সব দেখে; ক্যাশিয়ার শুধু নিজের বিক্রির কয়েকটা রিপোর্ট।
 */
class MisReports extends Page
{
    protected static ?string $slug = 'mis-reports';

    protected static ?string $title = 'MIS Reports';

    protected static bool $shouldRegisterNavigation = false; // মেনু AdminNavigation থেকে

    protected static string $view = 'filament.pages.mis-reports';

    #[Url]
    public string $cat = 'summary';

    #[Url]
    public string $r = '';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return \App\Support\Permissions::allows($u, 'mis') || (\App\Support\Modules::enabled('pos') && \App\Support\Permissions::allows($u, 'my_sales'));
    }

    /** ক্যাশিয়ার হলে শুধু নিজের হিসাব */
    public static function ownOnly(): bool
    {
        return ! \App\Support\Permissions::can('mis');
    }

    public static function allowed(string $cat, string $slug): bool
    {
        return MisReport::exists($cat, $slug) && (! self::ownOnly() || in_array("$cat.$slug", MisReport::CASHIER_REPORTS, true));
    }

    /** এই ইউজারের জন্য বিভাগ => [slug => শিরোনাম] */
    public static function menu(): array
    {
        $out = [];
        foreach (MisReport::CATALOG as $cat => [, , $list]) {
            $ok = array_filter($list, fn ($slug) => self::allowed($cat, $slug), ARRAY_FILTER_USE_KEY);
            if ($ok) {
                $out[$cat] = $ok;
            }
        }

        return $out;
    }

    public function mount(): void
    {
        $this->from ??= now()->startOfMonth()->toDateString();
        $this->to ??= now()->toDateString();
        $this->normalise();
    }

    public function updated(): void
    {
        $this->normalise();
    }

    private function normalise(): void
    {
        $menu = self::menu();
        abort_if($menu === [], 403);
        if (! isset($menu[$this->cat])) {
            $this->cat = array_key_first($menu);
        }
        if (! isset($menu[$this->cat][$this->r])) {
            $this->r = array_key_first($menu[$this->cat]);
        }
    }

    public function preset(string $p): void
    {
        [$f, $t] = match ($p) {
            'today' => [now(), now()],
            '7d' => [now()->subDays(6), now()],
            'lastMonth' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'year' => [now()->startOfYear(), now()],
            default => [now()->startOfMonth(), now()],
        };
        $this->from = $f->toDateString();
        $this->to = $t->toDateString();
    }

    public function service(): MisReport
    {
        return new MisReport($this->from, $this->to, self::ownOnly() ? auth()->id() : null);
    }

    public function data(): array
    {
        return $this->service()->run($this->cat, $this->r);
    }

    public function getTitle(): string
    {
        return MisReport::title($this->cat, $this->r);
    }

    /** শিরোনামের নিচে: বিভাগ · তারিখ */
    public function getSubheading(): ?string
    {
        $f = \Carbon\Carbon::parse($this->from);
        $t = \Carbon\Carbon::parse($this->to);

        return 'MIS · '.(MisReport::CATALOG[$this->cat][0] ?? '').' · '.$f->format('d M Y').($f->isSameDay($t) ? '' : ' – '.$t->format('d M Y'))
            .(self::ownOnly() ? ' · your own sales only' : '');
    }

    private function fileName(string $ext): string
    {
        return 'mis-'.$this->cat.'-'.$this->r.'-'.$this->from.'-to-'.$this->to.'.'.$ext;
    }

    protected function getHeaderActions(): array
    {
        return [
            // A4 পাতা নতুন ট্যাবে, খুলেই প্রিন্ট/PDF ডায়ালগ
            Action::make('print')->label('PDF / Print')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('admin.mis.print', ['cat' => $this->cat, 'r' => $this->r, 'from' => $this->from, 'to' => $this->to, 'auto' => 1]))
                ->openUrlInNewTab(),
            Action::make('csv')->label('CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(function (): StreamedResponse {
                    $m = MisReport::matrix($this->data());

                    return response()->streamDownload(function () use ($m) {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        foreach ($m as $row) {
                            fputcsv($out, $row);
                        }
                        fclose($out);
                    }, $this->fileName('csv'), ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
            Action::make('xlsx')->label('Excel')->icon('heroicon-o-table-cells')
                ->action(function (): StreamedResponse {
                    $bin = SimpleXlsx::build(MisReport::matrix($this->data()), MisReport::title($this->cat, $this->r));

                    return response()->streamDownload(fn () => print ($bin), $this->fileName('xlsx'),
                        ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
                }),
        ];
    }
}
