<?php

namespace App\Filament\Resources\LeadResource\Pages;

use App\Filament\Resources\LeadResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Lead;
use App\Support\Permissions;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListLeads extends ListRecords
{
    use NrListPage;

    protected static string $resource = LeadResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Leads', 'subtitle' => Permissions::can('crm', 'all') ? 'People who may buy, and when to call them' : 'Your leads and when to call them', 'icon' => 'heroicon-o-funnel', 'unit' => 'leads', 'search' => 'Search name, mobile or company...'];
    }

    public function nrCards(): array
    {
        $q = fn (string $card) => $this->nrScope(LeadResource::getEloquentQuery(), $card);

        return [
            ['Call today', $q('today')->count(), 'red', 'heroicon-o-phone', 'today'],
            ['Open', $q('open')->count(), 'blue', 'heroicon-o-funnel', 'open'],
            ['Open value', Ui::money($q('open')->sum('value')), 'violet', 'heroicon-o-banknotes', null],
            ['Won this month', $q('won')->count(), 'green', 'heroicon-o-trophy', 'won'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'today' => $q->whereIn('stage', Lead::OPEN)->where('next_call_at', '<=', now()->endOfDay()),
            'open' => $q->whereIn('stage', Lead::OPEN),
            'won' => $q->where('stage', 'won')->where('closed_at', '>=', now()->startOfMonth()),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['stage' => ['All stages', array_map(fn ($s) => $s[0], Lead::STAGES)], 'source' => ['Came from', Lead::SOURCES]] + (Permissions::can('crm', 'all') ? ['owner' => ['Everyone', LeadResource::staff()]] : []);
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('owner')->when($this->fv('stage'), fn ($w, $v) => $w->where('stage', $v))->when($this->fv('source'), fn ($w, $v) => $w->where('source', $v))->when($this->fv('owner'), fn ($w, $v) => $w->where('owner_id', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone', 'company', 'interest'];
    }
}
