<?php

namespace App\Filament\Resources\AffiliatePayoutResource\Pages;

use App\Filament\Resources\AffiliatePayoutResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\AffiliatePayout;
use Illuminate\Database\Eloquent\Builder;

class ListAffiliatePayouts extends \Filament\Resources\Pages\ListRecords
{
    use NrListPage;

    protected static string $resource = AffiliatePayoutResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Affiliate payouts', 'subtitle' => 'Withdrawal requests from affiliates and money paid to them', 'icon' => 'heroicon-o-banknotes', 'unit' => 'payouts', 'search' => 'Search name, phone, code or TrxID...'];
    }

    public function nrCards(): array
    {
        $req = AffiliatePayout::where('status', AffiliatePayout::REQUESTED);
        $month = AffiliatePayout::where('status', AffiliatePayout::PAID)->where('paid_at', '>=', now()->startOfMonth());

        return [
            ['Requests waiting', $req->clone()->count(), 'amber', 'heroicon-o-inbox', AffiliatePayout::REQUESTED],
            ['Requested amount', Ui::money((float) $req->clone()->sum('amount')), 'red', 'heroicon-o-banknotes', null],
            ['Paid this month', Ui::money((float) $month->sum('amount')), 'green', 'heroicon-o-check-circle', AffiliatePayout::PAID],
            ['Paid in total', Ui::money((float) AffiliatePayout::where('status', AffiliatePayout::PAID)->sum('amount')), 'blue', 'heroicon-o-chart-bar', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrFilters(): array
    {
        return ['state' => ['All statuses', AffiliatePayout::STATUSES], 'method' => ['All methods', AffiliatePayout::METHODS]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('state'), fn ($q, $v) => $q->where('status', $v))
            ->when($this->fv('method'), fn ($q, $v) => $q->where('method', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['reference'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('affiliate_payouts.reference', 'like', $like)
            ->orWhereHas('affiliate', fn ($a) => $a->where('code', 'like', $like)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $like)->orWhere('phone', 'like', $like))));
    }
}
