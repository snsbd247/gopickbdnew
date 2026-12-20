<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SrRouteResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\SrRoute;
use App\Services\FieldSales\FieldSales;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** SR-এর রুট (মডিউল field_sales): নাম, কোন SR, কোন দিন, কোন দোকানগুলো */
class SrRouteResource extends Resource
{
    protected static ?string $model = SrRoute::class;
    protected static ?string $navigationIcon = 'heroicon-o-map';
    protected static ?string $navigationLabel = 'SR routes';
    protected static ?string $modelLabel = 'route';
    protected static ?string $slug = 'sr-routes';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return FieldSales::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return static::canAccess() && Permissions::can('sr_routes', 'create');
    }

    public static function canEdit($record): bool
    {
        return static::canAccess() && Permissions::can('sr_routes', 'edit');
    }

    public static function canDelete($record): bool
    {
        return static::canAccess() && Permissions::can('sr_routes', 'delete');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->label('Route name')->required()->maxLength(100)->placeholder('Mirpur 10 – Kazipara'),
                Forms\Components\Select::make('sr_id')->label('SR (sales representative)')
                    ->options(fn () => FieldSales::srs()->pluck('name', 'id'))->searchable()
                    ->helperText('Staff with the role "SR" (Settings → Staff).'),
                Forms\Components\CheckboxList::make('days')->label('Days')->options(SrRoute::DAYS)->columns(4)->columnSpanFull()
                    ->helperText('None ticked = any day.'),
                Forms\Components\Select::make('customers')->label('Shops on this route (in visiting order)')->multiple()->columnSpanFull()
                    ->relationship('customers', 'name')
                    ->getOptionLabelFromRecordUsing(fn (Customer $c) => ($c->business_name ? $c->business_name.' — ' : '').$c->name.' · '.$c->phone)
                    ->searchable(['name', 'business_name', 'phone'])->preload(false),
                Forms\Components\TextInput::make('note')->maxLength(255)->columnSpanFull(),
                Forms\Components\Toggle::make('is_active')->label('Active')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->with('sr:id,name')->withCount('customers'))
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Route')->weight('bold')->searchable()->sortable()
                    ->description(fn (SrRoute $r) => $r->note),
                Tables\Columns\TextColumn::make('sr.name')->label('SR')->placeholder('Not given'),
                Tables\Columns\TextColumn::make('days')->label('Days')
                    ->formatStateUsing(fn ($state, SrRoute $r) => empty($r->days) ? 'Any day' : collect($r->days)->map(fn ($d) => substr(SrRoute::DAYS[$d] ?? $d, 0, 3))->implode(', ')),
                Tables\Columns\TextColumn::make('customers_count')->label('Shops')->alignCenter(),
                Tables\Columns\TextColumn::make('is_active')->label('Status')->html()
                    ->formatStateUsing(fn ($state) => $state ? Ui::pill('Active', 'green') : Ui::pill('Off', 'gray')),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSrRoutes::route('/'),
            'create' => Pages\CreateSrRoute::route('/create'),
            'edit' => Pages\EditSrRoute::route('/{record}/edit'),
        ];
    }
}
