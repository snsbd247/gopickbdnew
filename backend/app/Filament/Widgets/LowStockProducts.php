<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;

/** স্টক কম (চালু প্রোডাক্ট) — ভ্যারিয়েন্ট থাকলে যেকোনো ভ্যারিয়েন্টের স্টক কম হলেও দেখায় */
class LowStockProducts extends BaseWidget
{
    public const THRESHOLD = 5;

    protected static ?string $heading = 'Low stock';
    protected static ?int $sort = 4;

    public function table(Table $table): Table
    {
        $t = self::THRESHOLD;

        return $table
            ->query(fn () => Product::query()->where('status', Product::STATUS_ACTIVE)
                ->where(fn (Builder $query) => $query
                    ->where(fn (Builder $q) => $q->where('has_variants', false)->where('stock', '<=', $t))
                    ->orWhere(fn (Builder $q) => $q->where('has_variants', true)->whereHas('variants', fn (Builder $v) => $v->where('stock', '<=', $t))))
                ->with('variants:id,product_id,stock,options'))
            ->paginated([5, 10, 25])->defaultPaginationPageOption(5) // ড্যাশবোর্ডের ছোট কার্ড
            ->columns([
                Tables\Columns\TextColumn::make('name')->limit(40)
                    ->url(fn (Product $record) => ProductResource::getUrl('view', ['record' => $record])),
                Tables\Columns\TextColumn::make('sku')->placeholder('—'),
                Tables\Columns\TextColumn::make('stock_info')->label('Stock')->badge()->color('danger')
                    ->state(fn (Product $record) => $record->has_variants
                        ? $record->variants->where('stock', '<=', $t)
                            ->map(fn ($v) => collect($v->options)->filter()->implode('/').': '.$v->stock)->implode(', ')
                        : (string) $record->stock),
            ]);
    }
}
