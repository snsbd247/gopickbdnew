<?php

namespace App\Filament\Pages\Appointments;

use App\Models\User;
use App\Services\Appointments\Appointments;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** বুকিংয়ের সেটিং: সময়, ছুটি, অনলাইন বুকিং, SMS */
class AppointmentSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';
    protected static ?string $title = 'Booking settings';
    protected static ?string $slug = 'appointments/settings';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public static function canAccess(): bool
    {
        return Appointments::on() && Permissions::can('appointment_setup', 'edit');
    }

    private static function f(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function mount(): void
    {
        $a = app(Appointments::class);
        $data = collect(Appointments::DEFAULTS)->mapWithKeys(fn ($d, $k) => [self::f($k) => $a->get($k)])->all();
        foreach ($a->hours() as $d => $h) {
            $data['hours'][$d] = ['on' => $h !== null] + ($h ?? ['open' => '10:00', 'close' => '20:00', 'from' => null, 'to' => null]);
        }
        $this->form->fill($data + ['closed' => $a->closedDays()]);
    }

    public function form(Form $form): Form
    {
        $f = fn (string $k) => self::f($k);
        $time = fn (string $k, string $label) => Forms\Components\TextInput::make($k)->label($label)->type('time');

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Working hours')->schema(collect(self::DAYS)->map(fn ($name, $d) => Forms\Components\Grid::make(['default' => 2, 'md' => 5])->statePath("hours.{$d}")->schema([
                Forms\Components\Toggle::make('on')->label($name)->inline(false)->live()->columnSpan(['default' => 2, 'md' => 1]),
                ...array_map(fn ($x) => $x->visible(fn (Forms\Get $get) => (bool) $get('on')), [$time('open', 'Open')->required(), $time('close', 'Close')->required(), $time('from', 'Break from'), $time('to', 'Break to')]),
            ]))->values()->all()),
            Forms\Components\Section::make('Closed days')->description('Days when the shop is closed, or one person is away.'.(\App\Support\Modules::enabled('hrm') ? ' Approved leave in HRM counts by itself.' : ''))->schema([
                Forms\Components\Repeater::make('closed')->hiddenLabel()->columns(4)->defaultItems(0)->addActionLabel('Add closed day')->reorderable(false)->schema([
                    Forms\Components\DatePicker::make('from')->required()->native(false)->displayFormat('d M Y'),
                    Forms\Components\DatePicker::make('to')->label('To (if more than one day)')->native(false)->displayFormat('d M Y')->afterOrEqual('from'),
                    Forms\Components\Select::make('user_id')->label('Who')->placeholder('The whole shop')->options(fn () => User::where('type', User::TYPE_ADMIN)->visibleToStaff()->where('is_active', true)->orderBy('name')->pluck('name', 'id')),
                    Forms\Components\TextInput::make('note')->maxLength(120)->placeholder('Eid'),
                ]),
            ]),
            Forms\Components\Section::make('Booking')->columns(2)->schema([
                Forms\Components\TextInput::make($f(Appointments::STEP))->label('A booking can start every (minutes)')->integer()->minValue(5)->maxValue(240)->required(),
                Forms\Components\TextInput::make($f(Appointments::PLACES))->label('Bookings at the same time')->integer()->minValue(1)->maxValue(100)->required()->helperText('For services with no staff chosen.'),
                Forms\Components\Toggle::make($f(Appointments::ONLINE))->label('Customers can book online')->inline(false)->helperText('Page: '.url('/book')),
                Forms\Components\Toggle::make($f(Appointments::AUTO))->label('Online bookings are confirmed by themselves')->inline(false)->helperText('Off: you press Confirm on each booking.'),
                Forms\Components\Toggle::make($f(Appointments::OTP))->label('Check the mobile number with an SMS code')->inline(false)->helperText('Keeps fake bookings out. Each code costs one SMS.'),
                Forms\Components\TextInput::make($f(Appointments::NOTICE))->label('Book at least this many hours before')->numeric()->minValue(0)->maxValue(168)->required(),
                Forms\Components\TextInput::make($f(Appointments::DAYS))->label('Book up to how many days ahead')->integer()->minValue(1)->maxValue(120)->required(),
                Forms\Components\Textarea::make($f(Appointments::TEXT))->label('Text on the booking page')->rows(2)->maxLength(500),
            ]),
            Forms\Components\Section::make('SMS')->columns(2)->schema([
                Forms\Components\Toggle::make($f(Appointments::SMS))->label('SMS after an online booking')->inline(false)->helperText('With the time and a link to see or cancel it.'),
                Forms\Components\TextInput::make($f(Appointments::REMIND))->label('Reminder SMS how many hours before')->integer()->minValue(0)->maxValue(72)->required()->helperText('0 = no reminder. Never at night (9 pm to 8 am).'),
            ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        abort_unless(static::canAccess(), 403);
        $d = $this->form->getState();
        $hours = [];
        foreach (range(0, 6) as $i) {
            $h = $d['hours'][$i] ?? [];
            if (empty($h['on'])) {
                $hours[$i] = null;

                continue;
            }
            $h = array_map(fn ($v) => $v ? substr($v, 0, 5) : null, collect($h)->only(['open', 'close', 'from', 'to'])->all()) + ['from' => null, 'to' => null];
            if ($h['close'] <= $h['open'] || (bool) $h['from'] !== (bool) $h['to'] || ($h['from'] && $h['to'] <= $h['from'])) {
                Notification::make()->title(self::DAYS[$i].': check the hours.')->danger()->send();

                return;
            }
            $hours[$i] = $h;
        }
        $s->set(Appointments::HOURS, json_encode($hours));
        $s->set(Appointments::CLOSED, json_encode(array_values($d['closed'] ?? []), JSON_UNESCAPED_UNICODE));
        foreach (Appointments::DEFAULTS as $k => $_) {
            $v = $d[self::f($k)] ?? null;
            $s->set($k, is_bool($v) ? ($v ? '1' : '0') : (string) $v);
        }
        Notification::make()->title('Saved')->success()->send();
    }
}
