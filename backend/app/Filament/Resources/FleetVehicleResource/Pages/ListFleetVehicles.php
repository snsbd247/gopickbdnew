<?php

namespace App\Filament\Resources\FleetVehicleResource\Pages;

use App\Filament\Resources\FleetVehicleResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\FleetVehicle;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ListFleetVehicles extends ListRecords
{
    use NrListPage;

    protected static string $resource = FleetVehicleResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Our vehicles', 'subtitle' => 'Fuel, repair, kilometres and papers of your own vehicles', 'icon' => 'heroicon-o-truck', 'unit' => 'vehicles', 'search' => 'Search plate, name or driver...'];
    }

    public function nrCards(): array
    {
        $cost = DB::table('fleet_logs as l')->join('expenses as e', 'e.id', '=', 'l.expense_id')->where('l.logged_on', '>=', now()->startOfMonth()->toDateString());

        return [
            ['In use', FleetVehicle::where('is_active', true)->count(), 'blue', 'heroicon-o-truck', 'active'],
            ['Papers ending', $this->nrScope(FleetVehicle::query(), 'papers')->count(), 'red', 'heroicon-o-document-text', 'papers'],
            ['Cost this month', Ui::money((clone $cost)->sum('e.amount')), 'pink', 'heroicon-o-banknotes', null],
            ['Fuel this month', Ui::money((clone $cost)->where('l.kind', 'fuel')->sum('e.amount')), 'amber', 'heroicon-o-fire', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'papers' ? $q->where('is_active', true)->where(function ($w) {
            foreach (array_keys(FleetVehicle::PAPERS) as $c) {
                $w->orWhereDate($c, '<=', today()->addDays(FleetVehicle::WARN_DAYS));
            }
        }) : $q->where('is_active', true);
    }

    public function nrSearchColumns(): array
    {
        return ['plate', 'name', 'driver'];
    }
}
