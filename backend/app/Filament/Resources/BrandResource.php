<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BrandResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Brand;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;
use Illuminate\Support\Str;

class BrandResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Brand::class;
    protected static ?string $navigationIcon = 'heroicon-o-tag';
    protected static ?string $navigationGroup = 'Catalog';
    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(120)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (?string $state, Set $set, string $operation) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                Forms\Components\TextInput::make('slug')->required()->alphaDash()->unique(ignoreRecord: true),
                Forms\Components\FileUpload::make('logo')->image()->directory('brands')->maxSize(1024),
                Forms\Components\Toggle::make('is_active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->withCount('products'))
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Brand')->sortable()->html()
                    ->formatStateUsing(fn ($state, Brand $r) => Ui::thumb($r->logo, $r->name, $r->slug ? '/'.$r->slug : null, false)),
                Tables\Columns\TextColumn::make('products_count')->label('Products')->alignCenter()->sortable()->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('created_at')->label('Added')->date('M j, Y')->sortable(),
                Tables\Columns\ToggleColumn::make('is_active')->label('Active')->alignCenter()->onColor('primary'),
            ])
            ->actions([
                Tables\Actions\Action::make('products')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Products')
                    ->url(fn (Brand $r) => ProductResource::getUrl().'?brand='.$r->id),
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete')
                    ->disabled(fn (Brand $r) => $r->products()->withTrashed()->exists())
                    ->modalDescription('এই ব্র্যান্ডের প্রোডাক্ট থাকলে মোছা যায় না।'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBrands::route('/'),
            'create' => Pages\CreateBrand::route('/create'),
            'edit' => Pages\EditBrand::route('/{record}/edit'),
        ];
    }
}
