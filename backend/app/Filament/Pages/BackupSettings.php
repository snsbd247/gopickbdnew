<?php

namespace App\Filament\Pages;

use App\Models\BackupUpload;
use App\Services\Backup\OffsiteBackup;
use App\Services\Settings\SettingsRepository;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

/** Settings → Backup: রোজকার ব্যাকআপের অবস্থা, আর Google Drive-এ তালা দেয়া কপি (plan.md §১৪.ঠ-২) */
class BackupSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cloud-arrow-up';
    protected static ?string $title = 'Backup';
    protected static ?string $slug = 'settings/backup';
    protected static string $view = 'filament.pages.backup-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin() && ! \App\Sync\Node::isLocal();
    }

    public function off(): OffsiteBackup
    {
        return app(OffsiteBackup::class);
    }

    public function mount(SettingsRepository $s): void
    {
        $this->form->fill(['client_id' => $s->get(OffsiteBackup::CLIENT_ID), 'keep_days' => (int) $s->get(OffsiteBackup::KEEP, 30)]);
    }

    public function form(Form $form): Form
    {
        $b = $this->off();

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Lock the backup with a password')
                ->description('The file is encrypted before it leaves the server. Nobody (not even Google) can open it without this password. Write it down on paper: if it is lost, the copies in Google Drive cannot be opened.')
                ->schema([
                    Forms\Components\TextInput::make('password')->label('Backup password')->password()->revealable()->minLength(10)->maxLength(100)->autocomplete('new-password')
                        ->placeholder($b->password() !== '' ? '•••••••• saved — type a new one to replace' : 'At least 10 characters')
                        ->helperText($b->password() !== '' ? 'Older files still open with the old password.' : null),
                ]),
            Forms\Components\Section::make('Google Drive')
                ->description('Your developer makes this once in console.cloud.google.com: new project → enable “Google Drive API” → OAuth consent screen (External, then “Publish app”, otherwise Google disconnects it after 7 days) → Credentials → OAuth client ID → Web application.')
                ->columns(2)->schema([
                    Forms\Components\Placeholder::make('uri')->label('Authorized redirect URI (copy to Google)')->content($b->redirectUri())->columnSpanFull(),
                    Forms\Components\TextInput::make('client_id')->label('Client ID')->maxLength(200),
                    Forms\Components\TextInput::make('client_secret')->label('Client secret')->password()->revealable()->maxLength(200)
                        ->placeholder(app(SettingsRepository::class)->get(OffsiteBackup::CLIENT_SECRET) ? '•••••••• saved — type a new value to replace' : 'Not set'),
                    Forms\Components\TextInput::make('keep_days')->label('Keep daily copies in Drive (days)')->integer()->minValue(7)->maxValue(365)->required(),
                ]),
        ]);
    }

    public function save(SettingsRepository $s): void
    {
        abort_unless(self::canAccess(), 403);
        $d = $this->form->getState();
        $s->set(OffsiteBackup::CLIENT_ID, trim((string) ($d['client_id'] ?? '')) ?: null);
        $s->set(OffsiteBackup::KEEP, (int) $d['keep_days']);
        foreach (['client_secret' => OffsiteBackup::CLIENT_SECRET, 'password' => OffsiteBackup::PASSWORD] as $f => $k) {
            if (filled($d[$f] ?? null)) {
                $s->set($k, $d[$f], true);
            }
        }
        $this->mount($s);
        Notification::make()->title('Saved')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('connect')->label($this->off()->connected() ? 'Connect another Google account' : 'Connect Google Drive')->icon('heroicon-o-link')->color('gray')
                ->visible(fn () => $this->off()->hasClient())->url(fn () => route('backup.google.start')),
            Action::make('disconnect')->label('Disconnect')->icon('heroicon-o-x-circle')->color('gray')->visible(fn () => $this->off()->connected())
                ->requiresConfirmation()->modalDescription('New backups stay only on the server. The files already in Google Drive are not deleted.')
                ->action(function () {
                    $this->off()->disconnect();
                    Notification::make()->title('Google Drive disconnected')->success()->send();
                }),
            Action::make('now')->label('Back up now')->icon('heroicon-o-cloud-arrow-up')
                ->action(function () {
                    if (! Cache::add('backup.manual', 1, 120)) {
                        Notification::make()->title('A backup was just started. Wait 2 minutes.')->warning()->send();

                        return;
                    }
                    $ok = Artisan::call('backup:run', ['--no-mail' => true]) === 0;
                    Notification::make()->title($ok ? 'Backup made'.($this->off()->ready() ? ' — sending to Google Drive' : '') : 'Backup failed')->{$ok ? 'success' : 'danger'}()->send();
                }),
        ];
    }

    /** @return array<int, array{name: string, size: string, at: \Illuminate\Support\Carbon, up: ?BackupUpload}> */
    public function files(): array
    {
        $files = array_filter(array_merge(glob(OffsiteBackup::dir().'/db-*.sql.gz') ?: [], glob(OffsiteBackup::dir().'/uploads-*.zip') ?: [], glob(OffsiteBackup::dir().'/private-*.zip') ?: []), fn ($f) => ! str_ends_with($f, '.enc.zip'));
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $files = array_slice($files, 0, 15);
        $ups = BackupUpload::whereIn('file', array_map('basename', $files))->get()->keyBy('file');

        return array_map(fn ($f) => ['name' => match (strtok(basename($f), '-')) { 'db' => 'Shop data', 'private' => 'Private papers', default => 'Pictures' }, 'size' => \Illuminate\Support\Number::fileSize(filesize($f), 1),
            'at' => \Illuminate\Support\Carbon::createFromTimestamp(filemtime($f), config('app.timezone')), 'up' => $ups->get(basename($f))], $files);
    }
}
