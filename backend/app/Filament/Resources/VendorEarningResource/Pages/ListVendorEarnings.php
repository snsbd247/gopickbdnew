<?php

namespace App\Filament\Resources\VendorEarningResource\Pages;

use App\Filament\Resources\VendorEarningResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Vendor;
use App\Models\VendorEarning;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListVendorEarnings extends ListRecords
{
    use NrListPage;

    protected static string $resource = VendorEarningResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Commission', 'subtitle' => 'Every delivered vendor item: sale, your commission and the vendor\'s share (returns show as minus)', 'icon' => 'heroicon-o-receipt-percent', 'unit' => 'lines', 'search' => 'Search order no. or product...'];
    }

    public function nrCards(): array
    {
        $m = VendorEarning::where('created_at', '>=', now()->startOfMonth());

        return [
            ['Vendor sales (month)', Ui::money((float) (clone $m)->sum('sale_amount')), 'pink', 'heroicon-o-shopping-cart', 'month'],
            ['Commission (month)', Ui::money((float) (clone $m)->sum('commission')), 'green', 'heroicon-o-receipt-percent', 'month'],
            ['Vendor share (month)', Ui::money((float) (clone $m)->sum('earning')), 'purple', 'heroicon-o-building-storefront', 'month'],
            ['Holding', Ui::money((float) VendorEarning::where('status', 'pending')->sum('earning')), 'amber', 'heroicon-o-clock', 'pending'],
            ['Returns (month)', Ui::money((float) -(clone $m)->where('type', 'reversal')->sum('sale_amount')), 'red', 'heroicon-o-arrow-uturn-left', 'reversal'],
            ['Commission (all time)', Ui::money((float) VendorEarning::sum('commission')), 'blue', 'heroicon-o-chart-bar', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'month' => $q->where('created_at', '>=', now()->startOfMonth()),
            'pending' => $q->where('status', 'pending'),
            'reversal' => $q->where('type', 'reversal'),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'vendor' => ['All vendors', Vendor::orderBy('shop_name')->pluck('shop_name', 'id')->all()],
            'status' => ['All', ['pending' => 'Holding', 'settled' => 'In wallet']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        if ($v = $this->fv('vendor')) {
            $q->where('vendor_id', $v);
        }

        return ($s = $this->fv('status')) ? $q->where('status', $s) : $q;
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
