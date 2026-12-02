<?php

namespace App\Filament\Resources\VendorPayoutResource\Pages;

use App\Filament\Resources\VendorPayoutResource;
use App\Filament\Resources\VendorResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\VendorPayout;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageVendorPayouts extends ManageRecords
{
    use NrListPage;

    protected static string $resource = VendorPayoutResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Vendor payouts', 'subtitle' => 'Withdrawal requests from vendor wallets — send the money, then mark it paid', 'icon' => 'heroicon-o-banknotes', 'unit' => 'payouts', 'search' => 'Search payout no. or vendor...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Vendors', 'icon' => 'heroicon-o-building-storefront', 'url' => VendorResource::getUrl()]];
    }

    public function nrCards(): array
    {
        $m0 = now()->startOfMonth();

        return [
            ['Waiting', VendorPayout::where('status', 'requested')->count(), 'amber', 'heroicon-o-clock', 'requested'],
            ['Waiting amount', Ui::money((float) VendorPayout::where('status', 'requested')->sum('amount')), 'red', 'heroicon-o-banknotes', 'requested'],
            ['Paid (month)', Ui::money((float) VendorPayout::where('status', 'paid')->where('decided_at', '>=', $m0)->sum('amount')), 'green', 'heroicon-o-check-circle', 'paid'],
            ['Paid (all time)', Ui::money((float) VendorPayout::where('status', 'paid')->sum('amount')), 'purple', 'heroicon-o-wallet', 'paid'],
            ['Rejected', VendorPayout::where('status', 'rejected')->count(), 'blue', 'heroicon-o-x-circle', 'rejected'],
            ['All requests', VendorPayout::count(), 'pink', 'heroicon-o-queue-list', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return array_key_exists($card, VendorPayout::STATUSES) ? $q->where('status', $card) : $q;
    }

    public function nrFilters(): array
    {
        return ['status' => ['All status', VendorPayout::STATUSES]];
    }

    public function nrApply(Builder $q): Builder
    {
        return ($s = $this->fv('status')) ? $q->where('status', $s) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['payout_no', 'account', 'reference'];
    }
}
