<?php

namespace App\Filament\Resources\GarageJobResource\Pages;

use App\Filament\Pages\Garage\WorkBoard;
use App\Filament\Resources\GarageJobResource;
use App\Filament\Support\NrListPage;
use App\Models\GarageJob;
use App\Models\RepairJob;
use App\Models\Vehicle;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListGarageJobs extends ListRecords
{
    use NrListPage;

    protected static string $resource = GarageJobResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Job cards', 'subtitle' => 'Vehicles in the garage: from job card to gate pass', 'icon' => 'heroicon-o-clipboard-document-list',
            'unit' => 'cards', 'search' => 'Search plate, card, name or phone...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            ['label' => 'Work board', 'icon' => 'heroicon-o-view-columns', 'url' => WorkBoard::getUrl()],
            GarageJobResource::canCreate() ? ['label' => 'New job card', 'icon' => 'heroicon-o-plus', 'url' => GarageJobResource::getUrl('create'), 'solid' => true] : null,
        ]));
    }

    public function nrCards(): array
    {
        $n = fn (string $k) => $this->nrScope(GarageJob::query(), $k)->count();

        return [
            ['In the garage', $n('inside'), 'blue', 'heroicon-o-truck', 'inside'],
            ['Wait approval', $n('approval'), 'amber', 'heroicon-o-hand-raised', 'approval'],
            ['Ready', $n(RepairJob::READY), 'green', 'heroicon-o-check-circle', RepairJob::READY],
            ['Late', $n('late'), 'red', 'heroicon-o-clock', 'late'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            // খোলা, অথবা বিল হয়েছে কিন্তু গেট পাস হয়নি
            'inside' => $q->where(fn ($w) => $w->whereNotIn('status', RepairJob::CLOSED)->orWhere(fn ($x) => $x->where('status', RepairJob::DELIVERED)->whereHas('card', fn ($c) => $c->whereNull('gate_pass_no')))),
            'late' => $q->whereNotIn('status', [...RepairJob::CLOSED, RepairJob::READY])->where('promised_on', '<', today()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', array_map(fn ($s) => $s[0], RepairJob::STATES)], 'mech' => ['All mechanics', GarageJobResource::mechanics()]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->with(['card.vehicle', 'works.mechanic:id,name']);
        if ($s = $this->fv('state')) {
            $q->where('status', $s);
        }
        if ($m = $this->fv('mech')) {
            $q->whereHas('works', fn ($w) => $w->where('mechanic_id', (int) $m));
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['job_no', 'name', 'phone'];
    }

    /** নম্বর প্লেট: স্পেস আর ড্যাশ ছাড়া মেলানো */
    public function nrSearchQuery(Builder $q, string $like): void
    {
        $key = Vehicle::key($this->search);
        $q->where(function ($w) use ($like, $key) {
            foreach ($this->nrSearchColumns() as $c) {
                $w->orWhere($c, 'like', $like);
            }
            if ($key !== '') {
                $w->orWhereHas('card.vehicle', fn ($v) => $v->where('plate_key', 'like', "%{$key}%"));
            }
        });
    }
}
