<?php

namespace App\Filament\Resources\ProductionRunResource\Pages;

use App\Filament\Resources\ProductionRunResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\BomItem;
use App\Models\Product;
use App\Models\ProductionRun;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Services\Production\Production;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ListProductionRuns extends \Filament\Resources\Pages\ListRecords
{
    use NrListPage;

    protected static string $resource = ProductionRunResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Production', 'subtitle' => 'Make products from materials: materials leave stock, finished products come in at their real cost (materials + wages)', 'icon' => 'heroicon-o-wrench-screwdriver', 'unit' => 'batches', 'search' => 'Search no. or worker...'];
    }

    public function nrButtons(): array
    {
        return Permissions::can('production', 'create') ? [['label' => 'Make products', 'icon' => 'heroicon-o-plus', 'action' => 'make', 'solid' => true]] : [];
    }

    private static function productLabel(?Product $p): ?string
    {
        return $p ? $p->name.($p->sku ? ' · '.$p->sku : '') : null;
    }

    private static function productSearch(string $search, ?int $except = null): array
    {
        return Product::query()->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%'))
            ->limit(30)->get()->mapWithKeys(fn (Product $p) => [$p->id => self::productLabel($p)])->all();
    }

    private static function variants($productId): array
    {
        return $productId ? ProductVariant::where('product_id', $productId)->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()])->all() : [];
    }

    private static function hasVariants($productId): bool
    {
        return $productId && (bool) Product::whereKey($productId)->value('has_variants');
    }

    public function makeAction(): Action
    {
        $fill = fn (Get $get, Set $set) => $get('product_id') && (float) $get('qty') > 0
            ? $set('materials', Production::materialsFor((int) $get('product_id'), (float) $get('qty'))) : null;

        return Action::make('make')->label('Make products')->modalWidth('4xl')
            ->form([
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\Select::make('product_id')->label('Product made')->required()->searchable()->live()->columnSpan(2)
                        ->options(fn () => Product::whereIn('id', BomItem::distinct()->pluck('product_id'))->limit(50)->get()->mapWithKeys(fn ($p) => [$p->id => self::productLabel($p)])->all())
                        ->getSearchResultsUsing(fn (string $search) => self::productSearch($search))
                        ->getOptionLabelUsing(fn ($value) => self::productLabel(Product::find($value)))
                        ->helperText('Products with a recipe are listed first. Set the recipe on the product page → Materials (recipe).')
                        ->afterStateUpdated(function (Get $get, Set $set) use ($fill) {
                            $set('product_variant_id', null);
                            $fill($get, $set);
                        }),
                    Forms\Components\TextInput::make('qty')->label('How many')->numeric()->required()->minValue(0.001)->default(1)->live(onBlur: true)
                        ->afterStateUpdated($fill),
                    Forms\Components\Select::make('product_variant_id')->label('Size / colour')
                        ->options(fn (Get $get) => self::variants($get('product_id')))
                        ->visible(fn (Get $get) => self::hasVariants($get('product_id')))->required(fn (Get $get) => self::hasVariants($get('product_id'))),
                    Forms\Components\Select::make('warehouse_id')->label('Warehouse')->required()
                        ->options(fn () => Warehouse::where('is_active', true)->pluck('name', 'id')->all())
                        ->default(fn () => app(StockService::class)->defaultWarehouse()->id)
                        ->visible(fn () => \App\Support\Modules::enabled('inventory')),
                    Forms\Components\DatePicker::make('made_on')->label('Date')->native(false)->default(now())->maxDate(now())->required(),
                ]),
                Forms\Components\Repeater::make('materials')->label('Materials used')->columns(3)->defaultItems(0)->addActionLabel('Add material')
                    ->schema([
                        Forms\Components\Select::make('product_id')->label('Material')->required()->searchable()->live()
                            ->getSearchResultsUsing(fn (string $search) => self::productSearch($search))
                            ->getOptionLabelUsing(fn ($value) => self::productLabel(Product::withTrashed()->find($value))),
                        Forms\Components\Select::make('product_variant_id')->label('Size / colour')
                            ->options(fn (Get $get) => self::variants($get('product_id')))
                            ->visible(fn (Get $get) => self::hasVariants($get('product_id')))->required(fn (Get $get) => self::hasVariants($get('product_id'))),
                        Forms\Components\TextInput::make('qty')->label('Quantity')->numeric()->required()->minValue(0.001)
                            ->helperText(fn (Get $get) => $get('product_id') ? 'In stock: '.\App\Support\Qty::fmt(app(StockService::class)->qtyIn(
                                (int) ($get('../../warehouse_id') ?: app(StockService::class)->defaultWarehouse()->id), (int) $get('product_id'), $get('product_variant_id') ? (int) $get('product_variant_id') : null)) : null),
                    ]),
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\TextInput::make('labour_cost')->label('Wages (artisan work)')->numeric()->minValue(0)->prefix('৳')->default(0),
                    Forms\Components\TextInput::make('other_cost')->label('Other costs')->numeric()->minValue(0)->prefix('৳')->default(0)
                        ->helperText('Electricity, transport...'),
                    Forms\Components\Select::make('paid_from')->label('Wages & costs paid from')->options(ProductionRun::PAID_FROM)->default('cash'),
                    Forms\Components\TextInput::make('worker')->label('Made by (artisan / team)')->maxLength(120),
                    Forms\Components\TextInput::make('note')->maxLength(255)->columnSpan(2),
                ]),
            ])
            ->action(function (array $data, Action $action) {
                try {
                    $r = app(Production::class)->make($data, auth()->user());
                    Notification::make()->title($r->no.': made '.\App\Support\Qty::fmt($r->qty).' × '.$r->productLabel())
                        ->body('Cost each '.Ui::money((float) $r->unit_cost).' (materials '.Ui::money((float) $r->material_cost).')')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->persistent()->send();
                    $action->halt(); // ফর্ম খোলা থাকে, ঠিক করে আবার চাপা যায়
                }
            });
    }

    public function nrCards(): array
    {
        $m = ProductionRun::where('made_on', '>=', now()->startOfMonth()->toDateString());

        return [
            ['Batches this month', (clone $m)->count(), 'blue', 'heroicon-o-wrench-screwdriver', 'month'],
            ['Pieces made this month', \App\Support\Qty::fmt((clone $m)->sum('qty')), 'green', 'heroicon-o-cube', 'month'],
            ['Production cost this month', Ui::money((float) (clone $m)->sum('total_cost')), 'violet', 'heroicon-o-banknotes', null],
            ['Wages this month', Ui::money((float) (clone $m)->sum('labour_cost')), 'amber', 'heroicon-o-user-group', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'month' ? $q->where('made_on', '>=', now()->startOfMonth()->toDateString()) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['no', 'worker'];
    }
}
