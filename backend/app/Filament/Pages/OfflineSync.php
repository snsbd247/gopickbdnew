<?php

namespace App\Filament\Pages;

use App\Models\Branch;
use App\Models\SyncDevice;
use App\Support\Modules;
use App\Sync\Agent;
use App\Sync\Cloud;
use App\Sync\Node;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/**
 * Settings → Offline sync (plan.md §১৪.ছ)।
 * মূল সাইটে: শাখার কম্পিউটার যোগ (জোড়ার কোড), বাতিল, কে কখন সিংক করেছে, সমস্যা।
 * শাখার কম্পিউটারে: অনলাইন/অফলাইন, শেষ সিংক, পাঠানোর বাকি, "এখনই সিংক"।
 */
class OfflineSync extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-arrow-path';
    protected static ?string $title = 'Offline sync';
    protected static ?string $slug = 'offline-sync';
    protected static string $view = 'filament.pages.offline-sync';
    protected static bool $shouldRegisterNavigation = false; // Settings হাব থেকে

    public ?string $newCode = null;

    public static function canAccess(): bool
    {
        $u = auth()->user();

        return Modules::enabled('offline_sync') && $u && ($u->isSuperAdmin() || $u->isPlatformOwner() || $u->isDeveloper());
    }

    public function devices()
    {
        return Node::isLocal() ? collect() : SyncDevice::with('branch')->orderByDesc('is_active')->orderBy('name')->get();
    }

    public function issues()
    {
        return DB::table('sync_issues')->whereNull('resolved_at')->orderByDesc('id')->limit(50)->get();
    }

    public function localStatus(): array
    {
        return [
            'branch' => Node::get('branch_name').' ('.Node::get('branch_code').')',
            'cloud' => Node::get('cloud_url'),
            'last_ok' => Agent::state('last_ok_at'),
            'last_try' => Agent::state('last_try_at'),
            'error' => Agent::state('last_error'),
            'pending' => Agent::pending(),
            'online' => ($ok = Agent::state('last_ok_at')) && now()->diffInMinutes(\Illuminate\Support\Carbon::parse($ok)) < 3,
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('addDevice')->label('Add branch computer')->icon('heroicon-o-plus')
                ->visible(fn () => ! Node::isLocal())
                ->form([
                    Forms\Components\TextInput::make('name')->label('Computer name')->placeholder('e.g. Mirpur counter PC')->required()->maxLength(80),
                    Forms\Components\Select::make('branch_id')->label('Branch')->required()
                        ->options(fn () => Branch::where('is_active', true)->where('is_head_office', false)
                            ->whereNotIn('id', SyncDevice::where('is_active', true)->pluck('branch_id'))->orderBy('sort')->pluck('name', 'id')),
                ])
                ->action(function (array $data) {
                    try {
                        [, $code] = Cloud::addDevice($data['name'], (int) $data['branch_id'], auth()->id());
                        $this->newCode = $code;
                        Notification::make()->success()->title('Computer added — use the pairing code below within 30 minutes.')->send();
                    } catch (\Throwable $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
            Action::make('syncNow')->label('Sync now')->icon('heroicon-o-arrow-path')
                ->visible(fn () => Node::isLocal())
                ->action(function () {
                    $r = Agent::run();
                    $r['ok']
                        ? Notification::make()->success()->title("Synced: sent {$r['pushed']}, received {$r['pulled']}")->send()
                        : Notification::make()->warning()->title('No connection to the main site — work continues here; it syncs automatically later.')->body($r['error'])->send();
                }),
        ];
    }

    public function newCodeAction(): Action
    {
        return Action::make('newCode')->label('New pairing code')->size('sm')->color('gray')
            ->requiresConfirmation()->modalDescription('The computer will need to be paired again with the new code (its local data is replaced from here).')
            ->action(function (array $arguments) {
                $d = SyncDevice::findOrFail($arguments['id']);
                $d->forceFill(['paired_at' => null, 'token_hash' => null])->save();
                \App\Sync\Capture::flush();
                $this->newCode = $d->newPairCode();
            });
    }

    public function revokeAction(): Action
    {
        return Action::make('revoke')->label('Revoke')->size('sm')->color('danger')
            ->requiresConfirmation()->modalDescription('This computer stops syncing. Make sure it has sent everything first (Waiting = 0). The branch is then managed on this site again.')
            ->action(function (array $arguments) {
                Cloud::revoke(SyncDevice::findOrFail($arguments['id']));
                Notification::make()->success()->title('Computer revoked.')->send();
            });
    }

    public function resolveAction(): Action
    {
        return Action::make('resolve')->label('Mark solved')->size('sm')->color('gray')
            ->action(fn (array $arguments) => DB::table('sync_issues')->where('id', $arguments['id'])->update(['resolved_at' => now(), 'updated_at' => now()]));
    }
}
