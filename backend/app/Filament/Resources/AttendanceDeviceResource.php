<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AttendanceDeviceResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** HR → Attendance machines (মডিউল biometric, 2026-12-24) */
class AttendanceDeviceResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'biometric';

    protected static ?string $model = AttendanceDevice::class;
    protected static ?string $navigationIcon = 'heroicon-o-finger-print';
    protected static ?string $modelLabel = 'attendance machine';
    protected static ?string $slug = 'hr/attendance-machines';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(100)->placeholder('e.g. Office door'),
            Forms\Components\TextInput::make('serial_no')->label('Serial number (SN)')->required()->maxLength(40)->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn ($state) => strtoupper(trim((string) $state)))
                ->helperText('On the machine: Menu → System info → Device info, or the sticker on the back.'),
            \App\Filament\Support\BranchField::select(),
            Forms\Components\Toggle::make('is_active')->label('Accept punches from this machine')->default(true)->inline(false),
            Forms\Components\Radio::make('mode')->label('How punches come in')->options(AttendanceDevice::MODES)->default('push')->required()->live()->columnSpanFull()
                ->descriptions([
                    'push' => 'The machine has "Cloud Server Setting" (ADMS) in its COMM menu — punches arrive at once.',
                    'pull' => 'No Cloud Server: forward the machine\'s port on the office router; this site reads it every 5 minutes.',
                ]),
            Forms\Components\TextInput::make('host')->label('Office public IP or domain')->maxLength(191)
                ->required(fn (Forms\Get $get) => $get('mode') === 'pull')->visible(fn (Forms\Get $get) => $get('mode') === 'pull')
                ->rule('regex:/^[A-Za-z0-9.\-]+$/')->placeholder('e.g. 103.x.x.x'),
            Forms\Components\TextInput::make('port')->label('Forwarded port')->numeric()->minValue(1)->maxValue(65535)->default(4370)
                ->visible(fn (Forms\Get $get) => $get('mode') === 'pull'),
            Forms\Components\TextInput::make('comm_key')->label('Comm Key')->password()->revealable()->numeric()->minValue(0)->maxValue(999999)
                ->visible(fn (Forms\Get $get) => $get('mode') === 'pull')
                ->dehydrated(fn ($state, ?AttendanceDevice $record) => filled($state) || ! $record?->comm_key)
                ->placeholder(fn (?AttendanceDevice $record) => $record?->comm_key ? 'Saved — leave empty to keep' : 'Same number as on the machine')
                ->helperText('Machine: COMM → PC Connection → Comm Key. Set one before opening the port — with 0 anyone on the internet can read the machine.'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->searchable()
                ->description(fn (AttendanceDevice $r) => $r->info),
            Tables\Columns\TextColumn::make('serial_no')->label('SN')->fontFamily('mono')->searchable()->copyable(),
            Tables\Columns\TextColumn::make('branch.name')->label('Branch')->placeholder('—')->visible(fn () => \App\Support\Branches::enabled()),
            Tables\Columns\TextColumn::make('mode')->label('Way')->formatStateUsing(fn ($state, AttendanceDevice $r) => $state === 'pull' ? 'Server reads · '.$r->host.':'.$r->port : 'Machine sends')
                ->description(fn (AttendanceDevice $r) => $r->last_error ? '⚠ '.$r->last_error : null),
            Tables\Columns\TextColumn::make('status')->label('Connection')->badge()
                ->state(fn (AttendanceDevice $r) => ! $r->is_active ? 'Off' : ($r->isOnline() ? 'Online' : ($r->last_seen_at ? 'Offline' : 'Never connected')))
                ->color(fn ($state) => match ($state) { 'Online' => 'success', 'Offline' => 'danger', default => 'gray' }),
            Tables\Columns\TextColumn::make('last_seen_at')->label('Last contact')->since()->placeholder('—')
                ->tooltip(fn (AttendanceDevice $r) => $r->last_seen_at?->format('M j, Y g:i A')),
            Tables\Columns\TextColumn::make('today')->label('Punches today')->numeric()
                ->state(fn (AttendanceDevice $r) => $r->punches()->whereDate('punched_at', today())->count()),
            Tables\Columns\TextColumn::make('unlinked')->label('Not linked')->badge()->color('warning')
                ->state(fn (AttendanceDevice $r) => $r->punches()->whereNull('employee_id')->distinct()->count('device_user_id') ?: null)->placeholder('—')
                ->tooltip('Machine user IDs with no employee yet — set "Machine user ID" on the employee.'),
        ])->actions([
            Tables\Actions\Action::make('punches')->label('Punches')->icon('heroicon-o-list-bullet')->iconButton()->color('gray')
                ->modalHeading(fn (AttendanceDevice $r) => 'Latest punches — '.$r->name)->modalSubmitAction(false)->modalCancelActionLabel('Close')->modalWidth('3xl')
                ->modalContent(fn (AttendanceDevice $r) => view('filament.partials.attendance-punches', [
                    'punches' => AttendancePunch::with('employee:id,name,employee_code')->where('attendance_device_id', $r->id)->latest('punched_at')->limit(100)->get(),
                    'unlinked' => AttendancePunch::where('attendance_device_id', $r->id)->whereNull('employee_id')
                        ->selectRaw('device_user_id, COUNT(*) as n, MAX(punched_at) as last_at')->groupBy('device_user_id')->orderBy('device_user_id')->get(),
                ])),
            Tables\Actions\Action::make('pullNow')->label('Read now')->icon('heroicon-o-arrow-path')->iconButton()->color('gray')
                ->tooltip('Read the machine now')
                ->visible(fn (AttendanceDevice $r) => $r->mode === 'pull' && $r->is_active && static::canEdit($r))
                ->action(function (AttendanceDevice $r) {
                    try {
                        $new = app(\App\Services\Hrm\Biometric::class)->pull($r);
                        \Filament\Notifications\Notification::make()->title('Connected — '.$new.' new punches')->success()->send();
                    } catch (\Throwable $e) {
                        \Filament\Notifications\Notification::make()->title('Could not read the machine')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
            Tables\Actions\EditAction::make()->iconButton(),
            Tables\Actions\DeleteAction::make()->iconButton()
                ->modalDescription('Its punches are deleted too. Attendance already made from them stays.'),
        ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->emptyStateHeading('No machine yet')->emptyStateDescription(new HtmlString('Add the machine with its serial number, then set the machine\'s <b>Cloud Server</b> to this website (see "How to connect").'));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAttendanceDevices::route('/')];
    }
}
