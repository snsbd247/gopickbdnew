<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Product;
use App\Services\Report\OrderCsvExporter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * প্রোডাক্ট CSV — Export আর Import একই কলামে (Excel-এ এডিট করে আবার Import করা যায়)।
 * Import: SKU মিললে আপডেট, না মিললে নতুন প্রোডাক্ট (ড্রাফট নয় — status কলাম অনুযায়ী)।
 * ছবি আর ভ্যারিয়েন্ট CSV-তে নেই — সেগুলো অ্যাডমিন থেকে।
 */
class ProductCsv
{
    public const COLUMNS = ['sku', 'name_en', 'name_bn', 'category_slug', 'price', 'sale_price', 'cost_price', 'stock', 'status', 'is_featured', 'short_description_en', 'short_description_bn'];
    public const MAX_ROWS = 5000;

    public function download(Builder $query, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS);
            (clone $query)->with('category:id,slug')->reorder()->orderBy('products.id')
                ->chunkById(300, function ($products) use ($out) {
                    foreach ($products as $p) {
                        fputcsv($out, array_map([OrderCsvExporter::class, 'safe'], [
                            $p->sku, $p->getTranslation('name', 'en', false), $p->getTranslation('name', 'bn', false), $p->category?->slug,
                            (float) $p->price, $p->sale_price !== null ? (float) $p->sale_price : '', $p->cost_price !== null ? (float) $p->cost_price : '',
                            \App\Support\Qty::fmt($p->stock), $p->status, $p->is_featured ? 1 : 0,
                            $p->getTranslation('short_description', 'en', false), $p->getTranslation('short_description', 'bn', false),
                        ]));
                    }
                }, 'products.id', 'id');
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return array{created:int, updated:int, errors:array<int,string>} */
    public function import(string $path): array
    {
        $fh = fopen($path, 'r');
        $first = fgets($fh);
        $first = preg_replace('/^\xEF\xBB\xBF/', '', (string) $first);
        $header = array_map(fn ($h) => Str::snake(trim((string) $h)), str_getcsv($first));
        $missing = array_diff(['name_en', 'category_slug', 'price'], $header);
        if ($missing) {
            fclose($fh);

            return ['created' => 0, 'updated' => 0, 'errors' => [0 => 'Missing columns: '.implode(', ', $missing).'. Download Export once to get the right format.']];
        }

        $cats = Category::pluck('id', 'slug');
        $created = $updated = 0;
        $errors = [];
        $line = 1;
        DB::transaction(function () use ($fh, $header, $cats, &$created, &$updated, &$errors, &$line) {
            while (($cells = fgetcsv($fh)) !== false) {
                $line++;
                if ($line > self::MAX_ROWS + 1) {
                    $errors[$line] = 'Stopped: more than '.self::MAX_ROWS.' rows.';
                    break;
                }
                if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
                    continue;
                }
                $r = array_combine($header, array_pad(array_slice($cells, 0, count($header)), count($header), null));
                $r = array_map(fn ($v) => is_string($v) ? trim(ltrim($v, "'")) : $v, $r);

                $name = (string) ($r['name_en'] ?? '');
                $catId = $cats[$r['category_slug'] ?? ''] ?? null;
                $price = $r['price'] ?? null;
                if ($name === '' || ! $catId || ! is_numeric($price) || $price < 0) {
                    $errors[$line] = ! $catId ? 'Unknown category "'.($r['category_slug'] ?? '').'"' : 'Name and a valid price are required';

                    continue;
                }
                $sale = is_numeric($r['sale_price'] ?? null) && (float) $r['sale_price'] > 0 ? (float) $r['sale_price'] : null;
                if ($sale !== null && $sale >= (float) $price) {
                    $errors[$line] = 'Sale price must be lower than price';

                    continue;
                }
                $status = in_array($r['status'] ?? '', [Product::STATUS_ACTIVE, Product::STATUS_DRAFT, Product::STATUS_ARCHIVED], true) ? $r['status'] : Product::STATUS_DRAFT;
                $data = [
                    'category_id' => $catId,
                    'name' => array_filter(['en' => $name, 'bn' => $r['name_bn'] ?? null]),
                    'price' => (float) $price,
                    'sale_price' => $sale,
                    'cost_price' => is_numeric($r['cost_price'] ?? null) ? (float) $r['cost_price'] : null,
                    'stock' => max(0, \App\Support\Qty::of($r['stock'] ?? 0)),
                    'status' => $status,
                    'is_featured' => in_array(strtolower((string) ($r['is_featured'] ?? '')), ['1', 'yes', 'true'], true),
                ];
                $short = array_filter(['en' => $r['short_description_en'] ?? null, 'bn' => $r['short_description_bn'] ?? null]);
                if ($short) {
                    $data['short_description'] = $short;
                }

                $sku = $r['sku'] ?? null;
                $existing = $sku ? Product::withTrashed()->where('sku', $sku)->first() : null;
                if ($existing) {
                    if ($existing->has_variants) {
                        unset($data['stock']); // ভ্যারিয়েন্টের স্টক অ্যাডমিন থেকে
                    }
                    $existing->update($data);
                    $updated++;
                } else {
                    Product::create($data + [
                        'sku' => $sku ?: null,
                        'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
                    ]);
                    $created++;
                }
            }
        });
        fclose($fh);

        return ['created' => $created, 'updated' => $updated, 'errors' => $errors];
    }
}
