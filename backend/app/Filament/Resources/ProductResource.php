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
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProductResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Product::class;
    protected static ?string $recordTitleAttribute = 'sku';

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
                            ->hiddenLabel()->defaultItems(0)->columns(6)->addActionLabel('Add variant')
                            ->schema([
                                Forms\Components\TextInput::make('options.size')->label('Size'),
                                Forms\Components\TextInput::make('options.color')->label('Color'),
                                Forms\Components\TextInput::make('sku')->label('SKU')->distinct(),
                                Forms\Components\TextInput::make('price')->numeric()->prefix('৳'),
                                Forms\Components\TextInput::make('sale_price')->numeric()->prefix('৳'),
                                Forms\Components\TextInput::make('stock')->numeric()->required()->default(0),
                            ]),
                    ]),

                Forms\Components\Section::make('SEO')->collapsed()->schema([
                    Bilingual::text('seo_title', 'SEO title'),
                    Bilingual::textarea('seo_description', 'SEO description', rows: 2),
                    Forms\Components\FileUpload::make('og_image')->label('Share image (Facebook)')->image()->directory('products/og'),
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
                ]),
                Forms\Components\Section::make('Pricing & stock')->schema([
                    Forms\Components\TextInput::make('price')->required()->numeric()->minValue(0)->prefix('৳'),
                    Forms\Components\TextInput::make('sale_price')->numeric()->minValue(0)->prefix('৳')
                        ->lt('price')->helperText('ছাড়ের দাম (ঐচ্ছিক)'),
                    Forms\Components\TextInput::make('cost_price')->numeric()->minValue(0)->prefix('৳')
                        ->helperText('শুধু অ্যাডমিন দেখবে (লাভ হিসাব)'),
                    Forms\Components\Toggle::make('has_variants')->label('Has variants (size/color)')->live(),
                    Forms\Components\TextInput::make('stock')->numeric()->default(0)->required()
                        ->hidden(fn (Get $get) => (bool) $get('has_variants')),
                    Forms\Components\TextInput::make('weight_grams')->label('Weight (g)')->numeric(),
                ]),
            ]),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['mainImage', 'category', 'variants']))
            ->columns([
                Tables\Columns\ImageColumn::make('mainImage.path')->label('')->square(),
                Tables\Columns\TextColumn::make('name')->wrap()->limit(50)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn (Builder $w) => $w
                        ->where('name->en', 'like', "%{$search}%")
                        ->orWhere('name->bn', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('category.name')->label('Category'),
                Tables\Columns\TextColumn::make('price')->money('BDT')->sortable(),
                Tables\Columns\TextColumn::make('sale_price')->money('BDT')->placeholder('—'),
                Tables\Columns\TextColumn::make('stock_total')->label('Stock')
                    ->state(fn (Product $r) => $r->totalStock())
                    ->badge()->color(fn ($state) => $state <= 0 ? 'danger' : ($state < 5 ? 'warning' : 'success')),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state) => match ($state) {
                    'active' => 'success', 'draft' => 'gray', default => 'warning',
                }),
                Tables\Columns\ToggleColumn::make('is_featured')->label('Popular'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('category_id')->label('Category')
                    ->options(fn () => Category::orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name])),
                Tables\Filters\SelectFilter::make('status')->options(['active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived']),
                Tables\Filters\TernaryFilter::make('is_featured')->label('Popular'),
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->icon('heroicon-o-arrow-top-right-on-square')
                    ->url(fn (Product $r) => url('/product/'.$r->slug))->openUrlInNewTab(),
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ]);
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
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
