<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BannerResource\Pages;
use App\Filament\Support\Bilingual;
use App\Filament\Support\CatalogAccess;
use App\Models\Banner;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class BannerResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Banner::class;
    protected static ?string $navigationIcon = 'heroicon-o-photo';
    protected static ?string $navigationGroup = 'Content';
    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\Select::make('position')->required()->live()->options([
                        Banner::POSITION_HERO => 'Hero slider (homepage top)',
                        Banner::POSITION_PROMO => 'Promo banner (two side-by-side)',
                    ])->default(Banner::POSITION_HERO),
                    Forms\Components\TextInput::make('link')->placeholder('/category/bed-sheets'),
                    Forms\Components\TextInput::make('sort')->numeric()->default(0),
                ]),
                Bilingual::text('kicker', 'Small top line'),
                Bilingual::textarea('title', 'Headline (new line = line break; empty = image-only banner, for pictures that already have text)', rows: 2),
                Bilingual::textarea('subtitle', 'Sub text', rows: 2),
                Bilingual::text('button_text', 'Button text'),
                Forms\Components\Group::make([Bilingual::textarea('badge_text', 'Round badge (e.g. Special 30% OFF)', rows: 2)])
                    ->visible(fn (Get $get) => $get('position') === Banner::POSITION_PROMO),
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\FileUpload::make('image')->required()->image()->directory('banners')
                        ->imageEditor()->maxSize(4096)->columnSpan(2)
                        ->helperText('Hero: চওড়া ছবি (প্রায় 1600×700)। Promo: প্রায় 600×400।'),
                    Forms\Components\Group::make([
                        Forms\Components\ColorPicker::make('bg_color')->label('Background color'),
                        Forms\Components\Toggle::make('is_active')->default(true),
                    ]),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                Tables\Columns\ImageColumn::make('image')->width(120)->height(56),
                Tables\Columns\TextColumn::make('position')->badge(),
                Tables\Columns\TextColumn::make('title')->limit(40),
                Tables\Columns\TextColumn::make('link')->color('gray'),
                Tables\Columns\ToggleColumn::make('is_active'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('position')->options(['hero' => 'Hero', 'promo' => 'Promo']),
            ])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBanners::route('/'),
            'create' => Pages\CreateBanner::route('/create'),
            'edit' => Pages\EditBanner::route('/{record}/edit'),
        ];
    }

    /** সেটিংস-ধরনের: Shareholder (শুধু দেখা) দেখবে না — plan.md §১৪.ঙ-খ */
    protected static function managersOnly(): bool
    {
        return true;
    }
}
