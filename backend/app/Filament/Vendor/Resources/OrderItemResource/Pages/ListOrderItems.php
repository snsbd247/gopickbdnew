<?php

namespace App\Filament\Vendor\Resources\OrderItemResource\Pages;

use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\OrderItemResource;
use App\Models\Order;
use App\Models\OrderItem;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListOrderItems extends ListRecords
{
    use NrListPage;

    protected static string $resource = OrderItemResource::class;

    private const OPEN = [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED, Order::PROCESSING, Order::SHIPPED];

    public function nrMeta(): array
    {
        return ['title' => 'Orders', 'subtitle' => 'Orders with your products — the shop packs and delivers them', 'icon' => 'heroicon-o-shopping-cart', 'unit' => 'items', 'search' => 'Search order no. or product...'];
    }

    private function mine(): Builder
    {
        return OrderItem::where('vendor_id', CurrentVendor::id());
    }

    public function nrCards(): array
    {
        $by = fn (array $s) => $this->mine()->whereHas('order', fn ($o) => $o->whereIn('status', $s));

        return [
            ['In progress', $by(self::OPEN)->count(), 'amber', 'heroicon-o-clock', 'open'],
            ['Delivered', $by([Order::DELIVERED, Order::PARTIAL_DELIVERED])->count(), 'green', 'heroicon-o-check-circle', 'delivered'],
            ['Cancelled / returned', $by([Order::CANCELLED, Order::RETURNED])->count(), 'red', 'heroicon-o-x-circle', 'closed'],
            ['Sold this month', Ui::money((float) $by([Order::DELIVERED, Order::PARTIAL_DELIVERED])->where('created_at', '>=', now()->startOfMonth())->sum('line_total')), 'purple', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $s = match ($card) {
            'open' => self::OPEN,
            'delivered' => [Order::DELIVERED, Order::PARTIAL_DELIVERED],
            'closed' => [Order::CANCELLED, Order::RETURNED],
            default => null,
        };

        return $s ? $q->whereHas('order', fn ($o) => $o->whereIn('status', $s)) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['product_name'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('product_name', 'like', $like)->orWhereHas('order', fn ($o) => $o->where('order_no', 'like', $like)));
    }
}
