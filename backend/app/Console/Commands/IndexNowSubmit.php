<?php

namespace App\Console\Commands;

use App\Jobs\SubmitIndexNow;
use App\Services\Seo\IndexNow;
use Illuminate\Console\Command;

/** সাইটের সব পাবলিক URL IndexNow-এ পাঠানো (প্রথমবার চালুর পর বা বড় বদলের পর) — queue job দিয়ে */
class IndexNowSubmit extends Command
{
    protected $signature = 'seo:indexnow';

    protected $description = 'Queue all public storefront URLs for IndexNow (Bing etc.)';

    public function handle(IndexNow $indexNow): int
    {
        if (! $indexNow->enabled()) {
            $this->warn('IndexNow is off (needs production, the online store and Settings → Integrations → IndexNow on).');

            return self::SUCCESS;
        }
        $urls = collect($indexNow->allPaths())->flatMap(fn ($p) => IndexNow::urlsFor($p))->values()->all();
        $indexNow->key(); // key ফাইল আগে তৈরি থাকুক
        SubmitIndexNow::dispatch($urls);
        $this->info(count($urls).' URLs queued for IndexNow.');

        return self::SUCCESS;
    }
}
