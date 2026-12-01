<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\CreateAction::make()->label('New manual order (WhatsApp / FB / Phone)')->icon('heroicon-o-plus'),
            // বর্তমান ট্যাব, ফিল্টার আর সার্চ অনুযায়ী সব অর্ডার (শুধু ম্যানেজার/সুপার অ্যাডমিন — কাস্টমারের ফোন নম্বর থাকে)
            \Filament\Actions\Action::make('exportCsv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => (bool) auth()->user()?->canManageCatalog())
                ->action(fn () => app(\App\Services\Report\OrderCsvExporter::class)
                    ->download($this->getFilteredTableQuery(), 'orders-'.now()->format('Ymd-His').'.csv')),
        ];
    }

    /** স্ট্যাটাস অনুযায়ী ট্যাব (গণনাসহ) */
    public function getTabs(): array
    {
        $counts = Order::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $tab = fn (string $label, array $statuses) => Tab::make($label)
            ->badge((int) collect($statuses)->sum(fn ($s) => $counts[$s] ?? 0) ?: null)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses));

        return [
            'all' => Tab::make('All'),
            'to_call' => $tab('To call', [Order::PENDING, Order::ON_HOLD])->icon('heroicon-o-phone'),
            'pending' => $tab('Pending', [Order::PENDING]),
            'on_hold' => $tab('On hold', [Order::ON_HOLD]),
            'confirmed' => $tab('Confirmed', [Order::CONFIRMED, Order::PROCESSING]),
            'shipped' => $tab('Shipped', [Order::SHIPPED]),
            'delivered' => $tab('Delivered', [Order::DELIVERED, Order::PARTIAL_DELIVERED]),
            'closed' => $tab('Cancelled / Returned', [Order::CANCELLED, Order::RETURNED]),
        ];
    }
}
