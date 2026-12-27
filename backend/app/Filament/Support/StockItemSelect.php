<?php

namespace App\Filament\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Forms\Components\Select;

/**
 * পণ্য বা ভ্যারিয়েন্ট বাছাই (ফেজ ১১): মান "12" (প্রোডাক্ট) বা "12:45" (প্রোডাক্ট:ভ্যারিয়েন্ট)।
 * হাজারো প্রোডাক্ট থাকতে পারে, তাই সার্চ করে ৫০টা পর্যন্ত দেখায়।
 */
class StockItemSelect
{
    public static function make(string $name = 'item'): Select
    {
        return Select::make($name)->label('Product')->searchable()->required()
            ->getSearchResultsUsing(fn (string $search) => self::search($search))
            ->getOptionLabelUsing(fn ($value) => self::label((string) $value));
    }

    public static function search(string $s): array
    {
        $products = \App\Support\ProductSearch::apply(Product::query()->with('variants:id,product_id,options,sku'), $s, variants: true)
            ->limit(30)->get();
        $places = app(\App\Services\Inventory\Locations::class)->forProducts($products->pluck('id')->all()); // তাক জানা থাকলে নামের পাশে
        $at = fn (int $p, ?int $v = null) => ($t = \App\Services\Inventory\Locations::text(\App\Services\Inventory\Locations::pick($places, $p, $v))) ? ' · 📍'.$t : '';
        $out = [];
        foreach ($products as $p) {
            if ($p->has_variants) {
                foreach ($p->variants as $v) {
                    $out[$p->id.':'.$v->id] = $p->name.' — '.self::variantLabel($v).$at($p->id, $v->id);
                }
            } else {
                $out[(string) $p->id] = $p->name.($p->sku ? ' ('.$p->sku.')' : '').$at($p->id);
            }
        }

        return array_slice($out, 0, 50, true);
    }

    public static function label(string $value): ?string
    {
        [$pid, $vid] = self::parse($value);
        $p = Product::withTrashed()->find($pid);
        if (! $p) {
            return null;
        }
        $v = $vid ? ProductVariant::find($vid) : null;

        return $p->name.($v ? ' — '.self::variantLabel($v) : '');
    }

    /** @return array{0: int, 1: ?int} */
    public static function parse(?string $value): array
    {
        $parts = explode(':', (string) $value);

        return [(int) $parts[0], isset($parts[1]) && $parts[1] !== '' ? (int) $parts[1] : null];
    }

    public static function value(int $productId, ?int $variantId): string
    {
        return $variantId ? $productId.':'.$variantId : (string) $productId;
    }

    public static function variantLabel(ProductVariant $v): string
    {
        return collect($v->options)->filter()->implode(' / ') ?: ($v->sku ?: 'Variant '.$v->id);
    }
}
