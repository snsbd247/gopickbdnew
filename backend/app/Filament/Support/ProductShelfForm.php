<?php

namespace App\Filament\Support;

use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\StockLocation;
use App\Models\Warehouse;
use App\Services\Inventory\Locations;
use Filament\Forms;

/** একটা পণ্যের তাক ঠিক করার ঘর (Stock levels আর পণ্যের পেজ): গুদাম + ভ্যারিয়েন্ট + তাক (প্রথমটা মূল) */
class ProductShelfForm
{
    public static function fields(Product $p): array
    {
        $wh = app(\App\Services\Inventory\StockService::class)->branchWarehouse(\App\Support\Branches::currentId())->id;
        $variants = $p->has_variants ? $p->variants->mapWithKeys(fn ($v) => [$v->id => $v->label()])->all() : [];

        return [
            Forms\Components\Select::make('warehouse_id')->label('Warehouse / shop')->options(fn () => Warehouse::options())->default($wh)->required()->selectablePlaceholder(false)
                ->visible(count(Warehouse::options()) > 1)->live()
                ->afterStateUpdated(fn ($state, $get, $set) => $set('shelves', self::current($p->id, (int) $state, (int) $get('variant_id')))),
            Forms\Components\Select::make('variant_id')->label('For')->options([0 => 'All options'] + $variants)->default(0)->selectablePlaceholder(false)->visible($variants !== [])->live()
                ->helperText('Set one shelf for all, or a different one for a size / colour.')
                ->afterStateUpdated(fn ($state, $get, $set) => $set('shelves', self::current($p->id, (int) ($get('warehouse_id') ?: $wh), (int) $state))),
            Forms\Components\Select::make('shelves')->label('Shelf')->multiple()->searchable()->maxItems(6)->default(self::current($p->id, $wh, 0))
                ->options(fn ($get) => Locations::options((int) ($get('warehouse_id') ?: $wh), '', 200))
                ->getSearchResultsUsing(fn (string $search, $get) => Locations::options((int) ($get('warehouse_id') ?: $wh), $search))
                ->getOptionLabelsUsing(fn (array $values) => StockLocation::whereIn('id', $values)->get()->mapWithKeys(fn ($l) => [$l->id => Locations::label($l)])->all())
                ->helperText('The first one is the main place; add more if the product is kept in two places.'),
        ];
    }

    public static function save(Product $p, array $data): void
    {
        $wh = (int) ($data['warehouse_id'] ?? app(\App\Services\Inventory\StockService::class)->branchWarehouse(\App\Support\Branches::currentId())->id);
        abort_unless(isset(Warehouse::options()[$wh]), 403);
        app(Locations::class)->setFor($wh, $p->id, ((int) ($data['variant_id'] ?? 0)) ?: null, $data['shelves'] ?? []);
    }

    /** @return int[] মূলটা আগে */
    private static function current(int $productId, int $wh, int $variantId): array
    {
        return ProductLocation::where('product_id', $productId)->where('vkey', $variantId)
            ->whereIn('stock_location_id', StockLocation::where('warehouse_id', $wh)->select('id'))->orderByDesc('is_main')->orderBy('id')->pluck('stock_location_id')->all();
    }
}
