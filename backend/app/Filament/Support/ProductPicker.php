<?php

namespace App\Filament\Support;

use App\Models\Product;

/** পণ্য খোঁজার সিলেক্ট: key = "পণ্যের id" বা "পণ্য-ভ্যারিয়েন্ট" (সাইজ/কালার থাকলে প্রতিটা আলাদা লাইন) */
class ProductPicker
{
    public static function search(string $search): array
    {
        $q = Product::query()->where('status', Product::STATUS_ACTIVE)->with('variants')
            ->where(fn ($w) => $w->where('name->en', 'like', "%{$search}%")->orWhere('name->bn', 'like', "%{$search}%")
                ->orWhere('sku', 'like', "%{$search}%")->orWhere('barcode', $search));

        return self::options($q->limit(25)->get());
    }

    public static function label(?string $key): ?string
    {
        if (! $key) {
            return null;
        }
        $p = Product::withTrashed()->with('variants')->find((int) explode('-', $key)[0]);

        return $p ? (self::options(collect([$p]))[$key] ?? $p->getTranslation('name', 'en')) : null;
    }

    /** @return array{0: int, 1: ?int} */
    public static function parse(?string $key): array
    {
        [$pid, $vid] = array_pad(explode('-', (string) $key), 2, null);

        return [(int) $pid, $vid ? (int) $vid : null];
    }

    private static function options($products): array
    {
        $out = [];
        foreach ($products as $p) {
            $name = $p->getTranslation('name', 'en');
            if ($p->has_variants && $p->variants->isNotEmpty()) {
                foreach ($p->variants as $v) {
                    $out[$p->id.'-'.$v->id] = $name.' — '.$v->label().' · ৳'.number_format((float) ($v->sale_price ?: $v->price ?: $p->sale_price ?: $p->price));
                }
            } else {
                $out[(string) $p->id] = $name.' · ৳'.number_format((float) ($p->sale_price ?: $p->price));
            }
        }

        return $out;
    }
}
