<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\ProductVariant;
use App\Models\StockLocation;
use App\Models\Warehouse;
use App\Support\Modules;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * পণ্যের জায়গা (মডিউল locations, plan.md §১৪.ঠ-৪): গুদাম → রুম → র‍্যাক → তাক।
 * কোন তাকে কয়টা আছে সেটা রাখা হয় না — স্টক আগের মতো গুদাম ধরে; তাক শুধু খুঁজে পাওয়ার জন্য।
 */
class Locations
{
    public const MAX_NEW = 200;

    public static function on(): bool
    {
        return Modules::enabled('locations');
    }

    /** "Room 1" → R1, "Cold room" → COLDROOM, "A" → A */
    private static function part(?string $v, string $letter = ''): ?string
    {
        $v = mb_strtoupper(trim((string) $v));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^(?:ROOM|RACK|SHELF)\s*(.+)$/u', $v, $m)) {
            $v = $m[1];
        }
        $v = preg_replace('/[^\p{L}\p{N}]+/u', '', $v);

        return ctype_digit($v) && $letter !== '' ? $letter.$v : $v;
    }

    public static function code(?string $room, string $rack, ?string $shelf): string
    {
        $s = self::part($shelf);

        return mb_substr(collect([self::part($room, 'R'), self::part($rack), $s !== null && ctype_digit($s) ? str_pad($s, 2, '0', STR_PAD_LEFT) : $s])->filter(fn ($x) => $x !== null && $x !== '')->implode('-'), 0, 60);
    }

    /** একসাথে অনেক তাক: র‍্যাক "A" বা "A, B, C" বা "A-F", প্রতিটায় ১..N তাক (০ = র‍্যাকটাই জায়গা) */
    public function generate(int $warehouseId, ?string $room, string $racks, int $shelves): int
    {
        $names = self::rackNames($racks);
        $shelves = max(0, $shelves);
        if ($names === []) {
            throw new RuntimeException('Write the rack name, e.g. A or A-F.');
        }
        if (count($names) * max(1, $shelves) > self::MAX_NEW) {
            throw new RuntimeException('At most '.self::MAX_NEW.' shelves at a time.');
        }

        return DB::transaction(function () use ($warehouseId, $room, $names, $shelves) {
            $n = 0;
            $sort = (int) StockLocation::withoutGlobalScopes()->where('warehouse_id', $warehouseId)->max('sort');
            foreach ($names as $rack) {
                foreach ($shelves === 0 ? [null] : range(1, $shelves) as $s) {
                    $code = self::code($room, $rack, $s === null ? null : (string) $s);
                    $l = StockLocation::withoutGlobalScopes()->firstOrCreate(['warehouse_id' => $warehouseId, 'code' => $code],
                        ['room' => trim((string) $room) ?: null, 'rack' => $rack, 'shelf' => $s === null ? null : (string) $s, 'sort' => ++$sort]);
                    $n += $l->wasRecentlyCreated ? 1 : 0;
                }
            }

            return $n;
        });
    }

    /** @return string[] "A-D" → A,B,C,D; "1-5" → 1..5; "A, Glass box" → যেমন লেখা */
    public static function rackNames(string $racks): array
    {
        $out = [];
        foreach (preg_split('/[,;]+/', $racks) ?: [] as $r) {
            $r = trim($r);
            if (preg_match('/^([A-Za-z])\s*-\s*([A-Za-z])$/', $r, $m) && ord(strtoupper($m[2])) >= ord(strtoupper($m[1]))) {
                array_push($out, ...range(strtoupper($m[1]), strtoupper($m[2])));
            } elseif (preg_match('/^(\d{1,3})\s*-\s*(\d{1,3})$/', $r, $m) && (int) $m[2] >= (int) $m[1]) {
                array_push($out, ...array_map('strval', range((int) $m[1], (int) $m[2])));
            } elseif ($r !== '') {
                $out[] = mb_substr($r, 0, 40);
            }
        }

        return array_values(array_unique($out));
    }

    /** তাকে রাখা। $main = এই গুদামে এটাই মূল তাক (আগের মূলটা বাড়তি হয়ে যায়) */
    public function place(StockLocation $l, int $productId, ?int $variantId, bool $main = true): ProductLocation
    {
        return DB::transaction(function () use ($l, $productId, $variantId, $main) {
            $others = ProductLocation::where('product_id', $productId)->where('vkey', $variantId ?? 0)
                ->whereIn('stock_location_id', StockLocation::withoutGlobalScopes()->where('warehouse_id', $l->warehouse_id)->select('id'))->get();
            $row = $others->firstWhere('stock_location_id', $l->id)
                ?? new ProductLocation(['stock_location_id' => $l->id, 'product_id' => $productId, 'product_variant_id' => $variantId, 'vkey' => $variantId ?? 0]);
            $main = $main || $others->where('stock_location_id', '!=', $l->id)->where('is_main', true)->isEmpty();
            $row->is_main = $main;
            $row->save();
            if ($main) {
                $others->where('stock_location_id', '!=', $l->id)->where('is_main', true)->each(fn ($o) => $o->update(['is_main' => false]));
            }

            return $row;
        });
    }

    /** এই গুদামে পণ্যের জায়গা ঠিক এগুলোই (প্রথমটা মূল); খালি = কোথাও নেই */
    public function setFor(int $warehouseId, int $productId, ?int $variantId, array $locationIds): void
    {
        DB::transaction(function () use ($warehouseId, $productId, $variantId, $locationIds) {
            $locs = StockLocation::withoutGlobalScopes()->where('warehouse_id', $warehouseId)->whereIn('id', $locationIds)->get()->keyBy('id');
            ProductLocation::where('product_id', $productId)->where('vkey', $variantId ?? 0)
                ->whereIn('stock_location_id', StockLocation::withoutGlobalScopes()->where('warehouse_id', $warehouseId)->select('id'))
                ->whereNotIn('stock_location_id', $locs->keys())->get()->each->delete();
            foreach (array_values(array_unique(array_map('intval', $locationIds))) as $i => $id) {
                if ($l = $locs->get($id)) {
                    $this->place($l, $productId, $variantId, $i === 0);
                }
            }
        });
    }

    public function remove(ProductLocation $row): void
    {
        DB::transaction(function () use ($row) {
            $wh = $row->location->warehouse_id;
            $row->delete();
            if ($row->is_main) { // বাড়তি তাক থাকলে সেটাই এখন মূল
                ProductLocation::where('product_id', $row->product_id)->where('vkey', $row->vkey)
                    ->whereIn('stock_location_id', StockLocation::withoutGlobalScopes()->where('warehouse_id', $wh)->select('id'))->orderBy('id')->first()?->update(['is_main' => true]);
            }
        });
    }

    /** পুরো তাকের মাল অন্য তাকে */
    public function moveAll(StockLocation $from, StockLocation $to): int
    {
        if ($from->id === $to->id || $from->warehouse_id !== $to->warehouse_id) {
            throw new RuntimeException('Choose another shelf in the same warehouse.');
        }

        return DB::transaction(function () use ($from, $to) {
            $rows = $from->items()->get();
            foreach ($rows as $r) {
                $main = $r->is_main;
                $r->delete();
                $this->place($to, $r->product_id, $r->product_variant_id, $main);
            }

            return $rows->count();
        });
    }

    /** স্ক্যান করা স্টিকার (LOC-12) বা হাতে লেখা কোড (R1-A-03) → তাক */
    public function byCode(string $code, ?int $warehouseId = null): ?StockLocation
    {
        $code = trim($code);
        if (preg_match('/^LOC-(\d+)$/i', $code, $m)) {
            return StockLocation::with('warehouse')->find((int) $m[1]);
        }
        $rows = StockLocation::with('warehouse')->where('code', mb_strtoupper($code))->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->limit(2)->get();

        return $rows->count() === 1 ? $rows->first() : null;
    }

    /**
     * অনেক পণ্যের জায়গা একসাথে। ভ্যারিয়েন্টের নিজের তাক না থাকলে পুরো পণ্যেরটা।
     *
     * @return Collection<string, Collection<int, StockLocation>> "productId-variantId|0" => মূলটা আগে
     */
    public function forProducts(array $productIds, ?int $warehouseId = null): Collection
    {
        if (! self::on() || $productIds === []) {
            return collect();
        }

        return ProductLocation::with('location')->whereIn('product_id', array_unique($productIds))
            ->when($warehouseId, fn ($q) => $q->whereIn('stock_location_id', StockLocation::withoutGlobalScopes()->where('warehouse_id', $warehouseId)->select('id')))
            ->orderByDesc('is_main')->orderBy('id')->get()->filter(fn ($r) => $r->location)
            ->groupBy(fn ($r) => $r->product_id.'-'.$r->vkey)->map(fn ($g) => $g->map->location->values());
    }

    public static function pick(Collection $map, int $productId, ?int $variantId = null): Collection
    {
        return $map->get($productId.'-'.($variantId ?? 0)) ?? $map->get($productId.'-0') ?? collect();
    }

    /** ছোট লেখা: "R1-A-03" বা "R1-A-03, R2-C-01" */
    public static function text(Collection $locs, int $max = 2): ?string
    {
        if ($locs->isEmpty()) {
            return null;
        }

        return $locs->take($max)->map->code->implode(', ').($locs->count() > $max ? ' +'.($locs->count() - $max) : '');
    }

    /**
     * অর্ডার/চালানের লাইনগুলো র‍্যাকের ক্রমে, সাথে জায়গার লেখা (এক চক্করে সব তোলা যায়)।
     *
     * @return array{0: Collection, 1: array<int, ?string>} [সাজানো লাইন, লাইনের id => জায়গা]
     */
    public function pickOrder(Collection $items, ?int $warehouseId): array
    {
        $wh = $warehouseId ?: app(StockService::class)->defaultWarehouse()->id;
        $map = $this->forProducts($items->pluck('product_id')->filter()->all(), $wh);
        $of = fn ($i) => $i->product_id ? self::pick($map, (int) $i->product_id, $i->product_variant_id ? (int) $i->product_variant_id : null) : collect();

        return [$items->sortBy(fn ($i) => $of($i)->first()?->sort ?? PHP_INT_MAX)->values(), $items->mapWithKeys(fn ($i) => [$i->id => self::text($of($i))])->all()];
    }

    /** বাছাইয়ের তালিকা: id => "R1-A-03 — Room 1 · Rack A · Shelf 3" */
    public static function options(?int $warehouseId, string $term = '', int $limit = 50): array
    {
        return StockLocation::with('warehouse')->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))
            ->when(trim($term) !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', '%'.addcslashes(trim($term), '%_\\').'%')
                ->orWhere('room', 'like', '%'.addcslashes(trim($term), '%_\\').'%')->orWhere('rack', 'like', '%'.addcslashes(trim($term), '%_\\').'%')))
            ->orderBy('sort')->orderBy('code')->limit($limit)->get()->mapWithKeys(fn (StockLocation $l) => [$l->id => self::label($l)])->all();
    }

    public static function label(StockLocation $l): string
    {
        return $l->code.' — '.$l->place();
    }

    /**
     * Excel/CSV: SKU বা বারকোড, তাকের কোড, (গুদামের কোড)। তাক না থাকলে তৈরি হয়।
     *
     * @return array{placed: int, created: int, errors: string[]}
     */
    public function import(array $rows, int $defaultWarehouseId): array
    {
        $placed = $created = 0;
        $errors = [];
        $whs = Warehouse::pluck('id', 'code')->mapWithKeys(fn ($id, $c) => [mb_strtoupper($c) => $id]);
        DB::transaction(function () use ($rows, $defaultWarehouseId, $whs, &$placed, &$created, &$errors) {
            foreach ($rows as $n => $r) {
                [$code, $shelf, $wh] = [trim((string) ($r[0] ?? '')), mb_strtoupper(trim((string) ($r[1] ?? ''))), mb_strtoupper(trim((string) ($r[2] ?? '')))];
                if ($code === '' || ($n === 0 && preg_match('/sku|barcode|code/i', $code))) {
                    continue;
                }
                $hit = $this->product($code);
                $whId = $wh === '' ? $defaultWarehouseId : ($whs[$wh] ?? null);
                if (! $hit || $shelf === '' || ! $whId) {
                    $errors[] = 'Row '.($n + 1).': '.(! $hit ? 'no product with "'.$code.'"' : ($shelf === '' ? 'no shelf code' : 'no warehouse "'.$wh.'"'));

                    continue;
                }
                $l = StockLocation::withoutGlobalScopes()->where('warehouse_id', $whId)->where('code', $shelf)->first();
                if (! $l) {
                    $p = explode('-', $shelf, 3);
                    [$room, $rack, $s] = count($p) === 3 ? [preg_replace('/^R(?=\d)/', '', $p[0]), $p[1], $p[2]] : [null, $p[0], $p[1] ?? null];
                    $l = StockLocation::create(['warehouse_id' => $whId, 'code' => mb_substr($shelf, 0, 60), 'room' => $room !== null ? mb_substr($room, 0, 40) : null, 'rack' => mb_substr($rack, 0, 40),
                        'shelf' => $s !== null ? mb_substr(ltrim($s, '0') ?: $s, 0, 40) : null, 'sort' => 1 + (int) StockLocation::withoutGlobalScopes()->where('warehouse_id', $whId)->max('sort')]);
                    $created++;
                }
                $this->place($l, $hit[0], $hit[1]);
                $placed++;
            }
        });

        return ['placed' => $placed, 'created' => $created, 'errors' => $errors];
    }

    /** @return array{0:int, 1:?int}|null বারকোড / SKU / P12-3 */
    public function product(string $code): ?array
    {
        foreach (['barcode', 'sku'] as $col) {
            if ($v = ProductVariant::where($col, $code)->whereHas('product')->first()) {
                return [$v->product_id, $v->id];
            }
            if ($p = Product::where($col, $code)->first()) {
                return [$p->id, null];
            }
        }
        if (preg_match('/^P(\d+)(?:-(\d+))?$/i', $code, $m) && Product::whereKey((int) $m[1])->exists()) {
            $v = isset($m[2]) ? ProductVariant::where('product_id', (int) $m[1])->find((int) $m[2]) : null;

            return [(int) $m[1], $v?->id];
        }

        return null;
    }
}
