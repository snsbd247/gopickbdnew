<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\Product;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Inventory → প্রোডাক্টের স্টক (ভ্যারিয়েন্ট মিলিয়ে); ?low=1 দিলে শুধু কম স্টক */
class StockLevels extends Page implements HasTable
{
    use InteractsWithTable;

    public const LOW = 5;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';
    protected static ?string $title = 'Stock levels';
    protected static ?string $slug = 'stock';
    protected static string $view = 'filament.pages.table-page';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageCatalog();
    }

    /** স্টক (ভ্যারিয়েন্ট থাকলে যোগফল) — SQL-এ, যাতে সর্ট/ফিল্টার চলে */
    public static function stockSql(): string
    {
        return '(case when products.has_variants = 1 then (select coalesce(sum(v.stock), 0) from product_variants v where v.product_id = products.id) else products.stock end)';
    }

    public static function lowQuery(): Builder
    {
        $t = self::LOW;

        return Product::query()->where('status', Product::STATUS_ACTIVE)
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $x) => $x->where('has_variants', false)->where('stock', '<=', $t))
                ->orWhere(fn (Builder $x) => $x->where('has_variants', true)->whereHas('variants', fn (Builder $v) => $v->where('stock', '<=', $t))));
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Product::query()->with(['category:id,name', 'mainImage', 'variants:id,product_id,stock,options'])
                ->select('products.*')->selectRaw(self::stockSql().' as total_stock'))
            ->defaultSort('total_stock')
            ->columns([
                Tables\Columns\ImageColumn::make('mainImage.path')->label('')->disk('public')->square()->size(40),
                Tables\Columns\TextColumn::make('name')->searchable(query: fn (Builder $query, string $search) => $query
                    ->where(fn ($q) => $q->where('name->en', 'like', "%{$search}%")->orWhere('name->bn', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%")))
                    ->description(fn (Product $r) => $r->sku)->limit(45)
                    ->url(fn (Product $r) => ProductResource::getUrl('edit', ['record' => $r])),
                Tables\Columns\TextColumn::make('category.name')->toggleable(),
                Tables\Columns\TextColumn::make('total_stock')->label('Stock')->sortable()->badge()
                    ->color(fn ($state) => $state <= 0 ? 'danger' : ($state <= self::LOW ? 'warning' : 'success')),
                Tables\Columns\TextColumn::make('variant_stock')->label('By variant')->placeholder('—')
                    ->state(fn (Product $r) => $r->has_variants ? $r->variants->map(fn ($v) => collect($v->options)->filter()->implode('/').': '.$v->stock)->implode(', ') : null)
                    ->wrap(),
                Tables\Columns\TextColumn::make('cost_price')->label('Cost')->money('BDT')->toggleable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('low')->label('Low stock (≤ '.self::LOW.')')->default(request()->boolean('low'))
                    ->query(fn (Builder $query) => $query->whereIn('products.id', self::lowQuery()->select('id'))),
                Tables\Filters\Filter::make('out')->label('Out of stock')
                    ->query(fn (Builder $query) => $query->whereRaw(self::stockSql().' <= 0')),
                Tables\Filters\SelectFilter::make('category_id')->relationship('category', 'name')->label('Category'),
            ]);
    }
}
