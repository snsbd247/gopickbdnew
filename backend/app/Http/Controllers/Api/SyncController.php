<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SyncDevice;
use App\Sync\Applier;
use App\Sync\Changes;
use App\Sync\Node;
use App\Sync\Tables;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * ক্লাউডের সিংক API (plan.md §১৪.ছ ধাপ ২) — শাখার কম্পিউটার এখানে push/pull করে।
 * pair ছাড়া সব রুটে device token (Bearer) লাগে; কোডের DB সংস্করণ না মিললে 409 (আগে আপডেট)।
 */
class SyncController extends Controller
{
    private function device(Request $r): SyncDevice
    {
        $d = SyncDevice::byToken($r->bearerToken());
        abort_unless($d && Node::isCloud(), 401, 'Unknown or revoked computer.');
        abort_if($r->header('X-Sync-Schema') !== Node::schema(), 409, 'Version mismatch: update this computer (cloud '.Node::version().').');
        $d->forceFill(['last_seen_at' => now(), 'last_ip' => $r->ip(), 'app_version' => mb_substr((string) $r->header('X-App-Version'), 0, 20)])->save();

        return $d;
    }

    public function pair(Request $r): JsonResponse
    {
        $data = $r->validate(['code' => 'required|string|max:20', 'schema' => 'required|string|max:120']);
        abort_unless(Node::isCloud(), 404);
        $d = SyncDevice::where('pair_code_hash', hash('sha256', strtoupper(trim($data['code']))))
            ->where('pair_expires_at', '>', now())->where('is_active', true)->first();
        abort_unless($d, 422, 'Wrong or expired pairing code.');
        abort_if($data['schema'] !== Node::schema(), 409, 'Version mismatch: install the same version as the main site ('.Node::version().').');

        $token = Str::random(48);
        $d->forceFill(['token_hash' => hash('sha256', $token), 'pair_code_hash' => null, 'pair_expires_at' => null, 'paired_at' => now(), 'last_seen_at' => now(), 'last_push_seq' => 0])->save();
        \App\Sync\Capture::flush();
        $b = $d->branch;

        return response()->json([
            'device_id' => $d->id, 'slot' => $d->slot, 'token' => $token, 'name' => $d->name,
            'branch_id' => $b->id, 'branch_code' => $b->code, 'branch_name' => $b->name, 'version' => Node::version(),
        ]);
    }

    public function ping(Request $r): JsonResponse
    {
        $d = $this->device($r);

        return response()->json(['ok' => true, 'device' => $d->name, 'time' => now()->toIso8601String(), 'version' => Node::version()]);
    }

    public function push(Request $r): JsonResponse
    {
        $d = $this->device($r);
        $data = $r->validate(['seq' => 'required|integer|min:1', 'items' => 'present|array|max:1000', 'pending' => 'nullable|integer|min:0']);
        $seq = (int) $data['seq'];
        if ($seq <= (int) $d->last_push_seq) {
            return response()->json(['ok' => true, 'applied' => 0, 'duplicate' => true, 'merges' => []]);
        }
        $a = DB::transaction(function () use ($d, $data, $seq) {
            $a = (new Applier($d->id, (int) $d->branch_id))->apply($data['items']);
            foreach ($a->issues as $i) {
                DB::table('sync_issues')->insert($i + ['device_id' => $d->id, 'payload' => $i['payload'] ? json_encode($i['payload']) : null, 'created_at' => now(), 'updated_at' => now()]);
            }
            $d->forceFill(['last_push_seq' => $seq, 'pending' => (int) ($data['pending'] ?? 0)])->save();

            return $a;
        });

        return response()->json(['ok' => true, 'applied' => $a->applied, 'issues' => count($a->issues), 'merges' => $a->merges]);
    }

    public function pull(Request $r): JsonResponse
    {
        $d = $this->device($r);
        \App\Sync\Cloud::prepare(); // নতুন খরচের ক্যাটাগরি থাকলে তার হিসাব আগেই
        $after = max(0, (int) $r->query('after', 0));
        $res = Changes::read($after, 400, Changes::forDevice($d->id, (int) $d->branch_id), false);
        $res['snap'] = Changes::checksums();

        return response()->json($res);
    }

    /** নতুন PC-র প্রথম ডেটা: টেবিল ধরে পাতা পাতা (শুধু এই শাখার যা দরকার) */
    public function snapshot(Request $r): JsonResponse
    {
        $d = $this->device($r);
        $t = (string) $r->query('t');
        abort_unless(in_array($t, self::bootstrapTables(), true), 422, 'Unknown table');
        if (in_array($t, Tables::SNAPSHOT, true)) {
            return response()->json(['rows' => Changes::snapshotRows($t), 'more' => false, 'snap' => Changes::checksums()[$t]]);
        }
        $after = (int) $r->query('after', 0);
        $q = DB::table($t)->where('id', '>', $after)->orderBy('id')->limit(1000);
        $this->scope($q, $t, (int) $d->branch_id);
        $rows = array_map(fn ($x) => (array) $x, $q->get()->all());

        return response()->json(['rows' => $rows, 'more' => count($rows) === 1000]);
    }

    /** শুরুর cursor (একটু পেছনে — চলমান লেখা যেন বাদ না পড়ে) */
    public function begin(Request $r): JsonResponse
    {
        $this->device($r);
        $cursor = (int) DB::table('sync_changes')->where('created_at', '<=', now()->subMinutes(5))->max('id');

        // প্রতিটা টেবিলের সবচেয়ে বড় id — PC-র নতুন id এর উপরে থেকে শুরু হবে (সিংক চালুর আগের পুরনো id-র সাথে কখনো না মেলে)
        $max = [];
        foreach (Tables::ORDER as $t) {
            $max[$t] = (int) DB::table($t)->max('id');
        }

        return response()->json(['cursor' => $cursor, 'tables' => self::bootstrapTables(), 'max_ids' => $max]);
    }

    /** এক মুহূর্তের স্টক (একই transaction-এ): গুদামের স্টক, মোট স্টক, আর cursor-এর পরের লেজার লাইন */
    public function stock(Request $r): JsonResponse
    {
        $this->device($r);
        $cursor = (int) $r->query('cursor', 0);

        return DB::transaction(function () use ($cursor) {
            $ids = DB::table('sync_changes')->where('tbl', 'stock_movements')->where('id', '>', $cursor)->pluck('row_id')->unique()->all();

            return response()->json([
                'warehouse_stocks' => DB::table('warehouse_stocks')->get()->map(fn ($x) => (array) $x)->all(),
                'products' => DB::table('products')->pluck('stock', 'id')->all(),
                'variants' => DB::table('product_variants')->pluck('stock', 'id')->all(),
                'movements' => DB::table('stock_movements')->whereIn('id', $ids ?: [0])->get()->map(fn ($x) => (array) $x)->all(),
            ]);
        });
    }

    /** @return string[] */
    public static function bootstrapTables(): array
    {
        return array_values(array_unique(array_merge(Tables::SNAPSHOT,
            array_values(array_diff(Tables::ORDER, ['stock_movements'])))));
    }

    /** শাখার PC-র জন্য কোন সারি */
    private function scope($q, string $t, int $branch): void
    {
        $kind = Tables::kind($t);
        if ($kind === 'master' || $t === 'customers') {
            return;
        }
        $rule = Tables::BRANCH[$t] ?? Tables::SHARED_BRANCH[$t] ?? null;
        if (! $rule) {
            $q->whereRaw('1=0');

            return;
        }
        $whs = DB::table('warehouses')->where('branch_id', $branch)->pluck('id')->all() ?: [0];
        match ($rule[0]) {
            'col' => $q->where($rule[1], $branch),
            'wh' => $q->whereIn($rule[1], $whs),
            'dual' => $q->where(fn ($w) => $w->whereIn($rule[1], $whs)->orWhereIn($rule[2], $whs)),
            'parent' => $q->whereIn($rule[1], $this->parentIds($rule[2], $branch, $whs)),
        };
    }

    private function parentIds(string $pt, int $branch, array $whs)
    {
        $q = DB::table($pt)->select('id');
        $this->scope($q, $pt, $branch);

        return $q;
    }
}
