<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Support\Bilingual;
use App\Filament\Support\CatalogAccess;
use App\Models\Category;
use App\Models\Product;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProductResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Product::class;
    protected static ?string $recordTitleAttribute = 'sku';

    // টপবারের সার্চ: বড়-ছোট অক্ষর আলাদা নয় (নাম JSON কলামে binary)
    protected static ?bool $isGlobalSearchForcedCaseInsensitive = true;

    public static function getGloballySearchableAttributes(): array
    {
        return ['sku', 'name->en', 'name->bn'];
    }

    public static function getGlobalSearchResultTitle(\Illuminate\Database\Eloquent\Model $record): string
    {
        return (string) $record->name;
    }
    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';
    protected static ?string $navigationGroup = 'Catalog';
    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Group::make()->columnSpan(['lg' => 2])->schema([
                Forms\Components\Section::make('Product')->schema([
                    Bilingual::text('name', 'Name', required: true, slugTarget: 'slug'),
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\TextInput::make('slug')->required()->maxLength(191)->alphaDash()
                            ->unique(ignoreRecord: true)->helperText('/product/{slug}'),
                        Forms\Components\TextInput::make('sku')->label('SKU')->maxLength(64)->unique(ignoreRecord: true),
                        Forms\Components\TextInput::make('barcode')->label('Barcode')->maxLength(64)
                            ->rule(fn (?Product $record) => new \App\Rules\UniqueBarcode('product', $record?->id))
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? trim($state) : null)
                            ->helperText('Code printed on the pack (EAN-13/UPC). Click here and scan it. Empty = SKU is used.'),
                    ]),
                    Bilingual::textarea('short_description', 'Short description', rows: 2),
                    Bilingual::rich('description', 'Description'),
                ]),

                Forms\Components\Section::make('Images')->description('প্রথম ছবিটা মূল ছবি। টেনে ক্রম বদলানো যাবে।')->schema([
                    Forms\Components\Repeater::make('images')->relationship()->orderColumn('sort')
                        ->hiddenLabel()->grid(3)->defaultItems(0)->reorderableWithDragAndDrop()
                        ->addActionLabel('Add image')
                        ->schema([
                            Forms\Components\FileUpload::make('path')->hiddenLabel()->image()->required()
                                ->directory('products')->imageEditor()->maxSize(3072),
                            Forms\Components\TextInput::make('alt')->placeholder('Alt text')->hiddenLabel(),
                        ]),
                ]),

                Forms\Components\Section::make('Variants')
                    ->description('সাইজ/কালার অনুযায়ী আলাদা দাম ও স্টক। দাম খালি রাখলে প্রোডাক্টের দাম।')
                    ->visible(fn (Get $get) => (bool) $get('has_variants'))
                    ->schema([
                        Forms\Components\Repeater::make('variants')->relationship()->orderColumn('sort')
                            ->hiddenLabel()->defaultItems(0)->columns(7)->addActionLabel('Add variant')
                            ->schema([
                                Forms\Components\TextInput::make('options.size')->label('Size'),
                                Forms\Components\TextInput::make('options.color')->label('Color'),
                                Forms\Components\TextInput::make('sku')->label('SKU')->distinct(),
                                Forms\Components\TextInput::make('barcode')->label('Barcode')->maxLength(64)->distinct()
                                    ->rule(fn (?\App\Models\ProductVariant $record) => new \App\Rules\UniqueBarcode('variant', $record?->id))
                                    ->dehydrateStateUsing(fn ($state) => filled($state) ? trim($state) : null),
                                Forms\Components\TextInput::make('price')->numeric()->prefix('৳'),
                                Forms\Components\TextInput::make('sale_price')->numeric()->prefix('৳'),
                                Forms\Components\TextInput::make('wholesale_price')->label('Dealer price')->numeric()->minValue(0)->prefix('৳')
                                    ->visible(fn () => \App\Services\Wholesale\Wholesale::on())->placeholder('Same as product'),
                                Forms\Components\TextInput::make('stock')->numeric()->required()->default(0),
                            ]),
                    ]),

                // Production / BOM (মডিউল production): ১টা বানাতে কোন কাঁচামাল কতটুকু
                Forms\Components\Section::make('Materials (recipe)')->collapsed()
                    ->description('What it takes to make ONE of this product. Used by Inventory → Production → Make products.')
                    ->visible(fn () => \App\Services\Production\Production::on())
                    ->schema([
                        Forms\Components\Repeater::make('bomItems')->relationship()->orderColumn('sort')
                            ->hiddenLabel()->defaultItems(0)->columns(3)->addActionLabel('Add material')
                            ->schema([
                                Forms\Components\Select::make('material_id')->label('Material')->required()->searchable()->live()
                                    ->getSearchResultsUsing(fn (string $search, ?Product $record) => Product::query()
                                        ->when($record, fn ($q) => $q->whereKeyNot($record->id))
                                        ->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')->orWhere('sku', 'like', '%'.$search.'%'))
                                        ->limit(30)->get()->mapWithKeys(fn (Product $p) => [$p->id => $p->name.($p->sku ? ' · '.$p->sku : '')])->all())
                                    ->getOptionLabelUsing(fn ($value) => Product::withTrashed()->find($value)?->name)
                                    ->afterStateUpdated(fn (Forms\Set $set) => $set('material_variant_id', null)),
                                Forms\Components\Select::make('material_variant_id')->label('Size / colour')
                                    ->options(fn (Get $get) => $get('material_id') ? \App\Models\ProductVariant::where('product_id', $get('material_id'))->get()->mapWithKeys(fn ($v) => [$v->id => $v->label()])->all() : [])
                                    ->visible(fn (Get $get) => $get('material_id') && Product::whereKey($get('material_id'))->value('has_variants'))
                                    ->required(fn (Get $get) => $get('material_id') && Product::whereKey($get('material_id'))->value('has_variants')),
                                Forms\Components\TextInput::make('qty')->label('Quantity for 1')->numeric()->required()->minValue(0.001)->step(0.001)
                                    ->suffix(fn (Get $get) => $get('material_id') ? (\App\Support\Qty::UNITS[Product::whereKey($get('material_id'))->value('unit') ?? 'pcs'] ?? null) : null),
                            ]),
                    ]),

                Forms\Components\Section::make('SEO')->collapsed()->schema([
                    Bilingual::text('seo_title', 'SEO title'),
                    Bilingual::textarea('seo_description', 'SEO description', rows: 2),
                    Forms\Components\FileUpload::make('og_image')->label('Share image (Facebook)')->image()->directory('products/og')->maxSize(4096),
                ]),
            ]),

            Forms\Components\Group::make()->columnSpan(['lg' => 1])->schema([
                Forms\Components\Section::make('Status')->schema([
                    Forms\Components\Select::make('status')->options([
                        Product::STATUS_ACTIVE => 'Active',
                        Product::STATUS_DRAFT => 'Draft',
                        Product::STATUS_ARCHIVED => 'Archived',
                    ])->default(Product::STATUS_DRAFT)->required(),
                    Forms\Components\Select::make('category_id')->label('Category')->required()
                        ->relationship('category', 'slug')
                        ->getOptionLabelFromRecordUsing(fn (Category $c) => $c->name)
                        ->searchable()->preload(),
                    Forms\Components\Select::make('brand_id')->label('Brand')->relationship('brand', 'name')
                        ->searchable()->preload()->nullable(),
                    Forms\Components\Toggle::make('is_featured')->label('Popular (homepage)'),
                    Forms\Components\Toggle::make('require_advance')->label('Delivery charge advance required')
                        ->helperText('অর্ডারে ডেলিভারি চার্জ বিকাশে অগ্রিম নিতে হবে'),
                    // Pre-order (মডিউল preorder): স্টক শেষ হলেও ওয়েবসাইটে অর্ডার
                    Forms\Components\Toggle::make('preorder')->label('Pre-order when out of stock')->live()
                        ->visible(fn () => \App\Services\Order\PreOrders::on())
                        ->helperText('Customers can order even with no stock; the order is marked "Pre-order".'),
                    Forms\Components\DatePicker::make('preorder_ships_on')->label('Expected to ship on (optional)')->native(false)->displayFormat('d M Y')
                        ->visible(fn (Get $get) => \App\Services\Order\PreOrders::on() && $get('preorder')),
                ]),
                // মাল্টি-ভেন্ডর (ফেজ ১৫): কার প্রোডাক্ট, অনুমোদন, নিজস্ব কমিশন
                Forms\Components\Section::make('Vendor')->visible(fn () => \App\Support\Modules::enabled('multivendor'))->schema([
                    Forms\Components\Select::make('vendor_id')->label('Sold by')->relationship('vendor', 'shop_name')
                        ->searchable()->preload()->placeholder('Own product (not a vendor)')->live(),
                    Forms\Components\Select::make('approval_status')->label('Approval')->default('approved')
                        ->options(['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Sent back'])
                        ->visible(fn (Get $get) => filled($get('vendor_id'))),
                    Forms\Components\Grid::make(2)->visible(fn (Get $get) => filled($get('vendor_id')))->schema([
                        Forms\Components\Select::make('commission_type')->label('Commission')->options(\App\Services\Marketplace\CommissionService::TYPES)->placeholder('Category / vendor / default'),
                        Forms\Components\TextInput::make('commission_value')->label('Rate')->numeric()->minValue(0)
                            ->required(fn (Get $get) => filled($get('commission_type'))),
                    ]),
                ]),
                Forms\Components\Section::make('Pricing & stock')->schema([
                    Forms\Components\TextInput::make('price')->required()->numeric()->minValue(0)->prefix('৳'),
                    Forms\Components\TextInput::make('sale_price')->numeric()->minValue(0)->prefix('৳')
                        ->lt('price')->helperText('ছাড়ের দাম (ঐচ্ছিক)'),
                    Forms\Components\TextInput::make('cost_price')->numeric()->minValue(0)->prefix('৳')
                        ->helperText('শুধু অ্যাডমিন দেখবে (লাভ হিসাব)'),
                    // Wholesale & dealer (মডিউল wholesale): শুধু অনুমোদিত ডিলার এই দাম পান
                    Forms\Components\Grid::make(2)->visible(fn () => \App\Services\Wholesale\Wholesale::on() || \App\Models\CustomerGroup::where('price_basis', 'wholesale')->exists())->schema([
                        Forms\Components\TextInput::make('wholesale_price')->label('Dealer price')->numeric()->minValue(0)->prefix('৳')
                            ->helperText(fn () => ($pct = \App\Services\Wholesale\Wholesale::discountPercent()) > 0 ? 'Empty = '.rtrim(rtrim(number_format($pct, 2), '0'), '.').'% off for dealers (Settings).' : 'Empty = dealers pay the normal price.'),
                        Forms\Components\TextInput::make('wholesale_min_qty')->label('Dealer price from (qty)')->numeric()->minValue(0)->placeholder('1')
                            ->helperText('Fewer than this in one order = normal price.'),
                    ]),
                    // কাস্টমার গ্রুপের নির্দিষ্ট দাম (v1.37.0, New sale + POS) — গ্রুপের নিয়মের আগে খাটে
                    Forms\Components\Repeater::make('groupPrices')->relationship()->label('Group prices')
                        ->visible(fn () => \App\Models\CustomerGroup::exists())->columns(2)->defaultItems(0)->addActionLabel('Add group price')
                        ->helperText('Shop sales only (New sale, POS). Empty = the group\'s rule.')
                        ->schema([
                            Forms\Components\Select::make('customer_group_id')->label('Group')->options(fn () => \App\Models\CustomerGroup::orderBy('name')->pluck('name', 'id'))
                                ->required()->distinct()->native(false),
                            Forms\Components\TextInput::make('price')->numeric()->minValue(0)->prefix('৳')->required(),
                        ]),
                    Forms\Components\Toggle::make('has_variants')->label('Has variants (size/color)')->live(),
                    // একক আর ওজনে বিক্রি (plan.md §১৪.ঙ-ক)
                    Forms\Components\Select::make('unit')->label('Unit')->options(\App\Support\Qty::UNITS)->default('pcs')->required()->selectablePlaceholder(false)
                        ->helperText('Price is per this unit (e.g. ৳75 per kg).'),
                    Forms\Components\Toggle::make('sold_by_weight')->label('Sold by weight (loose, on a scale)')->live()
                        ->visible(fn () => \App\Support\Qty::looseOn())
                        ->helperText('Quantity can have decimals, e.g. 1.250 kg. POS asks for the weight.'),
                    Forms\Components\Grid::make(3)->visible(fn (Get $get) => \App\Support\Qty::looseOn() && $get('sold_by_weight'))->schema([
                        Forms\Components\TextInput::make('qty_min')->label('Website minimum')->numeric()->minValue(0)->step(0.001)->placeholder('0.250'),
                        Forms\Components\TextInput::make('qty_step')->label('Website step')->numeric()->minValue(0)->step(0.001)->placeholder('0.250'),
                        Forms\Components\TextInput::make('scale_code')->label('Scale code (PLU)')->maxLength(6)->regex('/^\d{1,6}$/')
                            ->unique(ignoreRecord: true)->helperText('For weight-label barcodes.'),
                    ]),
                    Forms\Components\TextInput::make('stock')->numeric()->default(0)->required()
                        ->step(fn (Get $get) => $get('sold_by_weight') && \App\Support\Qty::looseOn() ? 0.001 : 1)
                        ->rule(fn (Get $get) => $get('sold_by_weight') && \App\Support\Qty::looseOn() ? 'numeric' : 'integer')
                        ->hidden(fn (Get $get) => (bool) $get('has_variants')),
                    Forms\Components\TextInput::make('weight_grams')->label('Weight (g)')->numeric(),
                    Forms\Components\TextInput::make('reorder_level')->label('Reorder at (units)')->numeric()->minValue(0)
                        ->placeholder((string) \App\Filament\Pages\StockLevels::LOW)->helperText('Shows as "Low stock" at or below this. Empty = '.\App\Filament\Pages\StockLevels::LOW.'.'),
                    Forms\Components\Toggle::make('track_batches')->label('Track batches & expiry')
                        ->helperText('For cosmetics/food: enter batch no. and expiry when receiving a purchase.'),
                    // সিরিয়াল নম্বর আর ওয়ারেন্টি (মডিউল serials)
                    Forms\Components\Toggle::make('track_serial')->label('Track serial numbers')->visible(fn () => \App\Services\Serial\Serials::on())
                        ->helperText('Each piece has its own number (camera, phone, laptop): scan it when buying and selling. Stock you already have: Inventory → Serial numbers → Add serials.'),
                    Forms\Components\Grid::make(3)->visible(fn () => \App\Services\Serial\Serials::on())->schema([
                        Forms\Components\TextInput::make('warranty_months')->label('Warranty (months)')->numeric()->minValue(0)->maxValue(120)->placeholder('No warranty')
                            ->helperText('Starts on the delivery day (POS: the sale day).'),
                        Forms\Components\Select::make('warranty_type')->label('Warranty by')->options(['shop' => 'Our shop', 'brand' => 'Brand service centre'])->placeholder('—'),
                        Forms\Components\TextInput::make('supplier_warranty_months')->label('Supplier warranty to us (months)')->numeric()->minValue(0)->maxValue(120)
                            ->helperText('To know until when a faulty piece can go back to the supplier.'),
                    ]),
                ]),
            ]),
        ])->columns(3);
    }

    public const LOW_STOCK = 5;

    /** স্টক (ভ্যারিয়েন্ট থাকলে যোগফল) — SQL-এ, যাতে সর্ট/ফিল্টার চলে */
    public static function stockSql(): string
    {
        return '(case when products.has_variants = 1 then (select coalesce(sum(v.stock), 0) from product_variants v where v.product_id = products.id) else products.stock end)';
    }

    public static function baseQuery(Builder $query): Builder
    {
        return $query->with(['mainImage', 'category.parent', 'variants'])
            ->select('products.*')->selectRaw(static::stockSql().' as total_stock');
    }

    public static function bnDigits(int|string $n): string
    {
        return strtr((string) $n, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
    }

    /** "Variants: ৩ সাইজ, ২ কালার" */
    public static function variantSummary(Product $p): string
    {
        if (! $p->has_variants || $p->variants->isEmpty()) {
            return 'Variants: নেই';
        }
        $names = ['size' => 'সাইজ', 'color' => 'কালার', 'colour' => 'কালার', 'design' => 'ডিজাইন', 'pack' => 'প্যাকেজ', 'weight' => 'ওজন'];
        $parts = collect($p->variants->pluck('options')->all())
            ->flatMap(fn ($o) => collect((array) $o)->filter()->map(fn ($v, $k) => [$k, $v])->values())
            ->groupBy(0)->map(fn ($rows, $k) => static::bnDigits($rows->pluck(1)->unique()->count()).' '.($names[strtolower($k)] ?? $k));

        return 'Variants: '.($parts->isEmpty() ? static::bnDigits($p->variants->count()).'টি' : $parts->implode(', '));
    }

    /** ক্যাটাগরির পিল — মূল ক্যাটাগরির টাইল রঙে, লেখা গাঢ় করে */
    public static function categoryPill(Product $p): HtmlString
    {
        $cat = $p->category;
        if (! $cat) {
            return new HtmlString('<span class="nr-dash-empty">—</span>');
        }
        $bg = $cat->tile_color ?: $cat->parent?->tile_color ?: '#F1ECEF';
        $bg = preg_match('/^#[0-9A-Fa-f]{6}$/', $bg) ? $bg : '#F1ECEF';
        [$r, $g, $b] = sscanf($bg, '#%02x%02x%02x');
        $fg = sprintf('#%02X%02X%02X', (int) ($r * .33), (int) ($g * .33), (int) ($b * .33));
        $name = $cat->getTranslation('name', 'bn', false) ?: $cat->name;

        return new HtmlString('<span class="nr-pill nr-bn" style="background:'.$bg.';color:'.$fg.'">'.e($name).'</span>');
    }

    public static function priceHtml(Product $p): HtmlString
    {
        $money = fn ($v) => '৳ '.\App\Services\Report\DashboardData::bdt((float) $v);
        $sale = $p->isOnSale();

        return new HtmlString(($sale ? '<span class="nr-old-price">'.e($money($p->price)).'</span>' : '')
            .'<span class="nr-price">'.e($money($p->effectivePrice())).'</span>');
    }

    public static function stockPill(float $stock, ?string $unit = null): HtmlString
    {
        $tone = $stock <= static::LOW_STOCK ? 'red' : ($stock < 20 ? 'amber' : 'green');

        return new HtmlString('<span class="nr-stock nr-stock-'.$tone.'">'.e(\App\Support\Qty::label($stock, $unit)).'</span>');
    }

    public static function statusPill(Product $p, float $stock): HtmlString
    {
        [$label, $class] = match (true) {
            $p->trashed() => ['Deleted', 'st-cancelled'],
            $p->status === Product::STATUS_DRAFT => ['Draft', 'st-on_hold'],
            $p->status === Product::STATUS_ARCHIVED => ['Archived', 'st-on_hold'],
            $stock <= 0 => ['Out of Stock', 'st-cancelled'],
            $stock <= static::LOW_STOCK => ['Low Stock', 'st-pending'],
            default => ['Active', 'st-delivered'],
        };

        return new HtmlString('<span class="nr-pill '.$class.'">'.$label.'</span>');
    }

    /** ডুপ্লিকেট: ড্রাফট কপি (ছবি আর ভ্যারিয়েন্টসহ, স্টক ০) */
    public static function duplicate(Product $p): Product
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($p) {
            $copy = $p->replicate(['total_stock']);
            $copy->slug = \Illuminate\Support\Str::limit($p->slug, 170, '').'-copy-'.\Illuminate\Support\Str::lower(\Illuminate\Support\Str::random(4));
            $copy->sku = $p->sku ? \Illuminate\Support\Str::limit($p->sku, 50, '').'-COPY' : null;
            $copy->status = Product::STATUS_DRAFT;
            $copy->is_featured = false;
            $copy->stock = 0;
            $copy->setTranslations('name', collect($p->getTranslations('name'))->map(fn ($n) => $n.' (copy)')->all());
            $copy->save();
            foreach ($p->images as $img) {
                $copy->images()->create(['path' => $img->path, 'alt' => $img->alt, 'sort' => $img->sort]);
            }
            foreach ($p->variants as $v) {
                $copy->variants()->create(['sku' => $v->sku ? $v->sku.'-COPY' : null, 'options' => $v->options, 'price' => $v->price, 'sale_price' => $v->sale_price, 'stock' => 0, 'sort' => $v->sort]);
            }

            return $copy;
        });
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => static::baseQuery($query))
            ->paginated([10, 25, 50, 100])->defaultPaginationPageOption(10)
            ->columns(static::listColumns())
            ->actions(static::rowActions(), position: Tables\Enums\ActionsPosition::AfterColumns)
            // সারিতে ক্লিক = প্রোডাক্টের ডিটেইলস (বিক্রি/কেনা/স্টকের ইতিহাস), এডিট = পেন্সিল (মালিক 2026-12-21)
            ->recordUrl(fn (Product $record) => static::getUrl('view', ['record' => $record]))
            ->bulkActions([
                Tables\Actions\BulkAction::make('activate')->label('Mark active')->icon('heroicon-o-check-circle')
                    ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => Product::whereKey($records->modelKeys())->update(['status' => Product::STATUS_ACTIVE]))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('draft')->label('Mark draft')->icon('heroicon-o-eye-slash')
                    ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => Product::whereKey($records->modelKeys())->update(['status' => Product::STATUS_DRAFT]))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
                Tables\Actions\RestoreBulkAction::make(),
            ]);
    }

    /** তালিকা ভিউর কলাম (স্যাম্পল) */
    public static function listColumns(): array
    {
        return [
            Tables\Columns\TextColumn::make('name')->label('Product')->html()
                ->formatStateUsing(fn ($state, Product $r) => new HtmlString(
                    '<span class="nr-prod-cell"><img src="'.e($r->mainImage ? \Illuminate\Support\Facades\Storage::disk('public')->url($r->mainImage->path) : asset('images/logo-round.png')).'" alt="" loading="lazy">'
                    .'<span><b class="nr-bn">'.e($r->getTranslation('name', 'bn', false) ?: $r->name).'</b><small class="nr-bn">'.e(static::variantSummary($r)).'</small></span></span>'))
                ->searchable(query: fn (Builder $query, string $search) => \App\Support\ProductSearch::apply($query, $search)),
            Tables\Columns\TextColumn::make('sku')->label('SKU')->placeholder('—')->sortable(),
            Tables\Columns\TextColumn::make('category_id')->label('Category')->html()->alignCenter()
                ->formatStateUsing(fn ($state, Product $r) => static::categoryPill($r)),
            Tables\Columns\TextColumn::make('price')->label('Price')->html()->sortable()
                ->formatStateUsing(fn ($state, Product $r) => static::priceHtml($r)),
            Tables\Columns\TextColumn::make('total_stock')->label('Stock')->html()->alignCenter()->sortable()
                ->formatStateUsing(fn ($state, Product $r) => static::stockPill((float) $state, $r->unitLabel())),
            Tables\Columns\TextColumn::make('status')->label('Status')->html()->alignCenter()
                ->formatStateUsing(fn ($state, Product $r) => static::statusPill($r, (float) $r->total_stock)),
            Tables\Columns\ToggleColumn::make('is_featured')->label('Featured')->alignCenter()
                ->onColor('primary')->offColor('gray'),
        ];
    }

    public static function rowActions(): array
    {
        return [
            Tables\Actions\Action::make('details')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Details & history')
                ->url(fn (Product $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\Action::make('site')->iconButton()->icon('heroicon-o-arrow-top-right-on-square')->color('gray')->tooltip('View on site')
                ->url(fn (Product $r) => url('/product/'.$r->slug))->openUrlInNewTab(),
            Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
            Tables\Actions\Action::make('duplicate')->iconButton()->icon('heroicon-o-document-duplicate')->color('gray')->tooltip('Duplicate')
                ->requiresConfirmation()->modalHeading('Duplicate this product?')->modalDescription('একটা ড্রাফট কপি তৈরি হবে (স্টক ০)। পরে এডিট করে চালু করুন।')
                ->action(function (Product $record) {
                    $copy = static::duplicate($record);
                    \Filament\Notifications\Notification::make()->title('Draft copy created')->success()
                        ->actions([\Filament\Notifications\Actions\Action::make('edit')->url(static::getUrl('edit', ['record' => $copy]))])->send();
                }),
            Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete'),
            Tables\Actions\RestoreAction::make()->iconButton(),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'view' => Pages\ViewProduct::route('/{record}'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
