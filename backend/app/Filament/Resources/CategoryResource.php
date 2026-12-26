<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CategoryResource\Pages;
use App\Filament\Support\Bilingual;
use App\Filament\Support\CatalogAccess;
use App\Models\Category;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;

class CategoryResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Category::class;
    protected static ?string $navigationIcon = 'heroicon-o-squares-2x2';
    protected static ?string $navigationGroup = 'Catalog';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Category')->schema([
                Bilingual::text('name', 'Name', required: true, slugTarget: 'slug'),
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\TextInput::make('slug')->required()->maxLength(191)
                        ->unique(ignoreRecord: true)->alphaDash()
                        ->helperText('Used in the URL: /category/{slug}'),
                    Forms\Components\Select::make('parent_id')->label('Parent category')
                        ->relationship('parent', 'slug', fn ($query, ?Category $record) => $record ? $query->whereKeyNot($record->id) : $query)
                        ->getOptionLabelFromRecordUsing(fn (Category $c) => $c->name)
                        ->searchable()->preload()->nullable(),
                    Forms\Components\TextInput::make('sort')->numeric()->default(0),
                ]),
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\FileUpload::make('image')->image()->directory('categories')
                        ->imageEditor()->maxSize(2048),
                    Forms\Components\ColorPicker::make('tile_color')->label('Home tile color')
                        ->helperText('Background of the homepage tile, e.g. #FCE6EE'),
                    Forms\Components\Group::make([
                        Forms\Components\Toggle::make('is_active')->default(true),
                        Forms\Components\Toggle::make('show_on_home')->label('Show on homepage')->default(true),
                    ]),
                ]),
            ]),
            // মাল্টি-ভেন্ডর (ফেজ ১৫): এই ক্যাটাগরির ভেন্ডর-প্রোডাক্টে কমিশন
            Forms\Components\Section::make('Vendor commission')->collapsed()->columns(2)
                ->visible(fn () => \App\Support\Modules::enabled('multivendor'))
                ->description('Empty = the vendor rate or the default. Sub-categories use the parent category rate when they have none.')
                ->schema([
                    Forms\Components\Select::make('commission_type')->options(\App\Services\Marketplace\CommissionService::TYPES)->placeholder('Not set'),
                    Forms\Components\TextInput::make('commission_value')->numeric()->minValue(0)
                        ->required(fn (Forms\Get $get) => filled($get('commission_type'))),
                ]),
            Forms\Components\Section::make('Affiliate commission')->collapsed()
                ->visible(fn () => \App\Services\Affiliate\Affiliates::on())
                ->schema([
                    Forms\Components\TextInput::make('affiliate_rate')->label('Commission for products in this category (%)')->numeric()->minValue(0)->maxValue(50)
                        ->placeholder('Default')->helperText('Empty = the default % from Settings → General. An affiliate with their own % gets that instead.'),
                ]),
            Forms\Components\Section::make('SEO')->collapsed()->schema([
                Bilingual::text('seo_title', 'SEO title'),
                Bilingual::textarea('seo_description', 'SEO description', rows: 2),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->modifyQueryUsing(fn ($query) => $query->with('parent')->withCount(['products', 'children']))
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Category')->html()
                    ->formatStateUsing(fn ($state, Category $r) => Ui::thumb($r->image, $r->name, $r->getTranslation('name', 'en', false).' · /'.$r->slug)),
                Tables\Columns\TextColumn::make('parent_id')->label('Type')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, Category $r) => $r->parent ? Ui::pill('Sub · '.$r->parent->name, 'violet') : Ui::pill('Main', 'pink'))
                    ->default(0),
                Tables\Columns\TextColumn::make('products_count')->label('Products')->alignCenter()->sortable()->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('children_count')->label('Subs')->visibleFrom('2xl')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state ?: '—'),
                Tables\Columns\TextInputColumn::make('sort')->label('Order')->type('number')->rules(['integer', 'min:0'])->extraAttributes(['class' => 'nr-sort-input']),
                Tables\Columns\ToggleColumn::make('show_on_home')->label('Home')->alignCenter()->onColor('primary'),
                Tables\Columns\ToggleColumn::make('is_active')->label('Active')->alignCenter()->onColor('primary'),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View on site')
                    ->url(fn (Category $r) => url('/category/'.$r->slug))->openUrlInNewTab(),
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete')
                    ->disabled(fn (Category $r) => $r->products()->withTrashed()->exists() || $r->children()->exists())
                    ->modalDescription('The category will be deleted. A category with products or sub-categories cannot be deleted.'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('hide')->label('Hide')->icon('heroicon-o-eye-slash')
                    ->action(fn ($records) => Category::whereKey($records->modelKeys())->update(['is_active' => false]))->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('show')->label('Show')->icon('heroicon-o-eye')
                    ->action(fn ($records) => Category::whereKey($records->modelKeys())->update(['is_active' => true]))->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCategories::route('/'),
            'create' => Pages\CreateCategory::route('/create'),
            'edit' => Pages\EditCategory::route('/{record}/edit'),
        ];
    }
}
