<?php

namespace App\Filament\Pages\Pharmacy;

use App\Services\Pharmacy\Pharmacy;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** ফার্মেসির সেটিং: প্রেসক্রিপশন, লাইসেন্স, POS, ফেরতের দিন, রিমাইন্ডার */
class PharmacySettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';
    protected static ?string $title = 'Pharmacy settings';
    protected static ?string $slug = 'pharmacy/settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    private const KEYS = [Pharmacy::NEED_RX => '1', Pharmacy::LICENCE => '', Pharmacy::ADD_AS => 'strip', Pharmacy::RETURN_DAYS => 90, Pharmacy::REFILL_SMS => '0', Pharmacy::REFILL_DAYS => 3];

    public static function canAccess(): bool
    {
        return Pharmacy::on() && Permissions::can('pharmacy_setup', 'edit');
    }

    private static function f(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function mount(SettingsRepository $s): void
    {
        $this->form->fill(collect(self::KEYS)->mapWithKeys(fn ($d, $k) => [self::f($k) => $s->get($k, $d)])->all());
    }

    public function form(Form $form): Form
    {
        $f = fn (string $k) => self::f($k);

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Counter')->columns(2)->schema([
                Forms\Components\TextInput::make($f(Pharmacy::LICENCE))->label('Drug licence number')->maxLength(80)->helperText('Printed on receipts and invoices. Leave empty to print nothing.'),
                Forms\Components\Radio::make($f(Pharmacy::ADD_AS))->label('One press in POS adds')->options(['strip' => 'One strip', 'piece' => 'One piece'])->required(),
                Forms\Components\Toggle::make($f(Pharmacy::NEED_RX))->label('Doctor and patient are needed for prescription medicines')->columnSpanFull()
                    ->helperText('On: a bill with a prescription medicine cannot be finished without the doctor\'s and the patient\'s name. Check the rule for your shop with DGDA.'),
            ]),
            Forms\Components\Section::make('Expiry')->schema([
                Forms\Components\TextInput::make($f(Pharmacy::RETURN_DAYS))->label('Show for return this many days before expiry')->integer()->minValue(1)->maxValue(720)->required()->helperText('Most companies take medicines back only some months before the expiry date.'),
            ]),
            Forms\Components\Section::make('Regular patients')->columns(2)->schema([
                Forms\Components\Toggle::make($f(Pharmacy::REFILL_SMS))->label('Send refill reminder SMS by itself')->inline(false)->helperText('Only to patients who agreed. The SMS never has the name of the medicine. Every day at 10:45 am. Costs SMS balance.'),
                Forms\Components\TextInput::make($f(Pharmacy::REFILL_DAYS))->label('How many days before it finishes')->integer()->minValue(0)->maxValue(30)->required(),
            ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        foreach (self::KEYS as $k => $_) {
            $v = $d[self::f($k)] ?? null;
            $s->set($k, is_bool($v) ? ($v ? '1' : '0') : trim((string) $v));
        }
        Notification::make()->title('Saved')->success()->send();
    }
}
