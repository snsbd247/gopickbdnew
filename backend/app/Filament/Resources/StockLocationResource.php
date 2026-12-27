<?php

namespace App\Filament\Resources;

use App\Filament\Pages\FindProduct;
use App\Filament\Resources\StockLocationResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\StockLocation;
use App\Models\Warehouse;
use App\Services\Inventory\Locations;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** রুম, র‍্যাক আর তাক (মডিউল locations, plan.md §১৪.ঠ-৪) */
class StockLocationResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'locations';

    protected static ?string $model = StockLocation::class;
    protected static ?string $navigationIcon = 'heroicon-o-map-pin';
    protected static ?string $modelLabel = 'shelf';
    protected static ?string $pluralModelLabel = 'shelves';
    protected static ?string $slug = 'inventory/shelves';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('room')->maxLength(40)->placeholder('e.g. 1 or Cold room'),
            Forms\Components\TextInput::make('rack')->required()->maxLength(40),
            Forms\Components\TextInput::make('shelf')->label('Shelf no.')->maxLength(40),
            Forms\Components\TextInput::make('code')->label('Code on the sticker')->required()->maxLength(60)->extraInputAttributes(['style' => 'text-transform:uppercase'])
                ->dehydrateStateUsing(fn ($state) => mb_strtoupper(trim((string) $state)))
                ->rule(fn (?StockLocation $record) => \Illuminate\Validation\Rule::unique('stock_locations', 'code')->where('warehouse_id', $record?->warehouse_id)->ignore($record)),
            Forms\Components\TextInput::make('sort')->label('Walking order')->numeric()->minValue(0)->helperText('Pick lists follow this order, small first.'),
            Forms\Components\TextInput::make('note')->maxLength(160)->placeholder('e.g. next to the door'),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('warehouse')->withCount('items'))
            ->defaultSort('sort')
            ->columns([
                Tables\Columns\TextColumn::make('code')->html()->sortable()
                    ->formatStateUsing(fn ($state, StockLocation $r) => '<b class="nr-mono">'.e($state).'</b><span class="nr-sub-line muted">'.e($r->place()).'</span>'),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse'),
                Tables\Columns\TextColumn::make('items_count')->label('Products')->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('note')->placeholder('—')->wrap(),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Products on this shelf / add products')
                    ->url(fn (StockLocation $r) => FindProduct::getUrl(['shelf' => $r->id])),
                Tables\Actions\Action::make('moveAll')->iconButton()->icon('heroicon-o-arrows-right-left')->color('gray')->tooltip('Move everything to another shelf')
                    ->visible(fn (StockLocation $r) => $r->items_count > 0 && Permissions::can('locations', 'edit'))
                    ->modalHeading(fn (StockLocation $r) => 'Move all products from '.$r->code)
                    ->form(fn (StockLocation $r) => [Forms\Components\Select::make('to')->label('To shelf')->required()->searchable()
                        ->options(fn () => collect(Locations::options($r->warehouse_id, '', 200))->except($r->id)->all())
                        ->getSearchResultsUsing(fn (string $search) => collect(Locations::options($r->warehouse_id, $search))->except($r->id)->all())
                        ->getOptionLabelUsing(fn ($value) => ($l = StockLocation::find($value)) ? Locations::label($l) : null)])
                    ->action(function (StockLocation $r, array $data) {
                        try {
                            $n = app(Locations::class)->moveAll($r, StockLocation::findOrFail((int) $data['to']));
                            Notification::make()->title($n.' product(s) moved')->success()->send();
                        } catch (\RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit'),
                Tables\Actions\DeleteAction::make()->iconButton()->tooltip('Delete')
                    ->modalDescription(fn (StockLocation $r) => $r->items_count ? $r->items_count.' product(s) will have no shelf. The stock does not change.' : null),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('labels')->label('Print stickers')->icon('heroicon-o-qr-code')
                    ->action(fn ($records, $livewire) => $livewire->js('window.open('.json_encode(route('admin.shelves.print', ['ids' => $records->pluck('id')->implode(',')])).', "_blank")')),
            ]);
    }

    /** গুদামের ঘর — একটাই গুদাম হলে লুকানো */
    public static function warehouseField(): Forms\Components\Select
    {
        return Forms\Components\Select::make('warehouse_id')->label('Warehouse / shop')->options(fn () => Warehouse::options())->required()
            ->default(fn () => app(\App\Services\Inventory\StockService::class)->branchWarehouse(\App\Support\Branches::currentId())->id)
            ->selectablePlaceholder(false);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockLocations::route('/')];
    }
}
