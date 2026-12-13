<?php

namespace App\Sync;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * শাখার কম্পিউটারের সিংক এজেন্ট (plan.md §১৪.ছ ধাপ ৩)। প্রতি মিনিটে `sync:run`:
 * আগে push (এখানকার নতুন বিক্রি/খরচ/স্টক) → তারপর pull (ক্লাউডের পণ্য/দাম/কাস্টমার/ট্রান্সফার...)।
 * ইন্টারনেট না থাকলে চুপচাপ ফেরে — সব কাজ লোকালে চলতে থাকে, পরের বার আবার চেষ্টা।
 */
class Agent
{
    public const PUSH_LIMIT = 300;

    public static function state(string $key, mixed $default = null): mixed
    {
        $v = DB::table('sync_state')->where('key', $key)->value('value');

        return $v === null ? $default : json_decode($v, true);
    }

    public static function setState(string $key, mixed $value): void
    {
        DB::table('sync_state')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_at' => now()]);
    }

    public static function http(?string $url = null, ?string $token = null): PendingRequest
    {
        return Http::baseUrl(rtrim($url ?? (string) Node::get('cloud_url'), '/').'/api/sync')
            ->withToken($token ?? (string) Node::get('token'))
            ->withHeaders(['X-Sync-Schema' => Node::schema(), 'X-App-Version' => Node::version()])
            ->acceptJson()->timeout(60)->connectTimeout(8)->withOptions(Node::httpOptions());
    }

    /** ক্লাউডের সাথে জোড়া: node.json লেখে */
    public static function pair(string $url, string $code): array
    {
        $res = Http::baseUrl(rtrim($url, '/').'/api/sync')->acceptJson()->timeout(30)->withOptions(Node::httpOptions())
            ->post('pair', ['code' => $code, 'schema' => Node::schema()]);
        if (! $res->successful()) {
            throw new \RuntimeException('Pairing failed: '.($res->json('message') ?: 'HTTP '.$res->status()));
        }
        $d = $res->json();
        Node::save([
            'role' => 'local', 'cloud_url' => rtrim($url, '/'), 'device_id' => $d['device_id'], 'slot' => $d['slot'], 'token' => $d['token'],
            'name' => $d['name'], 'branch_id' => $d['branch_id'], 'branch_code' => $d['branch_code'], 'branch_name' => $d['branch_name'],
            'paired_at' => now()->toIso8601String(),
        ]);
        DB::statement((string) Node::initSql());

        return $d;
    }

    private static function must($res): array
    {
        if (! $res->successful()) {
            throw new \RuntimeException(($res->json('message') ?: 'HTTP '.$res->status()));
        }

        return (array) $res->json();
    }

    /** নতুন PC: ক্লাউড থেকে শুরুর সব ডেটা (এই শাখার যা দরকার) */
    public static function bootstrap(?callable $log = null): void
    {
        $log ??= fn () => null;
        $h = self::http();
        $begin = self::must($h->get('begin'));
        $cursor = (int) $begin['cursor'];

        Node::whileApplying(function () use ($h, $begin, $cursor, $log) {
            DB::statement('SET FOREIGN_KEY_CHECKS=0');
            try {
                foreach ($begin['tables'] as $t) {
                    $after = 0;
                    $n = 0;
                    DB::table($t)->delete();
                    do {
                        $page = self::must($h->get('snapshot', ['t' => $t, 'after' => $after]));
                        $rows = $page['rows'];
                        foreach (array_chunk($rows, 200) as $chunk) {
                            $cols = Tables::columns($t);
                            DB::table($t)->insert(array_map(fn ($r) => array_intersect_key($r, array_flip($cols)), $chunk));
                        }
                        $n += count($rows);
                        if ($rows && isset(end($rows)['id'])) {
                            $after = (int) end($rows)['id'];
                        }
                        if (isset($page['snap'])) {
                            self::setState('snap.'.$t, $page['snap']);
                        }
                    } while ($page['more'] && $rows);
                    $log("{$t}: {$n}");
                }
                // স্টক এক মুহূর্তের ছবি
                $s = self::must($h->get('stock', ['cursor' => $cursor]));
                DB::table('warehouse_stocks')->delete();
                DB::table('stock_movements')->delete();
                foreach (array_chunk($s['warehouse_stocks'], 300) as $chunk) {
                    DB::table('warehouse_stocks')->insert($chunk);
                }
                foreach ($s['products'] as $id => $stock) {
                    DB::table('products')->where('id', $id)->update(['stock' => $stock]);
                }
                foreach ($s['variants'] as $id => $stock) {
                    DB::table('product_variants')->where('id', $id)->update(['stock' => $stock]);
                }
                $cols = Tables::columns('stock_movements');
                foreach (array_chunk($s['movements'], 300) as $chunk) {
                    DB::table('stock_movements')->insert(array_map(fn ($r) => array_intersect_key($r, array_flip($cols)), $chunk));
                }
                $log('stock: '.count($s['warehouse_stocks']).' rows');
            } finally {
                DB::statement('SET FOREIGN_KEY_CHECKS=1');
            }
        });
        self::raiseIds((array) ($begin['max_ids'] ?? []));
        DB::table('sync_changes')->delete();
        self::setState('pull_cursor', $cursor);
        self::setState('push_cursor', 0);
        self::setState('bootstrapped_at', now()->toIso8601String());
        Tables::flush();
        \App\Support\Branches::flush();
    }

    /**
     * এই PC-র নতুন id ক্লাউডের (আর নিজের) সবচেয়ে বড় id-র উপরে থেকে — slot-এর ভাগে।
     * সিংক চালুর আগের ক্লাউডের পুরনো id (1,2,3...) এই PC-তে নেই বলে নইলে একই id আবার তৈরি হতে পারত।
     */
    public static function raiseIds(array $cloudMax): void
    {
        foreach (Tables::ORDER as $t) {
            $next = max((int) ($cloudMax[$t] ?? 0), (int) DB::table($t)->max('id')) + Node::STEP + 1;
            DB::statement("ALTER TABLE `{$t}` AUTO_INCREMENT = {$next}");
        }
        DB::table('sync_state')->updateOrInsert(['key' => 'ids_raised'], ['value' => json_encode(now()->toIso8601String()), 'updated_at' => now()]);
    }

    /** এখানকার পরিবর্তন ক্লাউডে */
    public static function push(): int
    {
        $total = 0;
        for ($round = 0; $round < 20; $round++) {
            $after = (int) self::state('push_cursor', 0);
            $res = Changes::read($after, self::PUSH_LIMIT, fn () => true, true);
            if ($res['cursor'] <= $after) {
                break;
            }
            $pending = (int) DB::table('sync_changes')->where('id', '>', $res['cursor'])->count();
            if ($res['items'] !== []) {
                $out = self::must(self::http()->post('push', ['seq' => $res['cursor'], 'items' => $res['items'], 'pending' => $pending]));
                $total += (int) ($out['applied'] ?? 0);
                // ক্লাউড একই ফোনের কাস্টমার মিলিয়ে দিলে এখানেও
                if (! empty($out['merges'])) {
                    // আসল কাস্টমারটা এই দফার pull-এ আসবে — তাই FK পরে মেলে
                    Node::whileApplying(fn () => DB::transaction(function () use ($out) {
                        DB::statement('SET FOREIGN_KEY_CHECKS=0');
                        try {
                            foreach ($out['merges'] as $m) {
                                Merger::customer((int) $m['from'], (int) $m['to']);
                            }
                        } finally {
                            DB::statement('SET FOREIGN_KEY_CHECKS=1');
                        }
                    }));
                }
            }
            self::setState('push_cursor', $res['cursor']);
            if (! $res['more']) {
                break;
            }
        }
        // পাঠানো নোট পরিষ্কার (৭ দিনের পুরনো)
        DB::table('sync_changes')->where('id', '<=', (int) self::state('push_cursor', 0))->where('created_at', '<', now()->subDays(7))->delete();

        return $total;
    }

    /** ক্লাউডের পরিবর্তন এখানে */
    public static function pull(): int
    {
        $total = 0;
        for ($round = 0; $round < 50; $round++) {
            $after = (int) self::state('pull_cursor', 0);
            $res = self::must(self::http()->get('pull', ['after' => $after]));
            if ($res['items'] !== []) {
                $a = (new Applier)->apply($res['items']);
                $total += $a->applied;
                foreach ($a->issues as $i) {
                    DB::table('sync_issues')->insert($i + ['payload' => $i['payload'] ? json_encode($i['payload']) : null, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            self::setState('pull_cursor', (int) $res['cursor']);
            self::snapshots((array) ($res['snap'] ?? []));
            if (empty($res['more'])) {
                break;
            }
        }
        Tables::flush();
        \App\Support\Branches::flush();

        return $total;
    }

    /** সেটিং/রোল ইত্যাদি বদলালে পুরোটা নতুন করে */
    private static function snapshots(array $sums): void
    {
        foreach ($sums as $t => $sum) {
            if (! in_array($t, Tables::SNAPSHOT, true) || self::state('snap.'.$t) === $sum) {
                continue;
            }
            $page = self::must(self::http()->get('snapshot', ['t' => $t]));
            Node::whileApplying(fn () => DB::transaction(function () use ($t, $page) {
                $q = DB::table($t);
                if ($t === 'settings') {
                    $q->where('is_encrypted', false);
                }
                $q->delete();
                foreach (array_chunk($page['rows'], 300) as $chunk) {
                    DB::table($t)->insert($chunk);
                }
            }));
            self::setState('snap.'.$t, $page['snap'] ?? $sum);
            if ($t === 'settings') {
                app(\App\Services\Settings\SettingsRepository::class)->flush();
            }
        }
    }

    /** একবার পুরো সিংক; ফল sync_state-এ (স্ট্যাটাস ব্যাজ দেখায়) */
    public static function run(): array
    {
        $out = ['ok' => false, 'pushed' => 0, 'pulled' => 0, 'error' => null];
        try {
            $out['pushed'] = self::push();
            $out['pulled'] = self::pull();
            $out['ok'] = true;
            self::setState('last_ok_at', now()->toIso8601String());
            self::setState('last_error', null);
        } catch (\Throwable $e) {
            $out['error'] = mb_substr($e->getMessage(), 0, 300);
            self::setState('last_error', $out['error']);
        }
        self::setState('last_try_at', now()->toIso8601String());

        return $out;
    }

    public static function pending(): int
    {
        return (int) DB::table('sync_changes')->where('id', '>', (int) self::state('push_cursor', 0))->count();
    }
}
