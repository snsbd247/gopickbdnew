<?php

namespace App\Filament\Pages\Emi;

use App\Services\Emi\Emi;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** কিস্তির সেটিং: জরিমানা, আগের SMS, চুক্তির শর্ত */
class EmiSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';
    protected static ?string $title = 'EMI settings';
    protected static ?string $slug = 'emi-settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    private const KEYS = [Emi::LATE_FEE => 0, Emi::GRACE => 5, Emi::REMIND => '0', Emi::REMIND_DAYS => 3, Emi::TERMS => ''];

    public static function canAccess(): bool
    {
        return Emi::on() && Permissions::can('emi', 'edit');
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
            Forms\Components\Section::make('Late fine')->columns(2)->description('Used for new EMI. Each EMI can have its own.')->schema([
                Forms\Components\TextInput::make($f(Emi::LATE_FEE))->label('Fine for a late instalment')->numeric()->minValue(0)->maxValue(100000)->prefix('৳')->required()->helperText('0 = no fine.'),
                Forms\Components\TextInput::make($f(Emi::GRACE))->label('Days allowed after the date')->integer()->minValue(0)->maxValue(60)->required(),
            ]),
            Forms\Components\Section::make('SMS')->columns(2)->schema([
                Forms\Components\Toggle::make($f(Emi::REMIND))->label('Send an SMS before the instalment date')->inline(false)->helperText('Every day at 10:15 am. Costs SMS balance. For the day itself and later, turn on automatic reminders in the Due book.'),
                Forms\Components\TextInput::make($f(Emi::REMIND_DAYS))->label('How many days before')->integer()->minValue(1)->maxValue(15)->required(),
            ]),
            Forms\Components\Section::make('Agreement')->schema([
                Forms\Components\Textarea::make($f(Emi::TERMS))->label('Terms printed on the agreement')->rows(6)->maxLength(3000),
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
