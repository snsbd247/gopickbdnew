<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * পণ্য খোঁজার একটাই নিয়ম (মালিকের অনুরোধ 2026-12-04: "যেভাবেই লিখি না কেনো সার্চ হবে")।
 *
 * - বড়-ছোট অক্ষর আলাদা নয়: নাম JSON কলামে (utf8mb4_bin), তাই LOWER() দিয়ে তুলনা।
 *   লাইভের MariaDB-তে আগে "rice" লিখলে "Atop Rice" আসত না।
 * - প্রতিটা শব্দ আলাদা মেলে (ক্রম যা-ই হোক): "rice atop" → "Atop Rice"।
 *   একটা শব্দ নাম (EN/BN), SKU বা বারকোড যেকোনোটায় থাকলেই হয়।
 * - বাড়তি স্পেস বাদ। সর্বোচ্চ ৬টা শব্দ।
 */
class ProductSearch
{
    public static function words(string $term): array
    {
        $words = preg_split('/\s+/u', mb_strtolower(trim($term)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_slice(array_values(array_unique($words)), 0, 6);
    }

    /**
     * @param  string  $table  যোগ (join) থাকলে কলামের আগে টেবিলের নাম
     * @param  bool  $variants  ভ্যারিয়েন্টের SKU/বারকোডেও খুঁজবে
     */
    public static function apply(Builder $q, string $term, string $table = 'products', bool $variants = false): Builder
    {
        foreach (self::words($term) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $q->where(function (Builder $w) use ($like, $table, $variants) {
                $w->whereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT({$table}.name, '$.en'))) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(JSON_UNQUOTE(JSON_EXTRACT({$table}.name, '$.bn'))) LIKE ?", [$like])
                    ->orWhereRaw("LOWER({$table}.sku) LIKE ?", [$like])
                    ->orWhereRaw("LOWER({$table}.barcode) LIKE ?", [$like]);
                if (\App\Services\Pharmacy\Pharmacy::on()) { // জেনেরিক, শক্তি বা কোম্পানির নামেও (মডিউল pharmacy)
                    $w->orWhereExists(fn ($m) => $m->selectRaw('1')->from('medicines')->whereColumn('medicines.product_id', $table.'.id')
                        ->where(fn ($g) => $g->where('generic', 'like', $like)->orWhere('strength', 'like', $like)->orWhere('company', 'like', $like)));
                }
                if ($variants) {
                    $w->orWhereHas('variants', fn (Builder $v) => $v->whereRaw('LOWER(sku) LIKE ?', [$like])->orWhereRaw('LOWER(barcode) LIKE ?', [$like]));
                }
            });
        }

        return $q;
    }
}
