<?php

namespace App\Filament\Resources\EmiPlanResource\Pages;

use App\Filament\Pages\Emi\EmiSettings;
use App\Filament\Resources\EmiPlanResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\EmiPlan;
use App\Services\Emi\Emi;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListEmiPlans extends ListRecords
{
    use NrListPage;

    protected static string $resource = EmiPlanResource::class;

    private ?array $sum = null;

    public function nrMeta(): array
    {
        return ['title' => 'EMI', 'subtitle' => 'Sales on monthly instalments, with guarantor, papers and fines', 'icon' => 'heroicon-o-calendar-days', 'unit' => 'plans', 'search' => 'Search EMI no., bill, name or phone...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            EmiSettings::canAccess() ? ['label' => 'Settings', 'icon' => 'heroicon-o-cog-6-tooth', 'url' => EmiSettings::getUrl()] : null,
            EmiPlanResource::canCreate() ? ['label' => 'New EMI', 'icon' => 'heroicon-o-plus', 'url' => EmiPlanResource::getUrl('create'), 'solid' => true] : null,
        ]));
    }

    /** চলতি চুক্তিগুলোর যোগফল (একবারই হিসাব) */
    private function sum(): array
    {
        if ($this->sum === null) {
            $this->sum = ['n' => 0, 'due' => 0.0, 'overdue' => 0.0, 'late' => []];
            EmiPlan::whereNull('closed_at')->with('order.dueInstalments')->chunkById(300, function ($list) {
                foreach ($list as $p) {
                    $s = app(Emi::class)->status($p);
                    if (in_array($s['state'], ['running', 'late'], true)) {
                        $this->sum['n']++;
                        $this->sum['due'] += $s['due'];
                        $this->sum['overdue'] += $s['overdue'];
                    }
                    if ($s['state'] === 'late') {
                        $this->sum['late'][] = $p->id;
                    }
                }
            });
        }

        return $this->sum;
    }

    public function nrCards(): array
    {
        $s = $this->sum();

        return [
            ['Running', $s['n'], 'blue', 'heroicon-o-calendar-days', 'open'],
            ['Left to get', Ui::money($s['due']), 'pink', 'heroicon-o-banknotes', 'open'],
            ['Late customers', count($s['late']), 'red', 'heroicon-o-exclamation-circle', 'late'],
            ['Late amount', Ui::money($s['overdue']), 'amber', 'heroicon-o-clock', 'late'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'late' ? $q->whereIn('id', $this->sum()['late'] ?: [0]) : $q->whereNull('closed_at');
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('customer', 'order.dueInstalments');
    }

    public function nrSearchColumns(): array
    {
        return ['plan_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('plan_no', 'like', $like)->orWhere('guarantor_phone', 'like', $like)->orWhereHas('order', fn ($o) => $o->where('order_no', 'like', $like))
            ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
