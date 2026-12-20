<?php

namespace App\Filament\Resources\ProductSerialResource\Pages;

use App\Filament\Resources\ProductSerialResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\StockItemSelect;
use App\Models\ProductSerial;
use App\Models\Warehouse;
use App\Services\Serial\Serials;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListProductSerials extends ListRecords
{
    use NrListPage;

    protected static string $resource = ProductSerialResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Serial numbers', 'subtitle' => 'Every piece with its own number — where it is, who bought it, warranty and full history', 'icon' => 'heroicon-o-qr-code', 'unit' => 'serial numbers', 'search' => 'Scan or type a serial number, product, order no...'];
    }

    public function nrButtons(): array
    {
        $b = [['label' => 'Warranty check', 'icon' => 'heroicon-o-shield-check', 'url' => \App\Filament\Pages\WarrantyCheck::getUrl()]];
        if (Permissions::can('serials', 'edit')) {
            $b[] = ['label' => 'Add serials (stock you have)', 'icon' => 'heroicon-o-plus', 'action' => 'addExisting', 'solid' => true];
        }

        return $b;
    }

    public function addExistingAction(): Action
    {
        return Action::make('addExisting')->modalHeading('Add serial numbers of stock you already have')
            ->modalDescription('For pieces bought before serial numbers were turned on. The stock count does not change — only numbers are added.')
            ->form([
                StockItemSelect::make('item')->getSearchResultsUsing(fn (string $search) => collect(StockItemSelect::search($search))
                    ->filter(fn ($l, $k) => Serials::tracked(StockItemSelect::parse((string) $k)[0]))->all())
                    ->helperText('Only products with "Track serial numbers" on.'),
                Forms\Components\Select::make('warehouse_id')->label('Warehouse')->options(fn () => Warehouse::options())->required()
                    ->default(fn () => app(\App\Services\Inventory\StockService::class)->defaultWarehouse()->id),
                Forms\Components\Textarea::make('serials')->label('Serial numbers (one per line)')->rows(6)->required(fn (Forms\Get $get) => ! $get('make'))->hidden(fn (Forms\Get $get) => (bool) $get('make'))
                    ->placeholder('Scan each box, or paste from Excel'),
                Forms\Components\Toggle::make('make')->label('No serial on the box — make numbers for me')->live(),
                Forms\Components\TextInput::make('count')->label('How many numbers')->numeric()->minValue(1)->maxValue(500)->visible(fn (Forms\Get $get) => $get('make')),
            ])
            ->action(function (array $data) {
                [$pid, $vid] = StockItemSelect::parse($data['item']);
                $svc = app(Serials::class);
                try {
                    $codes = ! empty($data['make']) ? $svc->generate((int) ($data['count'] ?: 1)) : Serials::parse($data['serials']);
                    $n = $svc->addExisting($pid, $vid, (int) $data['warehouse_id'], $codes, auth()->user());
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                $ids = ProductSerial::where('product_id', $pid)->whereIn('serial', $codes)->pluck('id')->implode(',');
                Notification::make()->title($n.' serial numbers added')->success()
                    ->actions([\Filament\Notifications\Actions\Action::make('print')->label('Print stickers')->url(route('admin.serials.print', ['ids' => $ids]), shouldOpenInNewTab: true)])->send();
            });
    }

    public function nrCards(): array
    {
        $q = fn () => ProductSerial::query();
        $soon = now()->addDays(30)->toDateString();

        return [
            ['In stock', $q()->where('status', ProductSerial::IN_STOCK)->count(), 'green', 'heroicon-o-archive-box', 'stock'],
            ['Sold', $q()->where('status', ProductSerial::SOLD)->count(), 'purple', 'heroicon-o-shopping-bag', 'sold'],
            ['Warranty ends in 30 days', $q()->where('status', ProductSerial::SOLD)->whereBetween('warranty_until', [now()->toDateString(), $soon])->count(), 'amber', 'heroicon-o-clock', 'ending'],
            ['Claim / supplier / damaged', $q()->whereIn('status', [ProductSerial::CLAIM, ProductSerial::AT_SUPPLIER, ProductSerial::DAMAGED, ProductSerial::LOST, ProductSerial::REPLACED])->count(), 'red', 'heroicon-o-wrench-screwdriver', 'problem'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'stock' => $q->where('status', ProductSerial::IN_STOCK),
            'sold' => $q->where('status', ProductSerial::SOLD),
            'ending' => $q->where('status', ProductSerial::SOLD)->whereBetween('warranty_until', [now()->toDateString(), now()->addDays(30)->toDateString()]),
            'problem' => $q->whereIn('status', [ProductSerial::CLAIM, ProductSerial::AT_SUPPLIER, ProductSerial::DAMAGED, ProductSerial::LOST, ProductSerial::REPLACED]),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All statuses', ProductSerial::STATUSES],
            'warehouse' => ['All warehouses', Warehouse::options()],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('warehouse'), fn ($q, $v) => $q->where('warehouse_id', $v));
        if ($p = (int) request()->query('product')) {
            $q->where('product_id', $p);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['serial'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $term = stripslashes(trim($like, '%'));
        $q->where(fn ($w) => $w->where('serial', 'like', $like)
            ->orWhereHas('order', fn ($o) => $o->where('order_no', $term)->orWhere('phone', \App\Support\Phone::normalize($term) ?: $term))
            ->orWhereHas('product', fn ($p) => \App\Support\ProductSearch::apply($p, $term)));
    }
}
