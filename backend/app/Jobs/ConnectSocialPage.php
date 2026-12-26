<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Services\Social\MetaInboxClient;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;

/** Settings → "Connect Facebook page": টোকেন যাচাই, Page/Instagram id বসানো, Page-কে মেসেজ পাঠাতে বলা; ফল বেলে */
class ConnectSocialPage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $userId) {}

    public function handle(MetaInboxClient $client, SettingsRepository $s): void
    {
        try {
            $r = $client->connect();
            $s->setMany(['social.page_id' => $r['page_id'], 'social.page_name' => $r['page_name'], 'social.instagram_id' => $r['instagram_id'], 'social.instagram_name' => $r['instagram_name'],
                'social.connected_at' => now()->toDateTimeString(), 'social.connect_error' => null]);
            $n = Notification::make()->title('Facebook page connected')->success()
                ->body(e($r['page_name'].($r['instagram_name'] ? ' · Instagram @'.$r['instagram_name'] : ' · no Instagram account linked to this page')));
        } catch (RuntimeException|ConnectionException $e) {
            $msg = $e instanceof ConnectionException ? 'No answer from Meta. Try again.' : $e->getMessage();
            $s->set('social.connect_error', $msg);
            $n = Notification::make()->title('Facebook page not connected')->body(e($msg))->danger();
        }
        if ($u = User::find($this->userId)) {
            $n->sendToDatabase($u);
        }
    }
}
