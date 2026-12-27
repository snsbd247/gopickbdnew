<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\BackupSettings;
use App\Http\Controllers\Controller;
use App\Services\Backup\OffsiteBackup;
use App\Services\Security\ActivityLogger;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Google অ্যাকাউন্ট যুক্ত করা (OAuth): শুরু → Google → ফেরা */
class BackupGoogleController extends Controller
{
    public function start(Request $request, OffsiteBackup $b): RedirectResponse
    {
        abort_unless(BackupSettings::canAccess(), 403);
        abort_unless($b->hasClient(), 404);
        $state = Str::random(40);
        $request->session()->put('backup.google.state', $state);

        return new RedirectResponse($b->authUrl($state));
    }

    public function callback(Request $request, OffsiteBackup $b): RedirectResponse
    {
        abort_unless(BackupSettings::canAccess(), 403);
        $state = (string) $request->session()->pull('backup.google.state');
        abort_unless($state !== '' && hash_equals($state, (string) $request->query('state')), 419);
        try {
            if (! $request->query('code')) {
                throw new \RuntimeException('Google was not connected (permission not given).');
            }
            $b->connect((string) $request->query('code'));
            ActivityLogger::write('security', 'Settings', null, 'Google Drive connected for backups');
            Notification::make()->title('Google Drive connected')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }

        return new RedirectResponse(BackupSettings::getUrl());
    }
}
