<?php

namespace App\Services\Garage;

use App\Filament\Support\ProductPicker;
use App\Models\Product;
use App\Models\ProductFitment;
use App\Models\Vehicle;
use App\Models\WarehouseStock;
use App\Services\Inventory\Locations;
use App\Support\ProductSearch;
use App\Support\Qty;
use Illuminate\Support\Collection;

/** পার্টস কোন গাড়ির: জব কার্ডে মানানসই পার্টস আগে দেখায়; সাথে স্টক আর তাক */
class Fitment
{
    /** @return Collection<int, int> এই গাড়িতে লাগে এমন product id */
    public static function productIds(?Vehicle $v): Collection
    {
        if (! $v?->brand) {
            return collect();
        }

        return ProductFitment::where('brand', $v->brand)->where(fn ($q) => $q->whereNull('model')->when($v->model, fn ($w) => $w->orWhere('model', $v->model)))
            ->when($v->year, fn ($q) => $q->where(fn ($w) => $w->whereNull('year_from')->orWhere('year_from', '<=', $v->year))->where(fn ($w) => $w->whereNull('year_to')->orWhere('year_to', '>=', $v->year)))
            ->distinct()->pluck('product_id');
    }

    /** জব কার্ডের পার্টস খোঁজা: key => লেখা ("Fits · নাম · দাম · স্টক · তাক") */
    public static function options(?Vehicle $v, string $term, ?int $warehouseId, bool $price = true): array
    {
        $fits = self::productIds($v);
        $base = fn () => Product::query()->where('status', Product::STATUS_ACTIVE)->with('variants');
        $first = $fits->isEmpty() ? new \Illuminate\Database\Eloquent\Collection : ($term === '' ? $base()->whereKey($fits)->limit(30)->get() : ProductSearch::apply($base()->whereKey($fits), $term, variants: true)->limit(20)->get());
        $rest = $term === '' && $first->isNotEmpty() ? new \Illuminate\Database\Eloquent\Collection : ($term === '' ? $base()->orderByDesc('id')->limit(20)->get() : ProductSearch::apply($base()->whereKeyNot($first->modelKeys()), $term, variants: true)->limit(25)->get());
        $all = $first->concat($rest);
        $stock = $warehouseId ? WarehouseStock::where('warehouse_id', $warehouseId)->whereIn('product_id', $all->modelKeys())->get()->groupBy('product_id') : collect();
        $shelf = Locations::on() ? app(Locations::class)->forProducts($all->modelKeys(), $warehouseId) : null;
        $out = [];
        foreach ($all as $p) {
            foreach (ProductPicker::linesOf($p, $price) as $key => $label) {
                $vid = ProductPicker::parse((string) $key)[1];
                $qty = (float) ($stock->get($p->id)?->firstWhere('vkey', $vid ?? 0)?->qty ?? 0);
                $place = $shelf ? Locations::text(Locations::pick($shelf, $p->id, $vid)) : null;
                $out[$key] = ($fits->contains($p->id) ? '✓ Fits · ' : '').$label.' · '.($qty > 0 ? 'stock '.Qty::fmt($qty) : 'no stock').($place ? ' · '.$place : '');
            }
        }

        return $out;
    }
}
