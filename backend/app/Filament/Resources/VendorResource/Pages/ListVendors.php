<?php

namespace App\Filament\Resources\VendorResource\Pages;

use App\Filament\Pages\MarketplaceSettings;
use App\Filament\Resources\VendorResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Vendor;
use App\Models\VendorEarning;
use App\Models\Wallet;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListVendors extends ListRecords
{
    use NrListPage;

    protected static string $resource = VendorResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Vendors', 'subtitle' => 'Sellers on your marketplace — approve, set commission, see what you owe them', 'icon' => 'heroicon-o-building-storefront', 'unit' => 'vendors', 'search' => 'Search shop, phone or email...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Marketplace settings', 'icon' => 'heroicon-o-cog-6-tooth', 'url' => MarketplaceSettings::getUrl()],
            ['label' => 'Add vendor', 'icon' => 'heroicon-o-plus', 'url' => VendorResource::getUrl('create'), 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        $type = (new Vendor)->getMorphClass();

        return [
            ['Total vendors', Vendor::count(), 'pink', 'heroicon-o-building-storefront', null],
            ['Approved', Vendor::where('status', 'approved')->count(), 'green', 'heroicon-o-check-badge', 'approved'],
            ['To approve', Vendor::where('status', 'pending')->count(), 'amber', 'heroicon-o-clock', 'pending'],
            ['Owed (wallets)', Ui::money((float) Wallet::where('owner_type', $type)->sum('balance')), 'purple', 'heroicon-o-wallet', null],
            ['In holding', Ui::money((float) VendorEarning::where('status', 'pending')->sum('earning')), 'blue', 'heroicon-o-pause-circle', null],
            ['Fee (month)', Ui::money((float) VendorEarning::where('created_at', '>=', now()->startOfMonth())->sum('commission')), 'red', 'heroicon-o-receipt-percent', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return in_array($card, array_keys(Vendor::STATUSES), true) ? $q->where('status', $card) : $q;
    }

    public function nrFilters(): array
    {
        return ['status' => ['All status', Vendor::STATUSES]];
    }

    public function nrApply(Builder $q): Builder
    {
        return ($s = $this->fv('status')) ? $q->where('status', $s) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['shop_name', 'phone', 'email', 'slug'];
    }
}
