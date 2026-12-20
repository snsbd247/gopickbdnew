<?php

namespace App\Filament\Pages;

use App\Services\Accounting\Vat;
use App\Services\Vat\Mushak;
use App\Support\Permissions;
use Carbon\Carbon;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** VAT Mushak (মডিউল vat_mushak): মাসের 6.2 বিক্রি, 6.1 কেনা, 9.1-এর অঙ্ক — CSV আর প্রিন্ট */
class VatMushak extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-document-text';
    protected static ?string $title = 'VAT Mushak';
    protected static ?string $slug = 'vat-mushak';
    protected static string $view = 'filament.pages.vat-mushak';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $month = '';

    #[Url]
    public string $tab = 'summary';

    public static function canAccess(): bool
    {
        return Mushak::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
        if (! in_array($this->tab, ['summary', 'sales', 'purchases'], true)) {
            $this->tab = 'summary';
        }
    }

    /** @return array{0: Carbon, 1: Carbon} */
    public function range(): array
    {
        $m = preg_match('/^\d{4}-\d{2}$/', $this->month) ? Carbon::createFromFormat('Y-m-d', $this->month.'-01') : now();

        return [$m->copy()->startOfMonth(), $m->copy()->endOfMonth()];
    }

    public function vatOn(): bool
    {
        return app(Vat::class)->enabled();
    }

    public function bin(): ?string
    {
        return app(Mushak::class)->bin();
    }

    public function summary(): array
    {
        return app(Mushak::class)->summary(...$this->range());
    }

    public function sales()
    {
        return app(Mushak::class)->sales(...$this->range());
    }

    public function purchases()
    {
        return app(Mushak::class)->purchases(...$this->range());
    }

    public function csv(string $which): StreamedResponse
    {
        abort_unless(in_array($which, ['sales', 'purchases'], true), 404);
        [$from] = $this->range();
        $rows = $which === 'sales' ? $this->sales() : $this->purchases();
        $head = $which === 'sales'
            ? ['Date', 'Invoice no', 'Buyer', 'Buyer BIN', 'Value (excl. VAT)', 'VAT', 'Delivery', 'Total']
            : ['Date', 'Purchase no', 'Supplier invoice', 'Supplier', 'Supplier BIN', 'Value (excl. VAT)', 'VAT', 'Total'];

        return response()->streamDownload(function () use ($rows, $head, $which) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $head);
            foreach ($rows as $r) {
                fputcsv($out, $which === 'sales'
                    ? [$r['date']?->format('Y-m-d'), $r['no'], $r['buyer'], $r['bin'], $r['value'], $r['vat'], $r['delivery'], $r['total']]
                    : [$r['date']?->format('Y-m-d'), $r['no'], $r['invoice'], $r['supplier'], $r['bin'], $r['value'], $r['vat'], $r['total']]);
            }
            fclose($out);
        }, 'mushak-'.($which === 'sales' ? '6.2-sales' : '6.1-purchases').'-'.$from->format('Y-m').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
