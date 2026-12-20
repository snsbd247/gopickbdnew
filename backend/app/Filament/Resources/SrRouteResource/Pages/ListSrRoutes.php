<?php

namespace App\Filament\Resources\SrRouteResource\Pages;

use App\Filament\Resources\SrRouteResource;
use App\Filament\Support\NrListPage;
use App\Models\SrRoute;
use App\Services\FieldSales\FieldSales;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSrRoutes extends ListRecords
{
    use NrListPage;

    protected static string $resource = SrRouteResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'SR routes', 'subtitle' => 'Which shops each sales representative visits, and on which days', 'icon' => 'heroicon-o-map', 'unit' => 'routes', 'search' => 'Search by route name...'];
    }

    public function nrCards(): array
    {
        $day = FieldSales::dayKey();

        return [
            ['Routes', SrRoute::count(), 'pink', 'heroicon-o-map', null],
            ['Active', SrRoute::where('is_active', true)->count(), 'green', 'heroicon-o-check-circle', 'active'],
            ['Today', SrRoute::where('is_active', true)->get()->filter(fn ($r) => $r->runsOn($day))->count(), 'blue', 'heroicon-o-calendar', 'today'],
            ['No SR', SrRoute::whereNull('sr_id')->count(), 'amber', 'heroicon-o-user-minus', 'nosr'],
            ['SRs', FieldSales::srs()->count(), 'purple', 'heroicon-o-users', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $day = FieldSales::dayKey();

        return match ($card) {
            'active' => $q->where('is_active', true),
            'today' => $q->where('is_active', true)->where(fn ($w) => $w->whereNull('days')->orWhereJsonLength('days', 0)->orWhereJsonContains('days', $day)),
            'nosr' => $q->whereNull('sr_id'),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['sr' => ['All SRs', FieldSales::srs()->pluck('name', 'id')->all()]];
    }

    public function nrApply(Builder $q): Builder
    {
        return ($s = $this->fv('sr')) ? $q->where('sr_id', (int) $s) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
