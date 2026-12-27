<?php

namespace App\Filament\Resources\CompanyReturnResource\Pages;

use App\Filament\Pages\Pharmacy\ExpiryReturn;
use App\Filament\Resources\CompanyReturnResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\CompanyReturn;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListCompanyReturns extends ListRecords
{
    use NrListPage;

    protected static string $resource = CompanyReturnResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Company returns', 'subtitle' => 'Medicines sent back before or after expiry, and what the company gave', 'icon' => 'heroicon-o-arrow-uturn-left', 'unit' => 'returns', 'search' => 'Search no. or supplier...'];
    }

    public function nrButtons(): array
    {
        return ExpiryReturn::canAccess() ? [['label' => 'New return', 'icon' => 'heroicon-o-plus', 'url' => ExpiryReturn::getUrl(), 'solid' => true]] : [];
    }

    public function nrCards(): array
    {
        $wait = CompanyReturn::where('status', CompanyReturn::SENT);
        $done = CompanyReturn::where('status', CompanyReturn::SETTLED)->where('settled_on', '>=', now()->subYear()->toDateString());

        return [
            ['Waiting', (clone $wait)->count(), 'amber', 'heroicon-o-clock', CompanyReturn::SENT],
            ['Waiting, at cost', Ui::money((clone $wait)->sum('value')), 'pink', 'heroicon-o-banknotes', CompanyReturn::SENT],
            ['Got in 1 year', Ui::money((clone $done)->sum('received')), 'green', 'heroicon-o-check-circle', CompanyReturn::SETTLED],
            ['Lost in 1 year', Ui::money((clone $done)->sum('value') - (clone $done)->sum('received')), 'red', 'heroicon-o-arrow-trending-down', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('supplier', 'warehouse');
    }

    public function nrSearchColumns(): array
    {
        return ['return_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('return_no', 'like', $like)->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)));
    }
}
