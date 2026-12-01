<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Services\Report\ReportService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** রিপোর্ট: সেলস, সোর্স, ল্যান্ডিং পেজ, প্রোডাক্ট, কুরিয়ার, স্টাফ — তারিখ বেছে, CSV ডাউনলোড */
class Reports extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $navigationGroup = 'Reports';
    protected static ?string $title = 'Sales & profit';
    protected static ?string $navigationLabel = 'Sales & profit';
    protected static ?int $navigationSort = 1;
    protected static string $view = 'filament.pages.reports';

    public ?string $from = null;
    public ?string $to = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return (bool) ($u?->isSuperAdmin() || $u?->hasAnyRole([User::ROLE_MANAGER]));
    }

    public function mount(): void
    {
        $this->form->fill(['from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]);
    }

    public function form(Form $form): Form
    {
        return $form->columns(4)->schema([
            Forms\Components\DatePicker::make('from')->native(false)->live()->maxDate(now()),
            Forms\Components\DatePicker::make('to')->native(false)->live()->maxDate(now()),
            Forms\Components\Actions::make([
                Forms\Components\Actions\Action::make('today')->label('Today')->link()
                    ->action(fn () => $this->preset(now(), now())),
                Forms\Components\Actions\Action::make('7d')->label('Last 7 days')->link()
                    ->action(fn () => $this->preset(now()->subDays(6), now())),
                Forms\Components\Actions\Action::make('month')->label('This month')->link()
                    ->action(fn () => $this->preset(now()->startOfMonth(), now())),
                Forms\Components\Actions\Action::make('lastMonth')->label('Last month')->link()
                    ->action(fn () => $this->preset(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth())),
            ])->columnSpan(2)->verticallyAlignEnd(),
        ]);
    }

    private function preset($from, $to): void
    {
        $this->from = $from->toDateString();
        $this->to = $to->toDateString();
    }

    public function report(): ReportService
    {
        return new ReportService($this->from, $this->to);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Download CSV')->icon('heroicon-o-arrow-down-tray')
                ->action(function (): StreamedResponse {
                    $r = $this->report();
                    [$f, $t] = $r->range();

                    return response()->streamDownload(function () use ($r) {
                        $out = fopen('php://output', 'w');
                        fwrite($out, "\xEF\xBB\xBF");
                        $r->toCsv($out);
                        fclose($out);
                    }, 'report-'.$f->toDateString().'-to-'.$t->toDateString().'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
                }),
        ];
    }
}
