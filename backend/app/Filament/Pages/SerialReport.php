<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\WarehouseStock;
use App\Models\WarrantyClaim;
use App\Services\Serial\Serials;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * সিরিয়াল আর ওয়ারেন্টির রিপোর্ট (মডিউল serials): স্টক বনাম সিরিয়াল, শিগগির ওয়ারেন্টি শেষ,
 * কোন পণ্য/সাপ্লায়ারে বেশি ক্লেইম, আর গুদামে স্ক্যান করে স্টক চেক।
 */
class SerialReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $title = 'Serial & warranty report';
    protected static ?string $slug = 'serial-report';
    protected static string $view = 'filament.pages.serial-report';
    protected static bool $shouldRegisterNavigation = false;

    public ?int $warehouse = null;

    public string $scanned = '';

    public ?array $audit = null;

    public static function canAccess(): bool
    {
        return Serials::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->warehouse = app(\App\Services\Inventory\StockService::class)->defaultWarehouse()->id;
    }

    /** সিরিয়ালের পণ্য: গুদামের স্টক বনাম স্টকে থাকা সিরিয়াল (না মিললে সিরিয়াল যোগ/চেক করতে হবে) */
    public function stockRows(): Collection
    {
        $products = Product::where('track_serial', true)->orderBy('id')->limit(200)->get(['id', 'name', 'sku', 'stock', 'has_variants']);
        $wh = \App\Support\Branches::filterWarehouseIds();
        $serials = Serials::q()->where('status', ProductSerial::IN_STOCK)->whereIn('product_id', $products->pluck('id'))
            ->when($wh !== null, fn ($q) => $q->whereIn('warehouse_id', $wh ?: [0]))
            ->selectRaw('product_id, count(*) c')->groupBy('product_id')->pluck('c', 'product_id');
        $stock = WarehouseStock::whereIn('product_id', $products->pluck('id'))->when($wh !== null, fn ($q) => $q->whereIn('warehouse_id', $wh ?: [0]))
            ->selectRaw('product_id, sum(qty) q')->groupBy('product_id')->pluck('q', 'product_id');
        $sold = Serials::q()->whereIn('product_id', $products->pluck('id'))->where('status', ProductSerial::SOLD)
            ->selectRaw('product_id, count(*) c')->groupBy('product_id')->pluck('c', 'product_id');

        return $products->map(fn (Product $p) => ['product' => $p, 'stock' => (float) ($stock[$p->id] ?? 0),
            'serials' => (int) ($serials[$p->id] ?? 0), 'sold' => (int) ($sold[$p->id] ?? 0)]);
    }

    public function ending(): Collection
    {
        return Serials::q()->with(['product:id,name', 'order:id,order_no,name,phone'])->where('status', ProductSerial::SOLD)
            ->whereBetween('warranty_until', [now()->toDateString(), now()->addDays(30)->toDateString()])->orderBy('warranty_until')->limit(50)->get();
    }

    /** গত ১২ মাসে ক্লেইম: পণ্য অনুযায়ী আর সাপ্লায়ার অনুযায়ী (বিক্রির তুলনায় %) */
    public function claimRates(): array
    {
        $from = now()->subYear();
        $byProduct = WarrantyClaim::where('created_at', '>=', $from)->whereNotNull('product_id')->where('status', '!=', WarrantyClaim::CANCELLED)
            ->selectRaw('product_id, count(*) c')->groupBy('product_id')->orderByDesc('c')->limit(15)->pluck('c', 'product_id');
        $soldByProduct = Serials::q()->whereIn('product_id', $byProduct->keys())->whereNotNull('sold_at')->where('sold_at', '>=', $from)
            ->selectRaw('product_id, count(*) c')->groupBy('product_id')->pluck('c', 'product_id');
        $names = Product::withTrashed()->whereIn('id', $byProduct->keys())->get()->keyBy('id');
        $products = $byProduct->map(fn ($c, $pid) => ['name' => $names[$pid]?->name ?? '#'.$pid, 'claims' => (int) $c, 'sold' => (int) ($soldByProduct[$pid] ?? 0)])->values();

        $bySupplier = DB::table('warranty_claims as c')->join('product_serials as s', 's.id', '=', 'c.product_serial_id')
            ->leftJoin('suppliers as sp', 'sp.id', '=', 's.supplier_id')->where('c.created_at', '>=', $from)->where('c.status', '!=', WarrantyClaim::CANCELLED)
            ->selectRaw('s.supplier_id, max(sp.name) name, count(*) c')->groupBy('s.supplier_id')->orderByDesc('c')->limit(15)->get();
        $soldBySupplier = Serials::q()->whereNotNull('sold_at')->where('sold_at', '>=', $from)->selectRaw('supplier_id, count(*) c')->groupBy('supplier_id')->pluck('c', 'supplier_id');
        $suppliers = $bySupplier->map(fn ($r) => ['name' => $r->name ?? 'No supplier', 'claims' => (int) $r->c, 'sold' => (int) ($soldBySupplier[$r->supplier_id ?? ''] ?? 0)]);

        return ['products' => $products, 'suppliers' => $suppliers];
    }

    public function claimCounts(): array
    {
        return WarrantyClaim::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all();
    }

    // ---------- স্টক চেক (স্ক্যান) ----------

    public function runAudit(): void
    {
        abort_unless($this->warehouse && \App\Models\Warehouse::whereKey($this->warehouse)->exists(), 404);
        $r = app(Serials::class)->audit((int) $this->warehouse, Serials::parse($this->scanned));
        $this->audit = ['ok' => $r['ok']->count(), 'missing' => $r['missing']->map(fn ($s) => ['id' => $s->id, 'serial' => $s->serial, 'name' => $s->product?->name])->all(),
            'unknown' => $r['unknown']];
    }

    public function markMissingLost(): void
    {
        abort_unless(Permissions::can('serials', 'edit') && $this->audit, 403);
        $svc = app(Serials::class);
        $n = 0;
        foreach ($this->audit['missing'] as $m) {
            if ($s = ProductSerial::find($m['id'])) {
                try {
                    $svc->setCondition($s, ProductSerial::LOST, 'Not found in stock check', auth()->user());
                    $n++;
                } catch (\RuntimeException) {
                    // এর মধ্যে বিক্রি/বদল হয়ে গেছে
                }
            }
        }
        $this->audit = null;
        Notification::make()->title($n.' pieces marked lost — stock reduced')->success()->send();
    }
}
