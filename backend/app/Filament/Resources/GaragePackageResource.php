<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GaragePackageResource\Pages;
use App\Filament\Support\ProductPicker;
use App\Filament\Support\Ui;
use App\Models\GaragePackage;
use App\Models\GarageService;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** সার্ভিস প্যাকেজ: এক চাপে কয়েকটা কাজ আর পার্টস (যেমন "5,000 km service") */
class GaragePackageResource extends Resource
{
    protected static ?string $model = GaragePackage::class;
    protected static ?string $navigationIcon = 'heroicon-o-gift';
    protected static ?string $navigationLabel = 'Packages';
    protected static ?string $modelLabel = 'package';
    protected static ?string $slug = 'garage/packages';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\Grid::make(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(160)->placeholder('5,000 km service'),
                Forms\Components\Toggle::make('is_active')->label('In use')->default(true)->inline(false),
            ]),
            Forms\Components\Repeater::make('works')->label('Work')->columns(3)->defaultItems(1)->addActionLabel('Add work')->schema([
                Forms\Components\Select::make('garage_service_id')->label('From the list')->searchable()->live()->options(fn () => GarageService::where('is_active', true)->orderBy('name')->pluck('name', 'id'))
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($s = GarageService::find($state)) {
                            $set('name', $s->name);
                            $set('price', $s->price);
                        }
                    }),
                Forms\Components\TextInput::make('name')->required()->maxLength(160),
                Forms\Components\TextInput::make('price')->numeric()->minValue(0)->required()->prefix('৳'),
            ]),
            Forms\Components\Repeater::make('parts')->columns(3)->defaultItems(0)->addActionLabel('Add part')->schema([
                Forms\Components\Select::make('item')->label('Part')->searchable()->required()->getSearchResultsUsing(fn (string $search) => ProductPicker::search($search))->getOptionLabelUsing(fn (?string $value) => ProductPicker::label($value)),
                Forms\Components\TextInput::make('qty')->label('Quantity')->numeric()->minValue(0.001)->default(1)->required(),
                Forms\Components\TextInput::make('unit_price')->label('Price for one')->numeric()->minValue(0)->prefix('৳')->placeholder('Normal price'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->sortable(),
            Tables\Columns\TextColumn::make('w')->label('Work')->wrap()->state(fn (GaragePackage $p) => collect($p->works)->pluck('name')->implode(', ') ?: '—'),
            Tables\Columns\TextColumn::make('p')->label('Parts')->alignCenter()->state(fn (GaragePackage $p) => count($p->parts ?? [])),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->formatStateUsing(fn ($state) => Ui::pill($state ? 'In use' : 'Off', $state ? 'green' : 'gray')),
        ])->actions([Tables\Actions\EditAction::make()->iconButton()->modalWidth('4xl'), Tables\Actions\DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageGaragePackages::route('/')];
    }
}
