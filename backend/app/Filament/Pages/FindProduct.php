<?php

namespace App\Filament\Pages;

use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\StockLocation;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Inventory\Locations;
use App\Support\Permissions;
use App\Support\ProductSearch;
use App\Support\Qty;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;

/**
 * পণ্য কোথায় আছে (মডিউল locations): নাম/SKU/বারকোড → রুম, র‍্যাক, তাক, স্টক।
 * তাকের স্টিকার স্ক্যান করলে সেখানে কী কী থাকে, আর পণ্য স্ক্যান করে ওখানে বসানো যায়।
 */
class FindProduct extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-magnifying-glass';
    protected static ?string $title = 'Find product';
    protected static ?string $slug = 'find-product';
    protected static string $view = 'filament.pages.find-product';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $q = '';

    #[Url]
    public ?int $shelf = null;

    /** "এই তাকে রাখো" ঘরে স্ক্যান */
    public string $add = '';

    public static function canAccess(): bool
    {
        return Locations::on() && Permissions::canOpen(static::class);
    }

    public function canPlace(): bool
    {
        return Permissions::can('locations', 'edit');
    }

    /** Enter / স্ক্যান: তাকের স্টিকার হলে তাক খোলে, নইলে পণ্য খোঁজা */
    public function search(): void
    {
        $this->q = trim(mb_substr($this->q, 0, 100));
        $this->shelf = null;
        if ($this->q !== '' && ($l = app(Locations::class)->byCode($this->q))) {
            $this->shelf = $l->id;
            $this->q = '';
        }
    }

    public function openShelf(int $id): void
    {
        $this->shelf = $id;
        $this->q = '';
    }

    public function location(): ?StockLocation
    {
        return $this->shelf ? StockLocation::with('warehouse')->find($this->shelf) : null;
    }

    /** @return Collection<int, ProductLocation> */
    public function onShelf(StockLocation $l): Collection
    {
        return $l->items()->with(['product.mainImage', 'variant'])->get()->filter(fn ($r) => $r->product && ! $r->product->trashed())->sortBy(fn ($r) => $r->product->name)->values();
    }

    /** @return array<int, array{product: Product, variant: ?string, places: array, stock: float, unit: ?string}> */
    public function results(): array
    {
        if ($this->q === '') {
            return [];
        }
        $products = ProductSearch::apply(Product::query()->with(['mainImage', 'variants']), $this->q, variants: true)->where('status', '!=', 'draft')->limit(20)->get();
        $exact = app(Locations::class)->product($this->q);
        $map = app(Locations::class)->forProducts($products->pluck('id')->all());
        $wh = Warehouse::options();
        $stock = WarehouseStock::whereIn('product_id', $products->pluck('id'))->whereIn('warehouse_id', array_keys($wh))->get();
        $out = [];
        foreach ($products as $p) {
            $lines = $p->has_variants && $p->variants->isNotEmpty() ? $p->variants->map(fn ($v) => [$v->id, $v->label()]) : collect([[null, null]]);
            foreach ($lines as [$vid, $label]) {
                if ($exact && $exact[1] && $vid !== $exact[1]) {
                    continue;
                }
                $locs = Locations::pick($map, $p->id, $vid)->filter(fn ($l) => isset($wh[$l->warehouse_id]))->groupBy('warehouse_id');
                $qty = $stock->where('product_id', $p->id)->where('vkey', $vid ?? 0)->pluck('qty', 'warehouse_id');
                $places = [];
                foreach ($locs->keys()->merge($qty->filter(fn ($x) => $x != 0)->keys())->unique() as $w) {
                    $places[] = ['warehouse' => count($wh) > 1 ? $wh[$w] ?? '' : null, 'locs' => $locs->get($w, collect()), 'stock' => Qty::label((float) ($qty[$w] ?? 0), $p->unitLabel())];
                }
                $out[] = ['product' => $p, 'variant' => $label, 'places' => $places];
            }
        }

        return array_slice($out, 0, 40);
    }

    public function placeProduct(): void
    {
        abort_unless($this->canPlace(), 403);
        $code = trim($this->add);
        $this->add = '';
        if ($code === '' || ! ($l = $this->location())) {
            return;
        }
        if ($other = app(Locations::class)->byCode($code)) { // অন্য তাকের স্টিকার স্ক্যান → সেই তাকে চলে যায়
            $this->shelf = $other->id;

            return;
        }
        $hit = app(Locations::class)->product($code);
        if (! $hit) {
            $found = ProductSearch::apply(Product::query(), $code)->limit(2)->get();
            $hit = $found->count() === 1 ? [$found[0]->id, null] : null;
        }
        if (! $hit) {
            Notification::make()->title('No single product matches “'.$code.'”')->body('Scan the barcode or type the full SKU.')->danger()->send();

            return;
        }
        app(Locations::class)->place($l, $hit[0], $hit[1]);
        Notification::make()->title(Product::find($hit[0])->name.' → '.$l->code)->success()->send();
    }

    public function removeProduct(int $rowId): void
    {
        abort_unless($this->canPlace(), 403);
        if ($l = $this->location()) {
            app(Locations::class)->remove($l->items()->findOrFail($rowId));
        }
    }
}
