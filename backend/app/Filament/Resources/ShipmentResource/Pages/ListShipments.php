<?php

namespace App\Filament\Resources\ShipmentResource\Pages;

use App\Filament\Resources\ShipmentResource;
use App\Filament\Support\NrListPage;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Shipment;
use App\Filament\Support\Ui;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন */
class ListShipments extends ListRecords
{
    use NrListPage;

    protected static string $resource = ShipmentResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Shipments & COD', 'subtitle' => 'Parcels sent to couriers and cash-on-delivery collection', 'icon' => 'heroicon-o-truck', 'unit' => 'shipments', 'search' => 'Search by tracking code or order no...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Ready to Ship', 'icon' => 'heroicon-o-truck', 'url' => \App\Filament\Resources\OrderResource::getUrl().'?status=ready', 'solid' => true]];
    }

    private function delivered(Builder $q): Builder
    {
        return $q->whereHas('order', fn ($o) => $o->whereIn('status', ['delivered', 'partial_delivered']));
    }

    public function nrCards(): array
    {
        return [
            ['Total Sent', Shipment::count(), 'pink', 'heroicon-o-paper-airplane', null],
            ['In Transit', Shipment::where('is_final', false)->count(), 'blue', 'heroicon-o-truck', 'transit'],
            ['Delivered', $this->delivered(Shipment::query())->count(), 'green', 'heroicon-o-check-circle', 'delivered'],
            ['Returned', Shipment::whereHas('order', fn ($o) => $o->where('status', 'returned'))->count(), 'red', 'heroicon-o-arrow-uturn-left', 'returned'],
            ['COD Due', Ui::money($this->delivered(Shipment::where('cod_settled', false))->sum('cod_amount')), 'amber', 'heroicon-o-banknotes', 'due'],
            ['COD Received', Ui::money(Shipment::where('cod_settled', true)->sum('cod_amount')), 'mint', 'heroicon-o-check-badge', 'received'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'transit' => $q->where('is_final', false),
            'delivered' => $this->delivered($q),
            'returned' => $q->whereHas('order', fn ($o) => $o->where('status', 'returned')),
            'due' => $this->delivered($q->where('cod_settled', false)),
            'received' => $q->where('cod_settled', true),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'courier' => ['All Couriers', Shipment::couriers() + (\App\Services\Rider\Riders::on() ? [Shipment::RIDER => 'Own riders'] : [])],
            'state' => ['All States', ['transit' => 'In transit', 'delivered' => 'Delivered', 'returned' => 'Returned']],
            'cod' => ['COD: All', ['due' => 'COD due', 'received' => 'COD received']],
            ...(\App\Services\Rider\Riders::on() ? ['rider' => ['All riders', \App\Services\Rider\Riders::riders()->pluck('name', 'id')->all()]] : []),
            'date' => ['Any time', ['7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('courier'), fn ($q, $v) => $q->where('courier', $v));
        $q->when($this->fv('rider'), fn ($q, $v) => $q->where('courier', Shipment::RIDER)->where('rider_id', (int) $v));
        if ($s = $this->fv('state')) {
            $this->nrScope($q, $s);
        }
        if ($c = $this->fv('cod')) {
            $this->nrScope($q, $c);
        }
        $from = match ($this->fv('date')) { '7d' => now()->subDays(7), '30d' => now()->subDays(30), 'month' => now()->startOfMonth(), default => null };
        $q->when($from, fn ($q) => $q->where('sent_at', '>=', $from));
        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['tracking_code'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $like = str_replace('%#', '%', $like);
        $q->where(fn ($w) => $w->where('tracking_code', 'like', $like)->orWhere('consignment_id', 'like', $like)
            ->orWhereHas('order', fn ($o) => $o->where('order_no', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('name', 'like', $like)));
    }
}
