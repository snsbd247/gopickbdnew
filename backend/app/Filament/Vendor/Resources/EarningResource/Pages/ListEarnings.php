<?php

namespace App\Filament\Vendor\Resources\EarningResource\Pages;

use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\EarningResource;
use App\Models\VendorEarning;
use App\Services\Marketplace\VendorService;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListEarnings extends ListRecords
{
    use NrListPage;

    protected static string $resource = EarningResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Earnings', 'subtitle' => 'Each delivered item: sale, shop commission and your share. Your share moves to the wallet '.app(VendorService::class)->settleDays().' day(s) after delivery.', 'icon' => 'heroicon-o-receipt-percent', 'unit' => 'lines', 'search' => 'Search order no. or product...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Print statement', 'icon' => 'heroicon-o-printer', 'url' => route('marketplace.statement', ['vendor' => CurrentVendor::id()])]];
    }

    public function nrCards(): array
    {
        $mine = fn () => VendorEarning::where('vendor_id', CurrentVendor::id());
        $m = fn () => $mine()->where('created_at', '>=', now()->startOfMonth());

        return [
            ['Sales (month)', Ui::money((float) $m()->sum('sale_amount')), 'pink', 'heroicon-o-shopping-cart', 'month'],
            ['Commission (month)', Ui::money((float) $m()->sum('commission')), 'red', 'heroicon-o-receipt-percent', 'month'],
            ['Your share (month)', Ui::money((float) $m()->sum('earning')), 'green', 'heroicon-o-banknotes', 'month'],
            ['Waiting', Ui::money((float) $mine()->where('status', 'pending')->sum('earning')), 'amber', 'heroicon-o-clock', 'pending'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'month' => $q->where('created_at', '>=', now()->startOfMonth()),
            'pending' => $q->where('status', 'pending'),
            default => $q,
        };
    }

    public function nrSearchColumns(): array
    {
        return ['order_id'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->whereHas('order', fn ($o) => $o->where('order_no', 'like', $like))
            ->orWhereHas('item', fn ($i) => $i->where('product_name', 'like', $like)));
    }
}
