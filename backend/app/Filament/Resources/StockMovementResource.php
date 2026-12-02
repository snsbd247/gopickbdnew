<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockMovementResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\StockMovement;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** স্টক লেজার — প্রতিটা কমা/বাড়া (ফেজ ১১)। শুধু দেখা যায়। */
class StockMovementResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'inventory';

    protected static ?string $model = StockMovement::class;
    protected static ?string $navigationIcon = 'heroicon-o-queue-list';
    protected static ?string $modelLabel = 'stock movement';
    protected static ?string $slug = 'inventory/movements';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.mainImage', 'variant', 'warehouse', 'creator']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('When')->html()
                    ->formatStateUsing(fn ($state, StockMovement $r) => new HtmlString(e($r->created_at?->format('M j, h:i A')).'<span class="nr-sub-line muted">'.e($r->creator?->name ?? 'System').'</span>')),
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()
                    ->formatStateUsing(fn ($state, StockMovement $r) => Ui::thumb($r->product?->mainImage?->path, $r->product?->name ?? '—', $r->variant ? StockItemSelect::variantLabel($r->variant) : $r->product?->sku)),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse'),
                Tables\Columns\TextColumn::make('type')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(StockMovement::TYPES[$state] ?? $state, match ($state) {
                        'purchase', 'transfer_in', 'opening', 'sale_cancel', 'return' => 'green', 'sale' => 'blue', 'damage', 'supplier_return' => 'red',
                        'transfer_out' => 'violet', default => 'amber',
                    })),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => '<b style="color:'.($state > 0 ? '#15803d' : '#b91c1c').'">'.($state > 0 ? '+' : '').$state.'</b>'),
                Tables\Columns\TextColumn::make('stock_after')->label('After')->alignCenter(),
                Tables\Columns\TextColumn::make('note')->wrap()->placeholder('—')->visibleFrom('2xl'),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockMovements::route('/')];
    }
}
