<?php

namespace App\Filament\Resources\CouponResource\Pages;

use App\Filament\Resources\CouponResource;
use App\Filament\Support\NrListPage;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Coupon;
use App\Models\Order;
use App\Filament\Support\Ui;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন */
class ListCoupons extends ListRecords
{
    use NrListPage;

    protected static string $resource = CouponResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Coupons', 'subtitle' => 'Discount codes, limits and how much they were used', 'icon' => 'heroicon-o-ticket', 'unit' => 'coupons', 'search' => 'Search by code...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Add Coupon', 'icon' => 'heroicon-o-plus', 'url' => CouponResource::getUrl('create'), 'solid' => true]];
    }

    public function nrCards(): array
    {
        return [
            ['Total Coupons', Coupon::count(), 'pink', 'heroicon-o-ticket', null],
            ['Active', $this->nrScope(Coupon::query(), 'active')->count(), 'green', 'heroicon-o-check-circle', 'active'],
            ['Scheduled', $this->nrScope(Coupon::query(), 'scheduled')->count(), 'blue', 'heroicon-o-clock', 'scheduled'],
            ['Expired', $this->nrScope(Coupon::query(), 'expired')->count(), 'red', 'heroicon-o-x-circle', 'expired'],
            ['Times Used', (int) Coupon::sum('used_count'), 'purple', 'heroicon-o-receipt-percent', null],
            ['Discount Given', Ui::money(Order::whereNotNull('coupon_id')->whereNotIn('status', ['cancelled', 'returned'])->sum('discount')), 'amber', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'active' => $q->where('is_active', true)->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
                ->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now())),
            'scheduled' => $q->where('is_active', true)->where('starts_at', '>', now()),
            'expired' => $q->where('ends_at', '<', now()),
            'inactive' => $q->where('is_active', false),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'state' => ['All Status', ['active' => 'Active', 'scheduled' => 'Scheduled', 'expired' => 'Expired', 'inactive' => 'Turned off']],
            'type' => ['All Types', ['percent' => 'Percent (%)', 'fixed' => 'Fixed (৳)']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        if ($s = $this->fv('state')) {
            $this->nrScope($q, $s);
        }
        $q->when($this->fv('type'), fn ($q, $v) => $q->where('type', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['code'];
    }
}
