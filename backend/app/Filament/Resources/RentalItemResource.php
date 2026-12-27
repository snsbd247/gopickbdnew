<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RentalItemResource\Pages;
use App\Filament\Support\Ui;
use App\Models\RentalItem;
use App\Services\Rentals\Rentals;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** ভাড়া দেয়ার জিনিস আর দাম (মডিউল rentals) */
class RentalItemResource extends Resource
{
    protected static ?string $model = RentalItem::class;
    protected static ?string $navigationIcon = 'heroicon-o-cube';
    protected static ?string $modelLabel = 'item';
    protected static ?string $slug = 'rentals/items';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Rentals::on() && Permissions::canOpen(static::class);
    }

    public static function canDelete($record): bool
    {
        return Permissions::can('rental_items', 'delete') && ! $record->lines()->exists();
    }

    public static function form(Form $form): Form
    {
        $money = fn (string $k, string $l) => Forms\Components\TextInput::make($k)->label($l)->numeric()->minValue(0)->maxValue(99999999)->default(0)->required()->prefix('৳');

        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(160)->placeholder('Canon camera'),
            Forms\Components\TextInput::make('code')->maxLength(40)->unique(ignoreRecord: true)->placeholder('CAM-1'),
            Forms\Components\TextInput::make('qty')->label('How many you have')->integer()->minValue(1)->maxValue(100000)->default(1)->required(),
            $money('deposit', 'Deposit for one'),
            $money('day_price', 'Rent for a day')->helperText('0 = not given by day.'),
            $money('hour_price', 'Rent for an hour')->helperText('0 = not given by hour.'),
            Forms\Components\TextInput::make('note')->maxLength(300)->columnSpanFull(),
            Forms\Components\Toggle::make('is_active')->label('Can be rented')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        $m = fn ($state) => $state > 0 ? Ui::money($state) : '—';

        return $table->defaultSort('name')->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->wrap()->description(fn (RentalItem $r) => $r->code),
            Tables\Columns\TextColumn::make('qty')->label('Have')->alignEnd(),
            Tables\Columns\TextColumn::make('now')->label('Free now')->alignEnd()->state(fn (RentalItem $r) => app(Rentals::class)->free($r, now(), now()->addMinute())),
            Tables\Columns\TextColumn::make('day_price')->label('A day')->alignEnd()->formatStateUsing($m),
            Tables\Columns\TextColumn::make('hour_price')->label('An hour')->alignEnd()->formatStateUsing($m),
            Tables\Columns\TextColumn::make('deposit')->alignEnd()->formatStateUsing($m),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->formatStateUsing(fn ($state) => $state ? Ui::pill('Can rent', 'green') : Ui::pill('Stopped', 'gray')),
        ])->actions([Tables\Actions\EditAction::make()->iconButton(), Tables\Actions\DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRentalItems::route('/')];
    }
}
