<?php

namespace App\Filament\Pages;

use App\Services\Accounting\AccountingException;
use App\Services\Accounting\AccountingReports;
use App\Services\Accounting\Ledger;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** হিসাবের সেটিং (ফেজ ১০): লক তারিখ, অর্থবছর, COD কোথায় জমা, VAT, বছর ক্লোজিং */
class AccountingSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-8-tooth';
    protected static ?string $title = 'Accounting settings';
    protected static ?string $slug = 'accounting/settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    private const KEYS = [
        'lock_date' => Ledger::LOCK_KEY, 'fy_start_month' => 'accounting.fy_start_month', 'cod_account' => 'accounting.cod_account',
        'vat_enabled' => 'tax.vat_enabled', 'vat_rate' => 'tax.vat_rate', 'vat_inclusive' => 'tax.vat_inclusive',
    ];

    public static function canAccess(): bool
    {
        return Modules::enabled('accounting') && (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(SettingsRepository $s): void
    {
        $this->form->fill([
            'lock_date' => $s->get(self::KEYS['lock_date']),
            'fy_start_month' => (int) ($s->get(self::KEYS['fy_start_month'], 7) ?: 7),
            'cod_account' => $s->get(self::KEYS['cod_account'], 'bank'),
            'vat_enabled' => (bool) $s->get(self::KEYS['vat_enabled']),
            'vat_rate' => $s->get(self::KEYS['vat_rate'], 0),
            'vat_inclusive' => (string) $s->get(self::KEYS['vat_inclusive'], '1') !== '0',
        ]);
    }

    public function form(Form $form): Form
    {
        $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all();

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Books')->columns(3)->schema([
                Forms\Components\DatePicker::make('lock_date')->label('Books locked up to')->native(false)
                    ->helperText('No entry can be added, changed or deleted on or before this date. Fix mistakes with a correcting entry.'),
                Forms\Components\Select::make('fy_start_month')->label('Financial year starts in')->options($months)->required()
                    ->helperText('Bangladesh: July (July–June).'),
                Forms\Components\Select::make('cod_account')->label('Courier COD money goes into')->required()
                    ->options(['bank' => 'Bank', 'bkash' => 'bKash', 'cash' => 'Cash in hand']),
            ]),
            Forms\Components\Section::make('VAT')->columns(3)
                ->description('Off by default. Turn on only if your business is VAT-registered — ask your accountant for the rate.')
                ->schema([
                    Forms\Components\Toggle::make('vat_enabled')->label('Charge VAT')->live(),
                    Forms\Components\TextInput::make('vat_rate')->label('VAT rate')->numeric()->minValue(0)->maxValue(100)->suffix('%')
                        ->required(fn (Forms\Get $get) => (bool) $get('vat_enabled')),
                    Forms\Components\Toggle::make('vat_inclusive')->label('Product prices already include VAT')
                        ->helperText('On: VAT is taken out of the price (total does not change). Off: VAT is added on top at checkout.'),
                ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        $state = $this->form->getState();
        $s->set(self::KEYS['lock_date'], $state['lock_date'] ?: null);
        $s->set(self::KEYS['fy_start_month'], (string) $state['fy_start_month']);
        $s->set(self::KEYS['cod_account'], $state['cod_account']);
        $s->set(self::KEYS['vat_enabled'], $state['vat_enabled'] ? '1' : null);
        $s->set(self::KEYS['vat_rate'], (string) (float) ($state['vat_rate'] ?? 0));
        $s->set(self::KEYS['vat_inclusive'], $state['vat_inclusive'] ? '1' : '0');
        Notification::make()->title('Accounting settings saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('opening')->label('Opening balances')->icon('heroicon-o-flag')->color('gray')->url(OpeningBalances::getUrl()),
            Action::make('close')->label('Close financial year')->icon('heroicon-o-lock-closed')->color('gray')
                ->form([Forms\Components\DatePicker::make('year_end')->label('Year ends on')->required()->native(false)
                    ->default(fn () => AccountingReports::fiscalYearStart()->subDay()->toDateString())])
                ->modalDescription('Moves this year\'s profit or loss into Retained earnings and locks the books up to that date. This cannot be undone from the screen.')
                ->action(function (array $data) {
                    try {
                        $e = app(AccountingReports::class)->closeYear($data['year_end']);
                        $this->form->fill(array_merge($this->data, ['lock_date' => $data['year_end']]));
                        Notification::make()->title('Year closed'.($e ? ' — '.$e->entry_no : ''))->success()->send();
                    } catch (AccountingException $ex) {
                        Notification::make()->title($ex->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
