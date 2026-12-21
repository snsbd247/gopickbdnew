<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerGroupResource\Pages;
use App\Filament\Support\Ui;
use App\Models\CustomerGroup;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Customers → Customer groups (v1.37.0): গ্রুপ ধরে দোকানের বিক্রির দাম (New sale + POS) */
class CustomerGroupResource extends Resource
{
    protected static ?string $model = CustomerGroup::class;
    protected static ?string $slug = 'customer-groups';
    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationLabel = 'Customer groups';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Permissions::canOpen(CustomerResource::class);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return Permissions::can('customers', 'edit');
    }

    public static function canEdit(Model $record): bool
    {
        return Permissions::can('customers', 'edit');
    }

    public static function canDelete(Model $record): bool
    {
        return Permissions::can('customers', 'delete');
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(80)->unique(ignoreRecord: true)->placeholder('Retail, Wholesale, VIP, Corporate...'),
            Forms\Components\Select::make('price_basis')->label('Price')->options(CustomerGroup::BASES)->default('retail')->required()->native(false)->live(),
            Forms\Components\TextInput::make('discount_percent')->label('% less')->numeric()->minValue(0)->maxValue(100)->suffix('%')->default(0)
                ->visible(fn (Get $get) => $get('price_basis') === 'discount')->required(fn (Get $get) => $get('price_basis') === 'discount'),
            Forms\Components\Toggle::make('is_default')->label('Default group for new customers'),
            Forms\Components\Placeholder::make('help')->hiddenLabel()->columnSpanFull()
                ->content('A price set for this group on a product (Product → Group prices) always comes first. Used in New sale and POS only — not on the online store.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['customers', 'prices']))
            ->defaultSort('name')
            ->columns([
                Tables\Columns\TextColumn::make('name')->weight('bold')->searchable(),
                Tables\Columns\TextColumn::make('price_basis')->label('Price')->state(fn (CustomerGroup $r) => $r->ruleLabel()),
                Tables\Columns\TextColumn::make('customers_count')->label('Customers')->alignCenter(),
                Tables\Columns\TextColumn::make('prices_count')->label('Product prices')->alignCenter(),
                Tables\Columns\TextColumn::make('is_default')->label('Default')->html()->formatStateUsing(fn ($state) => $state ? Ui::pill('Default', 'green') : ''),
            ])
            ->actions([
                Tables\Actions\Action::make('customers')->iconButton()->icon('heroicon-o-users')->color('gray')->tooltip('Customers')
                    ->url(fn (CustomerGroup $r) => CustomerResource::getUrl().'?tableFilters[group][value]='.$r->id),
                Tables\Actions\EditAction::make()->iconButton(),
                Tables\Actions\DeleteAction::make()->iconButton()
                    ->modalDescription('Customers in this group go back to the normal price.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageCustomerGroups::route('/')];
    }
}
