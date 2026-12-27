<?php

namespace App\Filament\Resources\StockLocationResource\Pages;

use App\Filament\Pages\FindProduct;
use App\Filament\Pages\StockLevels;
use App\Filament\Resources\StockLocationResource;
use App\Filament\Support\NrListPage;
use App\Models\Product;
use App\Models\ProductLocation;
use App\Models\StockLocation;
use App\Models\Warehouse;
use App\Services\Inventory\Locations;
use App\Support\Permissions;
use App\Support\SheetReader;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class ListStockLocations extends ListRecords
{
    use NrListPage;

    protected static string $resource = StockLocationResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Rooms, racks & shelves', 'subtitle' => 'Where each product is kept, so anyone can find it', 'icon' => 'heroicon-o-map-pin', 'unit' => 'shelves', 'search' => 'Search by code, room or rack...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            ['label' => 'Find product', 'icon' => 'heroicon-o-magnifying-glass', 'url' => FindProduct::getUrl()],
            Permissions::can('locations', 'edit') ? ['label' => 'Import', 'icon' => 'heroicon-o-arrow-up-tray', 'action' => 'importShelves'] : null,
            Permissions::can('locations', 'create') ? ['label' => 'Add shelves', 'icon' => 'heroicon-o-plus', 'action' => 'addShelves', 'solid' => true] : null,
        ]));
    }

    public function addShelvesAction(): Action
    {
        return Action::make('addShelves')->label('Add shelves')->authorize(fn () => Permissions::can('locations', 'create'))
            ->modalDescription('Several racks at once: write A-D or A, B, C. The code on the sticker is made for you, e.g. R1-A-03 = room 1, rack A, shelf 3.')
            ->form([
                StockLocationResource::warehouseField(),
                Forms\Components\TextInput::make('room')->maxLength(40)->placeholder('e.g. 1')->helperText('Leave empty if there is only one room.'),
                Forms\Components\TextInput::make('racks')->label('Rack(s)')->required()->maxLength(200)->placeholder('e.g. A or A-D'),
                Forms\Components\TextInput::make('shelves')->label('Shelves in each rack')->integer()->minValue(0)->maxValue(100)->default(5)->required()->helperText('0 = the rack itself is the place.'),
            ])
            ->action(function (array $data) {
                try {
                    $n = app(Locations::class)->generate((int) $data['warehouse_id'], $data['room'] ?? null, $data['racks'], (int) $data['shelves']);
                    Notification::make()->title($n ? $n.' shelves added' : 'These shelves already exist')->success()->send();
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function importShelvesAction(): Action
    {
        return Action::make('importShelves')->label('Import product places')->authorize(fn () => Permissions::can('locations', 'edit'))
            ->modalDescription('Excel or CSV with columns: SKU or barcode, shelf code (e.g. R1-A-03), warehouse code (only if you have more than one). Missing shelves are created.')
            ->form([
                StockLocationResource::warehouseField(),
                Forms\Components\FileUpload::make('file')->label('File')->required()->storeFiles(false)->maxSize(5120)
                    ->acceptedFileTypes(['text/csv', 'text/plain', 'application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']),
            ])
            ->action(function (array $data) {
                try {
                    $r = app(Locations::class)->import(SheetReader::rows($data['file']->getRealPath(), $data['file']->getClientOriginalExtension()), (int) $data['warehouse_id']);
                    Notification::make()->title($r['placed'].' products placed'.($r['created'] ? ', '.$r['created'].' new shelves' : ''))
                        ->body($r['errors'] ? implode("\n", array_slice($r['errors'], 0, 8)).(count($r['errors']) > 8 ? "\n+".(count($r['errors']) - 8).' more' : '') : null)
                        ->color($r['errors'] ? 'warning' : 'success')->icon($r['errors'] ? 'heroicon-o-exclamation-triangle' : 'heroicon-o-check-circle')->persistent()->send();
                } catch (RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function nrCards(): array
    {
        $placed = ProductLocation::whereIn('stock_location_id', StockLocation::select('id'))->distinct()->count('product_id');

        return [
            ['Shelves', StockLocation::count(), 'pink', 'heroicon-o-map-pin', null],
            ['Racks', StockLocation::query()->select('warehouse_id', 'room', 'rack')->distinct()->get()->count(), 'blue', 'heroicon-o-queue-list', null],
            ['Empty shelves', StockLocation::doesntHave('items')->count(), 'purple', 'heroicon-o-inbox', 'empty'],
            ['Products placed', $placed, 'green', 'heroicon-o-check-circle', null],
            ['No shelf yet', Product::where('status', Product::STATUS_ACTIVE)->whereDoesntHave('locations')->count(), 'amber', 'heroicon-o-question-mark-circle', null, StockLevels::getUrl().'?f[shelf]=none'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'empty' ? $q->doesntHave('items') : $q;
    }

    public function nrFilters(): array
    {
        return ['room' => ['All rooms', StockLocation::whereNotNull('room')->distinct()->orderBy('room')->pluck('room', 'room')->all()]]
            + (count(Warehouse::options()) > 1 ? ['warehouse' => ['All warehouses', Warehouse::options()]] : []);
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('room'), fn ($q, $v) => $q->where('room', $v))->when($this->fv('warehouse'), fn ($q, $v) => $q->where('warehouse_id', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['code', 'room', 'rack'];
    }
}
