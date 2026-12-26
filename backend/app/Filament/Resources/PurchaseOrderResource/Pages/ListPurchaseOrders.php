<?php

namespace App\Filament\Resources\PurchaseOrderResource\Pages;

use App\Filament\Pages\ReorderSuggestions;
use App\Filament\Resources\PurchaseOrderResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\PurchaseOrder;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListPurchaseOrders extends ListRecords
{
    use NrListPage;

    protected static string $resource = PurchaseOrderResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Purchase orders', 'subtitle' => 'Order goods from suppliers, then receive what comes — stock and dues update by themselves', 'icon' => 'heroicon-o-clipboard-document-list',
            'unit' => 'orders', 'search' => 'Search number or supplier...'];
    }

    public function nrButtons(): array
    {
        return PurchaseOrderResource::canCreate() ? [
            ['label' => 'Reorder suggestions', 'icon' => 'heroicon-o-light-bulb', 'url' => ReorderSuggestions::getUrl()],
            ['label' => 'New order', 'icon' => 'heroicon-o-plus', 'url' => PurchaseOrderResource::getUrl('create'), 'solid' => true],
        ] : [];
    }

    public function nrCards(): array
    {
        $in = PurchaseOrder::whereIn('status', PurchaseOrder::INCOMING);
        $value = (float) (clone $in)->join('purchase_order_items as i', 'i.purchase_order_id', '=', 'purchase_orders.id')->sum(\DB::raw('greatest(i.qty - i.received_qty, 0) * i.unit_cost'));

        return [
            ['Drafts', PurchaseOrder::where('status', PurchaseOrder::DRAFT)->count(), 'blue', 'heroicon-o-pencil-square', PurchaseOrder::DRAFT],
            ['Goods to come', (clone $in)->count(), 'violet', 'heroicon-o-truck', 'incoming'],
            ['Value to come', Ui::money($value), 'pink', 'heroicon-o-banknotes', 'incoming'],
            ['Late', $this->nrScope(PurchaseOrder::query(), 'late')->count(), 'red', 'heroicon-o-exclamation-triangle', 'late'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'incoming' => $q->whereIn('status', PurchaseOrder::INCOMING),
            'late' => $q->whereIn('status', PurchaseOrder::INCOMING)->where('expected_on', '<', today()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', array_map(fn ($s) => $s[0], PurchaseOrder::STATES)]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with(['supplier', 'items.product', 'purchases']);
        if ($s = $this->fv('state')) {
            $q->where('status', $s);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['order_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('order_no', 'like', $like)->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
