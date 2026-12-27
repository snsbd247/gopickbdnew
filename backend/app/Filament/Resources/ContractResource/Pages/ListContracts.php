<?php

namespace App\Filament\Resources\ContractResource\Pages;

use App\Filament\Resources\ContractResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Contract;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListContracts extends ListRecords
{
    use NrListPage;

    protected static string $resource = ContractResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Contracts', 'subtitle' => 'Service contracts and their bills', 'icon' => 'heroicon-o-document-check', 'unit' => 'contracts', 'search' => 'Search no., customer or phone...'];
    }

    public function nrCards(): array
    {
        $month = Contract::where('status', 'active')->where('kind', 'fixed')->get(['amount', 'every_months'])->sum(fn ($c) => $c->amount / $c->every_months);

        return [
            ['Active', Contract::where('status', 'active')->count(), 'green', 'heroicon-o-document-check', 'active'],
            ['Ending soon', $this->nrScope(Contract::query(), 'ending')->count(), 'red', 'heroicon-o-clock', 'ending'],
            ['Paused', Contract::where('status', 'paused')->count(), 'amber', 'heroicon-o-pause-circle', 'paused'],
            ['A month', Ui::money($month), 'pink', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'ending' ? $q->where('status', 'active')->whereDate('ends_on', '<=', today()->addDays(Contract::WARN_DAYS)) : $q->where('status', $card);
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('customer');
    }

    public function nrSearchColumns(): array
    {
        return ['contract_no', 'title'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('contract_no', 'like', $like)->orWhere('title', 'like', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
