<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Supplier;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** সাপ্লায়ার (Purchase & Suppliers মেনুর ভেতরে) */
class SupplierResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Supplier::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(150),
            Forms\Components\TextInput::make('contact_person')->maxLength(120),
            Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
            Forms\Components\TextInput::make('email')->email()->maxLength(191),
            Forms\Components\Textarea::make('address')->rows(2)->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            Forms\Components\Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('purchases'))
            ->columns([
                Tables\Columns\TextColumn::make('name')->weight('bold')->searchable(),
                Tables\Columns\TextColumn::make('contact_person')->placeholder('—'),
                Tables\Columns\TextColumn::make('phone')->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('purchases_count')->label('Purchases')->alignCenter(),
                Tables\Columns\TextColumn::make('due')->label('Due')->state(fn (Supplier $record) => $record->due())->money('BDT')
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                Tables\Columns\IconColumn::make('is_active')->boolean(),
            ])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSuppliers::route('/')];
    }
}
