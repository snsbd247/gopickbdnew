<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppointmentResource\Pages;
use App\Filament\Support\CustomerPick;
use App\Filament\Support\Ui;
use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Services\Appointments\Appointments;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use RuntimeException;

/** অ্যাপয়েন্টমেন্ট (মডিউল appointments, plan.md §১৪.ঠ ৯) */
class AppointmentResource extends Resource
{
    protected static ?string $model = Appointment::class;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationLabel = 'Appointments';
    protected static ?string $modelLabel = 'appointment';
    protected static ?string $slug = 'appointments/bookings';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Appointments::on() && Permissions::canOpen(static::class);
    }

    public static function canEdit($record): bool
    {
        return $record->isOpen() && Permissions::can('appointments', 'edit');
    }

    public static function canDelete($record): bool
    {
        return false; // মুছা নয়, Cancel
    }

    public static function form(Form $form): Form
    {
        $date = fn (Get $get) => filled($get('date')) ? CarbonImmutable::parse($get('date')) : null;

        return $form->columns(2)->schema([
            ...CustomerPick::fields(),
            Forms\Components\Select::make('service_id')->label('Service')->required()->live()->options(fn () => AppointmentService::where('is_active', true)->orderBy('sort')->orderBy('name')->get()->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->minutes.' min)'])),
            Forms\Components\Select::make('staff_id')->label('With')->placeholder('Anyone who is free')->live()
                ->options(fn (Get $get) => AppointmentService::find($get('service_id'))?->staff()->where('is_active', true)->orderBy('name')->pluck('name', 'users.id')->all() ?? []),
            Forms\Components\DatePicker::make('date')->required()->native(false)->displayFormat('d M Y')->minDate(today())->default(fn () => today()->toDateString())->live(),
            Forms\Components\Select::make('time')->required(fn (Get $get) => ! $get('any_time'))->visible(fn (Get $get) => ! $get('any_time'))->searchable()
                ->options(function (Get $get, ?Appointment $record) use ($date) {
                    $s = AppointmentService::find($get('service_id'));
                    $t = $s && $date($get) ? array_keys(app(Appointments::class)->slots($s, $date($get), filled($get('staff_id')) ? (int) $get('staff_id') : null, false, $record?->id)) : [];

                    return array_combine($t, array_map(fn ($x) => date('g:i A', strtotime($x)), $t));
                })->placeholder('Choose a free time')->helperText(fn (Get $get) => $get('service_id') ? null : 'Choose the service first.'),
            Forms\Components\TimePicker::make('own_time')->label('Time')->seconds(false)->visible(fn (Get $get) => (bool) $get('any_time'))->required(fn (Get $get) => (bool) $get('any_time')),
            Forms\Components\TextInput::make('plate')->label('Number plate')->maxLength(40)->visible(fn () => Garage::on()),
            Forms\Components\Textarea::make('note')->label('What the customer said')->rows(2)->maxLength(500),
            Forms\Components\Textarea::make('staff_note')->label('Private note')->rows(2)->maxLength(500),
            Forms\Components\Toggle::make('any_time')->label('Another time, even if it is not free')->live(),
            Forms\Components\Toggle::make('sms')->label('Send an SMS with the time')->default(false),
        ]);
    }

    /** ফর্ম → সার্ভিস */
    public static function store(?Appointment $a, array $d): Appointment
    {
        $d['time'] = ! empty($d['any_time']) ? substr((string) $d['own_time'], 0, 5) : $d['time'];

        return app(Appointments::class)->save($a, $d, auth()->user());
    }

    public static function table(Table $table): Table
    {
        $can = fn () => Permissions::can('appointments', 'edit');
        $set = fn (string $name, string $label, string $icon, string $color, string $to, array $from) => Tables\Actions\Action::make($name)->label($label)->icon($icon)->color($color)
            ->visible(fn (Appointment $a) => $can() && in_array($a->status, $from, true))
            ->action(fn (Appointment $a) => self::run(fn () => app(Appointments::class)->setStatus($a, $to, $to === 'confirmed'), $label));

        return $table->defaultSort('starts_at')->columns([
            Tables\Columns\TextColumn::make('starts_at')->label('When')->sortable()->weight('bold')->formatStateUsing(fn (Appointment $record) => $record->starts_at->format('g:i A'))
                ->description(fn (Appointment $a) => $a->starts_at->isToday() ? 'Today' : ($a->starts_at->isTomorrow() ? 'Tomorrow' : $a->starts_at->format('D, j M Y'))),
            Tables\Columns\TextColumn::make('name')->label('Customer')->description(fn (Appointment $a) => $a->phone.($a->plate ? ' · '.$a->plate : '')),
            Tables\Columns\TextColumn::make('service_name')->label('Service')->wrap()->description(fn (Appointment $a) => $a->note ? mb_strimwidth($a->note, 0, 80, '…') : null),
            Tables\Columns\TextColumn::make('staff.name')->label('With')->placeholder('—'),
            Tables\Columns\TextColumn::make('status')->html()->formatStateUsing(fn (Appointment $record) => new HtmlString(Ui::pill(...Appointment::STATES[$record->status])->toHtml().($record->source === 'online' ? '<span class="nr-sub-line muted">Booked online</span>' : ''))),
        ])->actions([
            $set('confirm', 'Confirm', 'heroicon-o-check', 'success', 'confirmed', ['booked'])->tooltip('Confirm and send an SMS')->button()->size('sm'),
            Tables\Actions\Action::make('jobCard')->label('Job card')->icon('heroicon-o-clipboard-document-list')->button()->size('sm')->color('primary')
                ->visible(fn (Appointment $a) => Garage::on() && ! $a->repair_job_id && in_array($a->status, ['booked', 'confirmed', 'arrived'], true) && GarageJobResource::canAccess() && GarageJobResource::canCreate())
                ->url(fn (Appointment $a) => GarageJobResource::getUrl('create').'?'.http_build_query(['plate' => $a->plate, 'phone' => $a->phone, 'name' => $a->name, 'problem' => trim($a->service_name."\n".$a->note), 'appointment' => $a->id])),
            Tables\Actions\Action::make('openCard')->label('Open card')->button()->size('sm')->color('gray')->visible(fn (Appointment $a) => $a->repair_job_id && GarageJobResource::canAccess())
                ->url(fn (Appointment $a) => GarageJobResource::getUrl('view', ['record' => $a->repair_job_id])),
            Tables\Actions\ActionGroup::make([
                $set('arrived', 'Arrived', 'heroicon-o-user', 'primary', 'arrived', ['booked', 'confirmed']),
                $set('done', 'Done', 'heroicon-o-check-circle', 'success', 'done', ['booked', 'confirmed', 'arrived']),
                Tables\Actions\EditAction::make()->label('Change')->modalHeading('Change appointment')
                    ->mutateRecordDataUsing(fn (array $data, Appointment $record) => $data + ['service_id' => $record->appointment_service_id, 'date' => $record->starts_at->toDateString(), 'time' => $record->starts_at->format('H:i'), 'own_time' => $record->starts_at->format('H:i')])
                    ->using(function (Appointment $record, array $data, Tables\Actions\EditAction $action) {
                        try {
                            return self::store($record, $data);
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            $action->halt();
                        }
                    }),
                $set('noShow', 'Did not come', 'heroicon-o-user-minus', 'gray', 'no_show', ['booked', 'confirmed']),
                Tables\Actions\Action::make('cancelIt')->label('Cancel')->icon('heroicon-o-x-mark')->color('danger')->visible(fn (Appointment $a) => $can() && in_array($a->status, ['booked', 'confirmed', 'arrived'], true))
                    ->form([Forms\Components\Toggle::make('sms')->label('Tell the customer by SMS')->default(true)])
                    ->action(fn (Appointment $a, array $data) => self::run(fn () => app(Appointments::class)->setStatus($a, 'cancelled', (bool) $data['sms']), 'Cancelled')),
                Tables\Actions\Action::make('viewPage')->label('Customer page')->icon('heroicon-o-link')->url(fn (Appointment $a) => $a->publicUrl())->openUrlInNewTab(),
            ]),
        ])->emptyStateHeading('No appointments here');
    }

    private static function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAppointments::route('/')];
    }
}
