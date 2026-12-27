<?php

namespace App\Filament\Support;

use App\Models\Product;

/** পণ্য খোঁজার সিলেক্ট: key = "পণ্যের id" বা "পণ্য-ভ্যারিয়েন্ট" (সাইজ/কালার থাকলে প্রতিটা আলাদা লাইন) */
class ProductPicker
{
    /** $price: বিক্রির দাম দেখাবে (কেনার ফর্মে নয়) */
    public static function search(string $search, bool $price = true): array
    {
        $q = Product::query()->where('status', Product::STATUS_ACTIVE)->with('variants')
            ->where(fn ($w) => $w->where('name->en', 'like', "%{$search}%")->orWhere('name->bn', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")->orWhere('barcode', $search));

        return self::options($q->limit(25)->get(), $price);
    }

    public static function label(?string $key, bool $price = true): ?string
    {
        if (! $key) {
            return null;
        }
        $p = Product::withTrashed()->with('variants')->find((int) explode('-', $key)[0]);

        return $p ? (self::options(collect([$p]), $price)[$key] ?? $p->getTranslation('name', 'en')) : null;
    }

    /** @return array{0: int, 1: ?int} */
    public static function parse(?string $key): array
    {
        [$pid, $vid] = array_pad(explode('-', (string) $key), 2, null);

        return [(int) $pid, $vid ? (int) $vid : null];
    }

    /** একটা পণ্যের সব লাইন (ভ্যারিয়েন্টসহ): key => লেখা */
    public static function linesOf(Product $p, bool $price = true): array
    {
        return self::options(collect([$p]), $price);
    }

    private static function options($products, bool $price = true): array
    {
        $out = [];
        foreach ($products as $p) {
            $name = $p->getTranslation('name', 'en');
            if ($p->has_variants && $p->variants->isNotEmpty()) {
                foreach ($p->variants as $v) {
                    $out[$p->id.'-'.$v->id] = $name.' — '.$v->label().($price ? ' · ৳'.number_format((float) ($v->sale_price ?: $v->price ?: $p->sale_price ?: $p->price)) : '');
                }
            } else {
                $out[(string) $p->id] = $name.($price ? ' · ৳'.number_format((float) ($p->sale_price ?: $p->price)) : ($p->sku ? ' ('.$p->sku.')' : ''));
            }
        }

        return $out;
    }
}
