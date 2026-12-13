<?php

namespace App\Sync;

use Illuminate\Http\Request;
use Livewire\Mechanisms\HandleRequests\HandleRequests;

/**
 * শাখার PC-র ঠিকানা: একই ইনস্টল একাধিক ঠিকানায় খোলা যায় — `localhost:8080`, `localhost/smartpos`,
 * `http://<IP>/smartpos` (sub-folder-সহ, HTTP-তেও)। তাই ছবি, কুকি আর Livewire-এর ঠিকানা APP_URL নয়, রিকোয়েস্ট থেকে।
 */
class LocalWeb
{
    public static function apply(Request $r): void
    {
        $base = $r->getBaseUrl();
        config([
            'filesystems.disks.public.url' => $r->root().'/storage',
            // একই PC-র অন্য অ্যাপের (htdocs) কুকির সাথে না মেশে; HTTP-তে secure কুকি বসে না
            'session.path' => $base ?: '/',
            'session.secure' => $r->isSecure(),
        ]);
        if ($base === '') {
            return;
        }
        // Livewire নিজে sub-folder ধরে না (/livewire/update → /smartpos/livewire/update)
        config(['livewire.asset_url' => $base.'/livewire/livewire.min.js']);
        app()->instance(HandleRequests::class, new class(app(HandleRequests::class), $base) extends HandleRequests
        {
            public function __construct(HandleRequests $original, private string $base)
            {
                $this->updateRoute = $original->updateRoute;
            }

            public function getUpdateUri()
            {
                return $this->base.parent::getUpdateUri();
            }
        });
    }
}
