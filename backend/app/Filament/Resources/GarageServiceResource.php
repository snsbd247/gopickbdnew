<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GarageServiceResource\Pages;
use App\Filament\Support\Ui;
use App\Models\GarageService;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** গ্যারেজের কাজের তালিকা: নাম আর ডিফল্ট মজুরি */
class GarageServiceResource extends Resource
{
    protected static ?string $model = GarageService::class;
    protected static ?string $navigationIcon = 'heroicon-o-queue-list';
    protected static ?string $navigationLabel = 'Work list';
    protected static ?string $modelLabel = 'work';
    protected static ?string $slug = 'garage/works';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(160)->unique(ignoreRecord: true)->placeholder('Engine oil change'),
            Forms\Components\TextInput::make('price')->label('Usual labour price')->numeric()->minValue(0)->default(0)->required()->prefix('৳'),
            Forms\Components\TextInput::make('commission_percent')->label('Mechanic commission (%)')->numeric()->minValue(0)->maxValue(100)->placeholder('Same as Garage settings'),
            Forms\Components\Toggle::make('is_active')->label('In use')->default(true)->inline(false),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->sortable(),
            Tables\Columns\TextColumn::make('price')->label('Labour')->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('commission_percent')->label('Commission')->placeholder('Usual')->formatStateUsing(fn ($state) => (float) $state.'%'),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->formatStateUsing(fn ($state) => Ui::pill($state ? 'In use' : 'Off', $state ? 'green' : 'gray')),
        ])->actions([Tables\Actions\EditAction::make()->iconButton(), Tables\Actions\DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageGarageServices::route('/')];
    }
}
