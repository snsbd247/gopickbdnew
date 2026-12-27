<?php

namespace App\Services\Pharmacy;

use App\Models\Category;
use App\Models\Medicine;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\Supplier;
use App\Services\Inventory\StockService;
use App\Support\Qty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * ওষুধের তালিকা আর শুরুর স্টক Excel/CSV থেকে। আগে read() দিয়ে যাচাই, তারপর save()।
 * একই ফাইল দুবার দিলে ওষুধ শুধু আপডেট হয়, আর একই ব্যাচের স্টক দ্বিতীয়বার যোগ হয় না।
 */
class MedicineImport
{
    public const MAX_ROWS = 3000;

    /** ঘর => ফাইলে যে যে নামে থাকতে পারে (ছোট হাতের, শুধু অক্ষর আর সংখ্যা) */
    private const HEADS = [
        'name' => ['name', 'medicine', 'medicinename', 'brand', 'brandname', 'product', 'productname', 'item', 'itemname'],
        'generic' => ['generic', 'genericname', 'group'],
        'strength' => ['strength', 'power', 'dose'],
        'form' => ['form', 'type', 'dosageform', 'category'],
        'company' => ['company', 'manufacturer', 'companyname', 'mfg'],
        'supplier' => ['supplier', 'suppliername', 'vendor'],
        'barcode' => ['barcode', 'ean', 'code'],
        'mrp' => ['mrp', 'price', 'sellingprice', 'salesprice', 'saleprice', 'retailprice'],
        'cost' => ['cost', 'costprice', 'purchaseprice', 'buyingprice', 'tradeprice', 'tp'],
        'strip_size' => ['stripsize', 'piecesperstrip', 'pcsperstrip', 'strip', 'piecesinastrip', 'packsize'],
        'box_strips' => ['boxstrips', 'stripsperbox', 'box', 'stripsinabox'],
        'rx' => ['rx', 'prescription', 'needsprescription', 'prescriptionneeded'],
        'batch' => ['batch', 'batchno', 'batchnumber', 'lot', 'lotno'],
        'expiry' => ['expiry', 'expirydate', 'exp', 'expdate', 'expire', 'expiredate'],
        'stock' => ['stock', 'qty', 'quantity', 'openingstock', 'balance'],
        'reorder' => ['reorder', 'reorderlevel', 'minimumstock', 'minstock', 'lowstock'],
    ];

    public const TEMPLATE = ['Name', 'Generic', 'Strength', 'Form', 'Company', 'Supplier', 'Barcode', 'Strip size', 'Strips per box', 'MRP', 'Cost', 'Prescription', 'Batch', 'Expiry', 'Stock', 'Reorder level'];

    /**
     * @param  array{price_unit?:string, stock_unit?:string}  $o  piece | strip | box
     * @return array{rows: array<int, array>, errors: array<int, string>}
     */
    public function read(array $sheet, array $o = []): array
    {
        $map = $this->map($sheet[0] ?? []);
        if (! isset($map['name'], $map['generic'])) {
            throw new RuntimeException('The first row must have the column names. "Name" and "Generic" are needed.');
        }
        if (count($sheet) - 1 > self::MAX_ROWS) {
            throw new RuntimeException('At most '.number_format(self::MAX_ROWS).' rows in one file. Split the file and import the parts one by one.');
        }
        $rows = $errors = [];
        foreach (array_slice($sheet, 1, null, true) as $i => $cells) {
            $g = fn (string $k) => isset($map[$k]) ? trim((string) ($cells[$map[$k]] ?? '')) : '';
            $line = $i + 1;
            try {
                $rows[$line] = $this->row($g, $o);
            } catch (RuntimeException $e) {
                $errors[$line] = $e->getMessage();
            }
        }

        return ['rows' => $rows, 'errors' => $errors];
    }

    private function map(array $head): array
    {
        $out = [];
        foreach ($head as $i => $h) {
            $k = preg_replace('/[^a-z0-9]/', '', strtolower((string) $h));
            foreach (self::HEADS as $f => $names) {
                if (! isset($out[$f]) && in_array($k, $names, true)) {
                    $out[$f] = $i;
                    break;
                }
            }
        }

        return $out;
    }

    private function row(callable $g, array $o): array
    {
        [$name, $generic] = [mb_substr($g('name'), 0, 150), mb_substr($g('generic'), 0, 160)];
        if ($name === '' || $generic === '') {
            throw new RuntimeException('The name and the generic are needed.');
        }
        $strength = mb_substr($g('strength'), 0, 60);
        if ($strength !== '' && ! str_contains($this->flat($name), $this->flat($strength))) {
            $name .= ' '.$strength; // Napa 500 mg আর Napa 120 mg আলাদা ওষুধ
        }
        $strip = max(1, min(1000, (int) ($g('strip_size') ?: 1)));
        $box = max(1, min(1000, (int) ($g('box_strips') ?: 1)));
        $size = ['piece' => 1, 'strip' => $strip, 'box' => $strip * $box];
        $mrp = $this->number($g('mrp'), 'MRP');
        $cost = $this->number($g('cost'), 'cost');
        $stock = $this->number($g('stock'), 'stock') ?? 0.0;
        $by = $size[$o['price_unit'] ?? 'strip'] ?? 1;
        $stock = Qty::of($stock * ($size[$o['stock_unit'] ?? 'piece'] ?? 1));
        $expiry = self::date($g('expiry'));
        if ($g('expiry') !== '' && ! $expiry) {
            throw new RuntimeException('The expiry date "'.mb_substr($g('expiry'), 0, 20).'" could not be read. Write it like 2027-12-31 or 12/2027.');
        }
        if ($stock > 0 && (! $expiry || $g('batch') === '')) {
            throw new RuntimeException('Stock needs a batch number and an expiry date.');
        }
        if ($mrp !== null && $cost !== null && $cost > $mrp) {
            throw new RuntimeException('The cost is more than the MRP.');
        }

        return [
            'name' => $name, 'generic' => $generic, 'strength' => $strength ?: null, 'form' => $this->form($g('form')), 'company' => mb_substr($g('company'), 0, 120) ?: null,
            'supplier' => mb_substr($g('supplier'), 0, 160) ?: null, 'barcode' => mb_substr($g('barcode'), 0, 60) ?: null, 'strip_size' => $strip, 'box_strips' => $box,
            'rx' => $g('rx') === '' ? null : in_array(strtolower($g('rx')), ['1', 'y', 'yes', 'true', 'rx', 'needed'], true),
            'mrp' => $mrp !== null ? round($mrp / $by, 4) : null, 'cost' => $cost !== null ? round($cost / $by, 4) : null,
            'batch' => mb_substr($g('batch'), 0, 60) ?: null, 'expiry' => $expiry, 'stock' => $stock, 'reorder' => $this->number($g('reorder'), 'reorder level'),
        ];
    }

    private function flat(string $s): string
    {
        return preg_replace('/\s+/u', '', mb_strtolower($s));
    }

    private function number(string $v, string $what): ?float
    {
        $v = trim(str_replace([',', '৳', 'Tk', 'tk'], '', $v));
        if ($v === '') {
            return null;
        }
        if (! is_numeric($v) || (float) $v < 0 || (float) $v > 9_999_999) {
            throw new RuntimeException('The '.$what.' "'.mb_substr($v, 0, 20).'" is not a number.');
        }

        return (float) $v;
    }

    private function form(string $v): ?string
    {
        $short = ['tab' => 'Tablet', 'tabs' => 'Tablet', 'cap' => 'Capsule', 'caps' => 'Capsule', 'syp' => 'Syrup', 'susp' => 'Suspension', 'inj' => 'Injection', 'oint' => 'Ointment', 'supp' => 'Suppository', 'drop' => 'Drops'];
        $k = strtolower(trim($v, " .\t"));

        return $k === '' ? null : ($short[$k] ?? collect(Medicine::FORMS)->first(fn ($f) => strtolower($f) === $k || strtolower($f).'s' === $k) ?? 'Other');
    }

    /** 2027-12-31, 31/12/2027, 12/2027, Dec-27, Dec 2027; শুধু মাস থাকলে মাসের শেষ দিন */
    public static function date(string $v): ?string
    {
        $v = trim($v);
        $y = fn ($x) => strlen((string) $x) === 2 ? 2000 + (int) $x : (int) $x;
        try {
            if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $v, $m)) {
                $d = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})$#', $v, $m)) {
                $d = [$y($m[3]), (int) $m[2], (int) $m[1]];
            } elseif (preg_match('#^(\d{1,2})[/.\-](\d{4}|\d{2})$#', $v, $m)) {
                $d = [$y($m[2]), (int) $m[1], null];
            } elseif (preg_match('#^([A-Za-z]{3,9})[\s/.\-,]*(\d{4}|\d{2})$#', $v, $m) && ($t = strtotime('1 '.$m[1].' 2000'))) {
                $d = [$y($m[2]), (int) date('n', $t), null];
            } else {
                return null;
            }
            if ($d[1] < 1 || $d[1] > 12 || $d[0] < 2000 || $d[0] > 2100 || ($d[2] !== null && ! checkdate($d[1], $d[2], $d[0]))) {
                return null;
            }

            return $d[2] !== null ? sprintf('%04d-%02d-%02d', ...$d) : Carbon::create($d[0], $d[1], 1)->endOfMonth()->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{created:int, updated:int, batches:int, skipped:int} */
    public function save(array $rows, int $warehouseId, int $categoryId): array
    {
        $n = ['created' => 0, 'updated' => 0, 'batches' => 0, 'skipped' => 0];
        $suppliers = Supplier::pluck('id', 'name')->mapWithKeys(fn ($id, $k) => [mb_strtolower($k) => $id])->all();
        foreach (array_chunk($rows, 200, true) as $chunk) {
            DB::transaction(function () use ($chunk, $warehouseId, $categoryId, &$n, &$suppliers) {
                foreach ($chunk as $r) {
                    $this->one($r, $warehouseId, $categoryId, $n, $suppliers);
                }
            });
        }

        return $n;
    }

    private function one(array $r, int $warehouseId, int $categoryId, array &$n, array &$suppliers): void
    {
        $sid = null;
        if ($r['supplier'] !== null) {
            $sid = $suppliers[mb_strtolower($r['supplier'])] ??= Supplier::create(['name' => $r['supplier'], 'is_active' => true])->id;
        }
        $p = ($r['barcode'] ? Product::where('barcode', $r['barcode'])->first() : null)
            ?? Product::where('name->en', $r['name'])->whereHas('medicine', fn ($q) => $q->where('generic', $r['generic'])->when($r['company'], fn ($w, $c) => $w->where(fn ($x) => $x->where('company', $c)->orWhereNull('company'))))->first();
        $price = array_filter(['price' => $r['mrp'] !== null ? round($r['mrp'], 2) : null, 'cost_price' => $r['cost'] !== null ? round($r['cost'], 2) : null, 'reorder_level' => $r['reorder'], 'barcode' => $r['barcode']], fn ($v) => $v !== null);
        if ($p) {
            $p->update($price + ['track_batches' => true]);
            $n['updated']++;
        } else {
            $p = Product::create($price + ['price' => 0, 'category_id' => $categoryId, 'name' => ['en' => $r['name']], 'slug' => (Str::slug($r['name']) ?: 'medicine').'-'.Str::lower(Str::random(5)),
                'stock' => 0, 'unit' => 'pcs', 'status' => Product::STATUS_ACTIVE, 'track_batches' => true]);
            $n['created']++;
        }
        $m = Medicine::firstOrNew(['product_id' => $p->id]);
        $m->fill(array_filter(['generic' => $r['generic'], 'strength' => $r['strength'], 'form' => $r['form'], 'company' => $r['company'], 'supplier_id' => $sid, 'rx' => $r['rx'],
            'strip_size' => $r['strip_size'], 'box_strips' => $r['box_strips']], fn ($v) => $v !== null))->save();

        if ($r['stock'] <= 0) {
            return;
        }
        $key = ['product_id' => $p->id, 'product_variant_id' => null, 'warehouse_id' => $warehouseId, 'batch_no' => $r['batch'], 'expiry_date' => $r['expiry']];
        if (ProductBatch::withoutGlobalScopes()->where($key)->exists()) {
            $n['skipped']++; // এই ব্যাচ আগেই আছে (একই ফাইল আবার, বা কেনা হয়ে এসেছে)

            return;
        }
        $b = ProductBatch::create($key + ['qty_received' => 0, 'qty_left' => 0, 'unit_cost' => $r['cost'], 'mrp' => $r['mrp']]);
        app(StockService::class)->move($p->id, null, $warehouseId, $r['stock'], 'opening', null, $r['cost'], 'Medicine list', true, $b->id);
        $n['batches']++;
    }

    /** ওষুধের ডিফল্ট ক্যাটাগরি (না থাকলে তৈরি) */
    public static function category(): int
    {
        return (Category::where('slug', 'medicine')->first() ?? Category::create(['name' => ['en' => 'Medicine'], 'slug' => 'medicine', 'is_active' => true]))->id;
    }
}
