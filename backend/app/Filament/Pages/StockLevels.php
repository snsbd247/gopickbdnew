<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\ProductShelfForm;
use App\Filament\Support\Ui;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\Locations;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Inventory → প্রোডাক্টের স্টক (ভ্যারিয়েন্ট মিলিয়ে) — UI.md §৩.চ; ?card=low দিলে শুধু কম স্টক */
class StockLevels extends Page implements HasTable
{
    use InteractsWithTable, NrListPage {
        NrListPage::table insteadof InteractsWithTable;
    }

    public const LOW = 5;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';
    protected static ?string $title = 'Stock levels';
    protected static ?string $slug = 'stock';

    public static function canAccess(): bool
    {
        return \App\Support\Permissions::canOpen(static::class);
    }

    /** স্টক (ভ্যারিয়েন্ট থাকলে যোগফল) — SQL-এ, যাতে সর্ট/ফিল্টার চলে */
    public static function stockSql(): string
    {
        return '(case when products.has_variants = 1 then (select coalesce(sum(v.stock), 0) from product_variants v where v.product_id = products.id) else products.stock end)';
    }

    /** ড্যাশবোর্ডের "Low Stock Products": চালু প্রোডাক্ট, নিজের বা কোনো ভ্যারিয়েন্টের স্টক ≤ ৫ */
    public static function lowQuery(): Builder
    {
        $t = self::LOW;

        return Product::query()->where('status', Product::STATUS_ACTIVE)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $x) => $x->where('has_variants', false)->whereRaw('products.stock <= coalesce(products.reorder_level, ?)', [$t]))
                ->orWhere(fn (Builder $x) => $x->where('has_variants', true)->whereHas('variants', fn (Builder $v) => $v->whereRaw('product_variants.stock <= coalesce(products.reorder_level, ?)', [$t]))));
    }

    private static function showWarehouses(): bool
    {
        return \App\Support\Modules::enabled('inventory') && count(\App\Models\Warehouse::options()) > 1;
    }

    public function nrMeta(): array
    {
        return ['title' => 'Stock Levels', 'subtitle' => 'Current stock of every product and variant — add or correct stock quickly', 'icon' => 'heroicon-o-archive-box', 'unit' => 'products', 'search' => 'Search by product name or SKU...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'New Purchase', 'icon' => 'heroicon-o-shopping-bag', 'url' => \App\Filament\Resources\PurchaseResource::getUrl('create')],
            ['label' => 'Low Stock', 'icon' => 'heroicon-o-exclamation-triangle', 'url' => static::getUrl().'?card=low', 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        $s = static::stockSql();
        $active = fn () => Product::query()->where('status', Product::STATUS_ACTIVE);
        $value = (float) $active()->selectRaw("coalesce(sum(coalesce(cost_price, 0) * {$s}), 0) as v")->value('v');

        return [
            ['Total Products', $active()->count(), 'pink', 'heroicon-o-cube', null],
            ['In Stock', $active()->whereRaw("{$s} > coalesce(products.reorder_level, ?)", [self::LOW])->count(), 'green', 'heroicon-o-check-circle', 'in'],
            ['Low Stock', $active()->whereRaw("{$s} between 1 and coalesce(products.reorder_level, ?)", [self::LOW])->count(), 'amber', 'heroicon-o-exclamation-triangle', 'low'],
            ['Out of Stock', $active()->whereRaw("{$s} <= 0")->count(), 'red', 'heroicon-o-x-circle', 'out'],
            ['Units in Stock', (int) $active()->selectRaw("coalesce(sum({$s}), 0) as u")->value('u'), 'blue', 'heroicon-o-archive-box', null],
            ['Stock Value (cost)', Ui::money($value), 'purple', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $s = static::stockSql();

        return match ($card) {
            'in' => $q->whereRaw("{$s} > coalesce(products.reorder_level, ?)", [self::LOW]),
            'low' => $q->whereRaw("{$s} between 1 and coalesce(products.reorder_level, ?)", [self::LOW]),
            'out' => $q->whereRaw("{$s} <= 0"),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'category' => ['All Categories', Category::with('children')->whereNull('parent_id')->orderBy('sort')->get()
                ->flatMap(fn (Category $c) => [$c->id => $c->name] + $c->children->mapWithKeys(fn ($ch) => [$ch->id => '— '.$ch->name])->all())->all()],
            'stock' => ['Stock: All', ['in' => 'In stock', 'low' => 'Low stock', 'out' => 'Out of stock']],
            'type' => ['All Types', ['simple' => 'No variants', 'variants' => 'With variants']],
        ] + (\App\Support\Modules::enabled('inventory') && count(\App\Models\Warehouse::options()) > 1
            ? ['warehouse' => ['All warehouses', \App\Models\Warehouse::options()]] : [])
            + (Locations::on() ? ['shelf' => ['Shelf: All', ['none' => 'No shelf set', 'set' => 'On a shelf']]] : []);
    }

    public function nrApply(Builder $q): Builder
    {
        if (($c = $this->fv('category')) && ($cat = Category::find($c))) {
            $q->whereIn('products.category_id', $cat->selfAndChildIds());
        }
        if ($s = $this->fv('stock')) {
            $this->nrScope($q, $s);
        }
        $q->when($this->fv('warehouse'), fn ($q, $w) => $q->whereIn('products.id', \App\Models\WarehouseStock::where('warehouse_id', $w)->where('qty', '>', 0)->select('product_id')));
        if (Locations::on() && ($s = $this->fv('shelf'))) {
            $s === 'none' ? $q->whereDoesntHave('locations') : $q->whereHas('locations');
        }
        match ($this->fv('type')) {
            'simple' => $q->where('has_variants', false),
            'variants' => $q->where('has_variants', true),
            default => null,
        };

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name->en', 'name->bn', 'sku'];
    }

    public function nrBaseTable(Table $table): Table
    {
        return $table
            ->query(fn () => Product::query()->where('products.status', Product::STATUS_ACTIVE)
                ->with(['category:id,name', 'mainImage', 'variants:id,product_id,stock,options,sku', ...(Locations::on() ? ['locations.location'] : []),
                    ...(self::showWarehouses() ? ['warehouseStocks' => fn ($q) => $q->where('qty', '!=', 0)->with('warehouse:id,code')] : [])])
                ->select('products.*')->selectRaw(self::stockSql().' as total_stock'))
            ->defaultSort('total_stock')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Product')->html()
                    ->formatStateUsing(fn ($state, Product $r) => Ui::thumb($r->mainImage?->path, $r->name, $r->sku)),
                Tables\Columns\TextColumn::make('category.name')->label('Category')->placeholder('—'),
                Tables\Columns\TextColumn::make('total_stock')->label('Stock')->sortable()->html()->alignCenter()
                    ->formatStateUsing(fn ($state, $record) => ProductResource::stockPill((float) $state, $record?->unitLabel())),
                Tables\Columns\TextColumn::make('shelf')->label('Shelf')->placeholder('—')->wrap()->visible(fn () => Locations::on())
                    ->state(fn (Product $r) => $r->locations->sortByDesc('is_main')->map(fn ($l) => $l->location?->code)->filter()->unique()->take(3)->implode(', ') ?: null),
                Tables\Columns\TextColumn::make('variant_stock')->label('By variant')->placeholder('—')->wrap()
                    ->state(fn (Product $r) => $r->has_variants ? $r->variants->map(fn ($v) => collect($v->options)->filter()->implode('/').': '.$v->stock)->implode(', ') : null),
                Tables\Columns\TextColumn::make('by_warehouse')->label('By warehouse')->wrap()->visibleFrom('2xl')
                    ->visible(fn () => self::showWarehouses())
                    ->state(fn (Product $r) => $r->warehouseStocks->where('qty', '!=', 0)
                        ->groupBy('warehouse_id')->map(fn ($g) => ($g->first()->warehouse?->code ?? '?').': '.$g->sum('qty'))->implode(', ') ?: '—'),
                Tables\Columns\TextColumn::make('cost_price')->label('Cost')->formatStateUsing(fn ($state) => Ui::money($state))->placeholder('—'),
                Tables\Columns\TextColumn::make('stock_value')->label('Value')
                    ->state(fn (Product $r) => Ui::money((float) $r->cost_price * max(0, (float) $r->total_stock))),
            ])
            ->actions([
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Details & stock history')
                    ->url(fn (Product $r) => ProductResource::getUrl('view', ['record' => $r])),
                Tables\Actions\Action::make('edit')->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit product')
                    ->url(fn (Product $r) => ProductResource::getUrl('edit', ['record' => $r])),
                Tables\Actions\Action::make('adjust')->iconButton()->icon('heroicon-o-plus-circle')->color('primary')->tooltip('Add / correct stock')
                    ->modalHeading(fn (Product $r) => 'Stock · '.$r->name)
                    ->form(fn (Product $r) => [
                        Forms\Components\Select::make('variant_id')->label('Variant')->required()
                            ->options($r->variants->mapWithKeys(fn ($v) => [$v->id => collect($v->options)->filter()->implode(' / ').' (now '.$v->stock.')']))
                            ->visible($r->has_variants),
                        Forms\Components\Select::make('warehouse_id')->label('Warehouse')->required()
                            ->options(fn () => \App\Models\Warehouse::options())
                            ->default(fn () => app(\App\Services\Inventory\StockService::class)->currentWarehouse()->id)
                            ->visible(fn () => count(\App\Models\Warehouse::options()) > 1),
                        Forms\Components\TextInput::make('change')->label('Add (+) or remove (−) '.($r->unitLabel() ?? 'units'))->numeric()->required()
                            ->rule($r->isWeighed() ? 'numeric' : 'integer')
                            ->helperText('E.g. 10 = add 10, -3 = remove 3. For new stock, receive it through Purchases instead — the cost price is updated too.')
                            ->rule('not_in:0'),
                        Forms\Components\TextInput::make('note')->label('Reason')->maxLength(200)->placeholder('e.g. found in store, gift, lost'),
                    ])
                    ->action(function (Product $r, array $data) {
                        $change = \App\Support\Qty::forProduct($r, $data['change'] < 0 ? -$data['change'] : $data['change']) * ($data['change'] < 0 ? -1 : 1);
                        $s = app(\App\Services\Inventory\StockService::class);
                        try {
                            $s->adjust($r->id, $r->has_variants ? (int) $data['variant_id'] : null, (int) ($data['warehouse_id'] ?? $s->currentWarehouse()->id), $change, $data['note'] ?? null);
                            Notification::make()->title(($change > 0 ? '+' : '').$change.' units saved')->success()->send();
                        } catch (\Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('shelf')->iconButton()->icon('heroicon-o-map-pin')->color('gray')->tooltip('Set shelf')
                    ->visible(fn () => Locations::on() && \App\Support\Permissions::can('locations', 'edit'))
                    ->modalHeading(fn (Product $r) => 'Shelf · '.$r->name)
                    ->form(fn (Product $r) => ProductShelfForm::fields($r))
                    ->action(function (Product $r, array $data) {
                        ProductShelfForm::save($r, $data);
                        Notification::make()->title('Shelf saved')->success()->send();
                    }),
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('Stock history')
                    ->visible(fn () => \App\Support\Modules::enabled('inventory'))
                    ->url(fn (Product $r) => \App\Filament\Resources\StockMovementResource::getUrl().'?product='.$r->id),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('po')->label('Create purchase order')->icon('heroicon-o-shopping-bag')
                    ->visible(fn () => \App\Support\Modules::enabled('purchases'))
                    ->form([
                        Forms\Components\Select::make('supplier_id')->label('Supplier')->required()->searchable()
                            ->options(fn () => \App\Models\Supplier::orderBy('name')->pluck('name', 'id')),
                    ])
                    ->action(function ($records, array $data) {
                        $po = \App\Services\Inventory\ReorderService::draftPurchase($records, (int) $data['supplier_id']);
                        return redirect(\App\Filament\Resources\PurchaseResource::getUrl('edit', ['record' => $po]));
                    }),
                Tables\Actions\BulkAction::make('labels')->label('Print barcode labels')->icon('heroicon-o-qr-code')
                    ->form([Forms\Components\TextInput::make('copies')->label('Labels per product / variant')->integer()->minValue(1)->maxValue(50)->default(1)->required()])
                    ->action(fn ($records, array $data, $livewire) => $livewire->js('window.open('.json_encode(route('admin.labels', ['items' => $records->load('variants')
                        ->flatMap(fn (Product $p) => $p->has_variants ? $p->variants->map(fn ($v) => $p->id.'-'.$v->id.':'.(int) $data['copies']) : [$p->id.':'.(int) $data['copies']])->implode(',')])).', "_blank")')),
            ]);
    }
}
