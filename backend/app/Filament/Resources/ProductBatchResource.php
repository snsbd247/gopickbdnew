<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductBatchResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\ProductBatch;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** ব্যাচ আর মেয়াদ (ফেজ ১১) — পারচেজে ব্যাচ/মেয়াদ দিলে তৈরি হয়; বিক্রিতে আগে-মেয়াদ-শেষ আগে কমে */
class ProductBatchResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'inventory';

    public const SOON_DAYS = 30;

    protected static ?string $model = ProductBatch::class;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $modelLabel = 'batch';
    protected static ?string $slug = 'inventory/batches';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function expiryPill(ProductBatch $b): string
    {
        if (! $b->expiry_date) {
            return Ui::pill('No expiry', 'gray')->toHtml();
        }
        $days = (int) now()->startOfDay()->diffInDays($b->expiry_date, false);

        return match (true) {
            $days < 0 => Ui::pill('Expired', 'red')->toHtml(),
            $days <= self::SOON_DAYS => Ui::pill($days.' days left', 'amber')->toHtml(),
            default => Ui::pill($b->expiry_date->format('M j, Y'), 'green')->toHtml(),
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.mainImage', 'variant', 'warehouse']))
            ->defaultSort('expiry_date')
            ->columns([
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()
                    ->formatStateUsing(fn ($state, ProductBatch $r) => Ui::thumb($r->product?->mainImage?->path, $r->product?->name ?? '—', $r->variant ? StockItemSelect::variantLabel($r->variant) : $r->product?->sku)),
                Tables\Columns\TextColumn::make('batch_no')->label('Batch')->searchable()->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse'),
                Tables\Columns\TextColumn::make('qty_left')->label('Left')->alignCenter()
                    ->formatStateUsing(fn ($state, ProductBatch $r) => $state.' / '.$r->qty_received),
                Tables\Columns\TextColumn::make('expiry_date')->label('Expiry')->sortable()->html()->alignCenter()
                    ->formatStateUsing(fn ($state, ProductBatch $r) => self::expiryPill($r))->placeholder(Ui::pill('No expiry', 'gray')),
            ])
            ->actions([
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('Stock history of this product')
                    ->url(fn (ProductBatch $r) => StockMovementResource::getUrl().'?product='.$r->product_id),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProductBatches::route('/')];
    }
}
