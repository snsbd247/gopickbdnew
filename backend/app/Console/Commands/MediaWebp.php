<?php

namespace App\Console\Commands;

use App\Services\Media\ImageOptimizer;
use App\Support\Modules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * আগে আপলোড করা JPG/PNG ছবি WebP করে (v1.55.0)। x.jpg-এর পাশে x.jpg.webp বসে, ডাটাবেস নতুনটা দেখায়।
 * আসল ফাইল মোছে না: পুরনো লিংক, কার্ট, Google আর Facebook ফিড সেটাই পায় (ImageOptimizer::shareable), আর --undo দিয়ে ফেরা যায়।
 * লোগো, favicon আর শেয়ারের ছবি (og_image) বাদ। মাঝপথে থামলে আবার চালালে বাকিটুকু করে।
 */
class MediaWebp extends Command
{
    protected $signature = 'media:webp
        {--apply : Really change the images (without it only counts)}
        {--undo : Point everything back to the original JPG/PNG files}
        {--limit=0 : Stop after this many images}';

    protected $description = 'Make WebP copies of old JPG/PNG pictures and use them in the shop (originals are kept)';

    /** যেসব কলামে পুরো ঘরটাই একটা ছবির পাথ */
    private const PATHS = [['product_images', 'path'], ['categories', 'image'], ['banners', 'image']];

    /** যেসব কলামে JSON-এর ভেতরে পাথ */
    private const JSON = [['landing_pages', 'sections']];

    public function handle(ImageOptimizer $opt): int
    {
        if (Modules::enabled('offline_sync')) {
            $this->error('Offline sync is on: branch computers would not get these changes. Nothing was done.');

            return self::FAILURE;
        }
        if ($this->option('undo')) {
            return $this->undo();
        }
        $disk = Storage::disk('public');
        $apply = (bool) $this->option('apply');
        $limit = (int) $this->option('limit');
        $c = ['found' => 0, 'done' => 0, 'kept' => 0, 'missing' => 0, 'failed' => 0];
        $old = $new = 0;
        foreach ($this->used() as $path) {
            if ($limit && $c['done'] >= $limit) {
                break;
            }
            $c['found']++;
            if (! $disk->exists($path)) {
                $c['missing']++;

                continue;
            }
            $size = $disk->size($path);
            if (! $apply) {
                $old += $size;

                continue;
            }
            $to = $path.'.webp';
            if (! $disk->exists($to)) {
                $bytes = (string) $disk->get($path);
                $webp = $opt->encode($bytes, (string) (@getimagesizefromstring($bytes)['mime'] ?? ''));
                if ($webp === null) {
                    $c['failed']++;
                    $this->line("  could not read: {$path}");

                    continue;
                }
                if (strlen($webp) > $size * .9) {
                    $c['kept']++; // লাভ ১০%-এর কম: আসলটাই ভালো

                    continue;
                }
                if (! $disk->put($to, $webp, 'public') || $disk->size($to) !== strlen($webp)) {
                    $disk->delete($to);
                    $this->error('Could not write to the disk. Stopped; the shop still works.');

                    return self::FAILURE;
                }
            }
            $this->swap($path, $to);
            $c['done']++;
            $old += $size;
            $new += $disk->size($to);
        }
        $mb = fn (int $b) => round($b / 1048576, 1).' MB';
        if (! $apply) {
            $this->info("{$c['found']} pictures in use are JPG/PNG ({$mb($old)}), {$c['missing']} missing. Run with --apply to convert.");

            return self::SUCCESS;
        }
        $this->clearCaches();
        $this->info("Converted {$c['done']} ({$mb($old)} -> {$mb($new)}), kept {$c['kept']} (no real gain), missing {$c['missing']}, failed {$c['failed']}.");

        return self::SUCCESS;
    }

    /** @return array<int, string> ব্যবহার হচ্ছে এমন JPG/PNG, প্রতিটা একবার */
    private function used(): array
    {
        $out = [];
        foreach (self::PATHS as [$t, $col]) {
            foreach (DB::table($t)->whereNotNull($col)->distinct()->pluck($col) as $p) {
                if (preg_match('/^(?!https?:|branding\/).+\.(jpe?g|png)$/i', (string) $p)) {
                    $out[$p] = true;
                }
            }
        }
        foreach (self::JSON as [$t, $col]) {
            foreach (DB::table($t)->whereNotNull($col)->pluck($col) as $json) {
                $all = json_decode((string) $json, true) ?: [];
                array_walk_recursive($all, function ($v) use (&$out) {
                    if (is_string($v) && preg_match('/^(?!https?:|branding\/)[^\s<>"]+\.(jpe?g|png)$/i', $v)) {
                        $out[$v] = true;
                    }
                });
            }
        }

        return array_map('strval', array_keys($out));
    }

    /** ডাটাবেসে $from যেখানে আছে সেখানে $to; updated_at বদলায় না (sitemap-এ সব পণ্য "নতুন" দেখাত) */
    private function swap(string $from, string $to): void
    {
        foreach (self::PATHS as [$t, $col]) {
            DB::table($t)->where($col, $from)->update([$col => $to]);
        }
        foreach (self::JSON as [$t, $col]) {
            // উদ্ধৃতিসহ পুরো মান মিললেই কেবল, তাই অন্য লেখা বা লম্বা নামের অংশ বদলায় না
            foreach (array_unique([json_encode($from), json_encode($from, JSON_UNESCAPED_SLASHES)]) as $i => $needle) {
                $flags = $i ? JSON_UNESCAPED_SLASHES : 0;
                DB::table($t)->whereRaw("LOCATE(?, `{$col}`) > 0", [$needle])
                    ->update([$col => DB::raw("REPLACE(`{$col}`, ".DB::getPdo()->quote($needle).', '.DB::getPdo()->quote(json_encode($to, $flags)).')')]);
            }
        }
    }

    private function undo(): int
    {
        $disk = Storage::disk('public');
        $n = 0;
        $back = [];
        foreach (self::PATHS as [$t, $col]) {
            foreach (DB::table($t)->where($col, 'like', '%.webp')->distinct()->pluck($col) as $p) {
                $back[$p] = true;
            }
        }
        foreach (self::JSON as [$t, $col]) {
            foreach (DB::table($t)->where($col, 'like', '%.webp%')->pluck($col) as $json) {
                $all = json_decode((string) $json, true) ?: [];
                array_walk_recursive($all, function ($v) use (&$back) {
                    if (is_string($v) && str_ends_with($v, '.webp')) {
                        $back[$v] = true;
                    }
                });
            }
        }
        foreach (array_keys($back) as $p) {
            $orig = preg_replace('/(\.(?:jpe?g|png))\.webp$/i', '$1', (string) $p);
            if ($orig !== $p && $disk->exists($orig)) {
                $this->swap((string) $p, $orig);
                $n++;
            }
        }
        $this->clearCaches();
        $this->info("{$n} pictures use their original file again.");

        return self::SUCCESS;
    }

    private function clearCaches(): void
    {
        Cache::forget('seo.sitemap');
        Cache::forget('seo.llms');
    }
}
