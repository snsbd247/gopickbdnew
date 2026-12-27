<?php

namespace App\Filament\Resources\VehicleResource\Pages;

use App\Filament\Resources\VehicleResource;
use App\Filament\Support\NrListPage;
use App\Models\Vehicle;
use App\Services\Garage\Reminders;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListVehicles extends ListRecords
{
    use NrListPage;

    protected static string $resource = VehicleResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Vehicles', 'subtitle' => 'Every vehicle that came: owner, history, next service and papers', 'icon' => 'heroicon-o-truck', 'unit' => 'vehicles', 'search' => 'Search plate, model, owner, chassis...'];
    }

    public function nrCards(): array
    {
        $r = app(Reminders::class);

        return [
            ['Vehicles', Vehicle::count(), 'blue', 'heroicon-o-truck', null],
            ['Service due', $r->scope(Vehicle::query(), 'service')->count(), 'amber', 'heroicon-o-wrench-screwdriver', 'service'],
            ['Papers ending', $this->nrScope(Vehicle::query(), 'papers')->count(), 'red', 'heroicon-o-document-text', 'papers'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $r = app(Reminders::class);

        return $card === 'service' ? $r->scope($q, 'service')
            : $q->where(fn ($w) => collect(array_keys(Vehicle::PAPERS))->each(fn ($k) => $w->orWhere(fn ($x) => $r->scope($x, $k))));
    }

    public function nrFilters(): array
    {
        $brands = Vehicle::whereNotNull('brand')->distinct()->orderBy('brand')->pluck('brand')->all();

        return ['kind' => ['All types', Vehicle::KINDS], 'brand' => ['All brands', array_combine($brands, $brands)]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with('customer:id,name,phone')->withCount('cards');
        foreach (['kind', 'brand'] as $k) {
            if ($v = $this->fv($k)) {
                $q->where($k, $v);
            }
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['brand', 'model', 'engine_no', 'chassis_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $key = Vehicle::key($this->search);
        $q->where(function ($w) use ($like, $key) {
            foreach ($this->nrSearchColumns() as $c) {
                $w->orWhere($c, 'like', $like);
            }
            $w->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like));
            $key !== '' ? $w->orWhere('plate_key', 'like', "%{$key}%") : null;
        });
    }
}
