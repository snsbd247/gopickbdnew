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
                        ->helperText('URL-এ ব্যবহার হবে: /category/{slug}'),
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
                        ->helperText('হোমপেজ টাইলের ব্যাকগ্রাউন্ড, যেমন #FCE6EE'),
                    Forms\Components\Group::make([
                        Forms\Components\Toggle::make('is_active')->default(true),
                        Forms\Components\Toggle::make('show_on_home')->label('Show on homepage')->default(true),
                    ]),
                ]),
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
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                Tables\Columns\ImageColumn::make('image')->square(),
                Tables\Columns\TextColumn::make('name')->searchable(query: fn ($query, string $search) => $query->where(fn ($w) => $w->where('name->en', 'like', "%{$search}%")->orWhere('name->bn', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('slug')->color('gray'),
                Tables\Columns\TextColumn::make('parent.name')->label('Parent'),
                Tables\Columns\TextColumn::make('products_count')->counts('products')->label('Products'),
                Tables\Columns\ToggleColumn::make('is_active'),
                Tables\Columns\ToggleColumn::make('show_on_home')->label('Home'),
            ])
            ->actions([Tables\Actions\EditAction::make()])
            ->bulkActions([Tables\Actions\DeleteBulkAction::make()]);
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
