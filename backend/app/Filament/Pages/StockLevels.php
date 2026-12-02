<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ProductResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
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
        return (bool) auth()->user()?->canManageCatalog();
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
                ->where(fn (Builder $x) => $x->where('has_variants', false)->where('stock', '<=', $t))
                ->orWhere(fn (Builder $x) => $x->where('has_variants', true)->whereHas('variants', fn (Builder $v) => $v->where('stock', '<=', $t))));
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
            ['In Stock', $active()->whereRaw("{$s} > ?", [self::LOW])->count(), 'green', 'heroicon-o-check-circle', 'in'],
            ['Low Stock', $active()->whereRaw("{$s} between 1 and ?", [self::LOW])->count(), 'amber', 'heroicon-o-exclamation-triangle', 'low'],
            ['Out of Stock', $active()->whereRaw("{$s} <= 0")->count(), 'red', 'heroicon-o-x-circle', 'out'],
            ['Units in Stock', (int) $active()->selectRaw("coalesce(sum({$s}), 0) as u")->value('u'), 'blue', 'heroicon-o-archive-box', null],
            ['Stock Value (cost)', Ui::money($value), 'purple', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $s = static::stockSql();

        return match ($card) {
            'in' => $q->whereRaw("{$s} > ?", [self::LOW]),
            'low' => $q->whereRaw("{$s} between 1 and ?", [self::LOW]),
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
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        if (($c = $this->fv('category')) && ($cat = Category::find($c))) {
            $q->whereIn('products.category_id', $cat->selfAndChildIds());
        }
        if ($s = $this->fv('stock')) {
            $this->nrScope($q, $s);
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
                ->with(['category:id,name', 'mainImage', 'variants:id,product_id,stock,options,sku'])
                ->select('products.*')->selectRaw(self::stockSql().' as total_stock'))
            ->defaultSort('total_stock')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Product')->html()
                    ->formatStateUsing(fn ($state, Product $r) => Ui::thumb($r->mainImage?->path, $r->getTranslation('name', 'bn', false) ?: $r->name, $r->sku)),
                Tables\Columns\TextColumn::make('category.name')->label('Category')->placeholder('—'),
                Tables\Columns\TextColumn::make('total_stock')->label('Stock')->sortable()->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => ProductResource::stockPill((int) $state)),
                Tables\Columns\TextColumn::make('variant_stock')->label('By variant')->placeholder('—')->wrap()
                    ->state(fn (Product $r) => $r->has_variants ? $r->variants->map(fn ($v) => collect($v->options)->filter()->implode('/').': '.$v->stock)->implode(', ') : null),
                Tables\Columns\TextColumn::make('cost_price')->label('Cost')->formatStateUsing(fn ($state) => Ui::money($state))->placeholder('—'),
                Tables\Columns\TextColumn::make('stock_value')->label('Value')
                    ->state(fn (Product $r) => Ui::money((float) $r->cost_price * max(0, (int) $r->total_stock))),
            ])
            ->actions([
                Tables\Actions\Action::make('edit')->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit product')
                    ->url(fn (Product $r) => ProductResource::getUrl('edit', ['record' => $r])),
                Tables\Actions\Action::make('adjust')->iconButton()->icon('heroicon-o-plus-circle')->color('primary')->tooltip('Add / correct stock')
                    ->modalHeading(fn (Product $r) => 'Stock · '.$r->name)
                    ->form(fn (Product $r) => [
                        Forms\Components\Select::make('variant_id')->label('Variant')->required()
                            ->options($r->variants->mapWithKeys(fn ($v) => [$v->id => collect($v->options)->filter()->implode(' / ').' (now '.$v->stock.')']))
                            ->visible($r->has_variants),
                        Forms\Components\TextInput::make('change')->label('Add (+) or remove (−) units')->integer()->required()
                            ->helperText('যেমন 10 = ১০টা যোগ, -3 = ৩টা বাদ (ভাঙা/হারানো)। নতুন মাল কিনলে Purchase থেকে Receive করা ভালো — কেনা দামও আপডেট হয়।')
                            ->rule('not_in:0'),
                    ])
                    ->action(function (Product $r, array $data) {
                        $change = (int) $data['change'];
                        DB::transaction(function () use ($r, $data, $change) {
                            $row = $r->has_variants ? ProductVariant::where('product_id', $r->id)->lockForUpdate()->findOrFail($data['variant_id']) : Product::lockForUpdate()->findOrFail($r->id);
                            $row->update(['stock' => max(0, (int) $row->stock + $change)]);
                        });
                        Notification::make()->title(($change > 0 ? '+' : '').$change.' units saved')->success()->send();
                    }),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
