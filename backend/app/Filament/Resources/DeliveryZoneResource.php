<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DeliveryZoneResource\Pages;
use App\Filament\Support\Bilingual;
use App\Filament\Support\CatalogAccess;
use App\Models\DeliveryZone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** মালিকের সিদ্ধান্ত: ডেলিভারি চার্জ এখান থেকে দেয়া হবে */
class DeliveryZoneResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = DeliveryZone::class;
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Delivery charges';
    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->schema([
                Bilingual::text('name', 'Area name', required: true),
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\Select::make('area_type')->required()->options([
                        DeliveryZone::INSIDE_DHAKA => 'Inside Dhaka',
                        DeliveryZone::OUTSIDE_DHAKA => 'Outside Dhaka',
                        DeliveryZone::SUB_DHAKA => 'Dhaka suburbs',
                    ]),
                    Forms\Components\TextInput::make('charge')->label('Delivery charge')->required()->numeric()->minValue(0)->prefix('৳'),
                    Forms\Components\TextInput::make('free_above')->label('Free delivery above')->numeric()->minValue(0)->prefix('৳')
                        ->helperText('খালি = কখনো ফ্রি নয়'),
                ]),
                Forms\Components\Grid::make(2)->schema([
                    Forms\Components\TextInput::make('sort')->numeric()->default(0),
                    Forms\Components\Toggle::make('is_active')->label('Active (customers can choose it)')->inline(false),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort')->defaultSort('sort')
            ->description('চার্জ বসিয়ে "Active" চালু না করা পর্যন্ত কাস্টমার এই এলাকা বাছাই করতে পারবে না।')
            ->columns([
                Tables\Columns\TextColumn::make('name'),
                Tables\Columns\TextColumn::make('area_type')->badge(),
                Tables\Columns\TextColumn::make('charge')->money('BDT'),
                Tables\Columns\TextColumn::make('free_above')->money('BDT')->placeholder('—'),
                Tables\Columns\ToggleColumn::make('is_active'),
            ])
            ->actions([Tables\Actions\EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDeliveryZones::route('/'),
            'create' => Pages\CreateDeliveryZone::route('/create'),
            'edit' => Pages\EditDeliveryZone::route('/{record}/edit'),
        ];
    }

    /** সেটিংস-ধরনের: Shareholder (শুধু দেখা) দেখবে না — plan.md §১৪.ঙ-খ */
    protected static function managersOnly(): bool
    {
        return true;
    }
}
