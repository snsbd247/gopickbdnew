<?php

namespace App\Filament\Pages\Garage;

use App\Services\Garage\Garage;
use App\Services\Repair\Repairs;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** গ্যারেজের সেটিং: অনুমতি, চেকলিস্ট, বে, পরের সার্ভিস, রিমাইন্ডার, কমিশন */
class GarageSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';
    protected static ?string $title = 'Garage settings';
    protected static ?string $slug = 'garage/settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    private const PLAIN = [Garage::NEED_APPROVAL => '1', Garage::NEXT_KM => 3000, Garage::NEXT_DAYS => 90, Garage::COMMISSION => 0, Garage::REMIND => '0', Garage::REMIND_DAYS => 7, Repairs::READY_SMS => '1', Repairs::TERMS => ''];

    private const LISTS = [Garage::ITEMS => Garage::DEFAULT_ITEMS, Garage::CHECKLIST => Garage::DEFAULT_CHECKLIST, Garage::BAYS => []];

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::can('garage_setup', 'edit');
    }

    public function mount(): void
    {
        $s = app(SettingsRepository::class);
        $g = app(Garage::class);
        $this->form->fill(collect(self::PLAIN)->mapWithKeys(fn ($d, $k) => [self::f($k) => $s->get($k, $d)])->all() + collect(self::LISTS)->mapWithKeys(fn ($d, $k) => [self::f($k) => $g->list($k, $d)])->all());
    }

    /** সেটিং key → ফর্মের ঘর (বিন্দু থাকলে Livewire ভেতরে ঢোকে) */
    private static function f(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function form(Form $form): Form
    {
        $f = fn (string $k) => self::f($k);

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Estimate and approval')->schema([
                Forms\Components\Toggle::make($f(Garage::NEED_APPROVAL))->label('The customer must approve before work starts')
                    ->helperText('On: work cannot start and parts cannot be taken until the customer approves (from the SMS link, on the phone or at the garage). A new work or a higher price asks again.'),
                Forms\Components\Textarea::make($f(Repairs::TERMS))->label('Terms on the job card and bill')->rows(3)->maxLength(1000),
            ]),
            Forms\Components\Section::make('Check-in and final check')->columns(2)->schema([
                Forms\Components\TagsInput::make($f(Garage::ITEMS))->label('Things to tick at check-in')->placeholder('Type and press Enter')->reorderable(),
                Forms\Components\TagsInput::make($f(Garage::CHECKLIST))->label('Final check list')->placeholder('Type and press Enter')->reorderable()->helperText('A card cannot be marked Ready until all of these are ticked.'),
                Forms\Components\TagsInput::make($f(Garage::BAYS))->label('Bays')->placeholder('Bay 1, Lift, Wash...')->reorderable()->helperText('Shown on the work board. Leave empty if you do not use bays.'),
                Forms\Components\Toggle::make($f(Repairs::READY_SMS))->label('“Vehicle is ready” SMS is on by default')->inline(false),
            ]),
            Forms\Components\Section::make('Next service and reminders')->columns(2)->schema([
                Forms\Components\TextInput::make($f(Garage::NEXT_KM))->label('Next service after (km)')->integer()->minValue(0)->maxValue(100000)->helperText('Filled in on the bill; can be changed there. 0 = leave empty.'),
                Forms\Components\TextInput::make($f(Garage::NEXT_DAYS))->label('Next service after (days)')->integer()->minValue(0)->maxValue(1000),
                Forms\Components\Toggle::make($f(Garage::REMIND))->label('Send reminder SMS by itself')->inline(false)->helperText('Service, fitness, tax token and insurance. Once for each date, every day at 11 am. Costs SMS balance.'),
                Forms\Components\TextInput::make($f(Garage::REMIND_DAYS))->label('How many days before')->integer()->minValue(0)->maxValue(60)->required(),
            ]),
            Forms\Components\Section::make('Mechanics')->schema([
                Forms\Components\TextInput::make($f(Garage::COMMISSION))->label('Commission on labour (%)')->numeric()->minValue(0)->maxValue(100)
                    ->helperText('For finished work, added to the payslip (module HRM). A different rate can be set for a work in Work list. 0 = no commission. The mechanic needs a login that is linked to the employee.'),
            ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        foreach (self::PLAIN as $k => $_) {
            $v = $d[self::f($k)] ?? null;
            $s->set($k, is_bool($v) ? ($v ? '1' : '0') : ($v === null ? '' : (string) $v));
        }
        foreach (self::LISTS as $k => $_) {
            $s->set($k, json_encode(array_values($d[self::f($k)] ?? []), JSON_UNESCAPED_UNICODE));
        }
        Notification::make()->title('Saved')->success()->send();
    }
}
