<?php

namespace App\Filament\Resources\RiderResource\Pages;

use App\Filament\Resources\RiderResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\RiderDeposit;
use App\Models\Shipment;
use App\Services\Rider\Riders;
use Illuminate\Database\Eloquent\Builder;

class ListRiders extends \Filament\Resources\Pages\ListRecords
{
    use NrListPage;

    protected static string $resource = RiderResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Riders', 'subtitle' => 'Your own delivery staff: parcels on hand, cash they collected, and cash you received. Add a rider in Staff with the role "Rider".', 'icon' => 'heroicon-o-user', 'unit' => 'riders', 'search' => 'Search name or phone...'];
    }

    public function nrButtons(): array
    {
        return \App\Filament\Resources\UserResource::canAccess()
            ? [['label' => 'Add rider', 'icon' => 'heroicon-o-plus', 'url' => \App\Filament\Resources\UserResource::getUrl('create'), 'solid' => true]] : [];
    }

    public function nrCards(): array
    {
        $riderShip = Shipment::where('courier', Shipment::RIDER);
        $cash = (float) (clone $riderShip)->where('courier_status', 'delivered')->where('cod_settled', false)->get()
            ->sum(fn (Shipment $s) => (float) $s->cod_amount - (float) $s->delivery_fee);

        return [
            ['Riders', Riders::riders()->count(), 'blue', 'heroicon-o-user', null],
            ['Parcels with riders', (clone $riderShip)->where('is_final', false)->count(), 'violet', 'heroicon-o-truck', null],
            ['Cash with riders', Ui::money($cash), 'amber', 'heroicon-o-banknotes', null],
            ['Received this month', Ui::money((float) RiderDeposit::where('created_at', '>=', now()->startOfMonth())->sum('amount')), 'green', 'heroicon-o-check-badge', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone'];
    }
}
