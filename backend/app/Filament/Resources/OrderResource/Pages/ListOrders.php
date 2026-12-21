<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Order;
use App\Services\Report\OrderCsvExporter;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/** Orders তালিকা — মালিকের স্যাম্পল (design/Orders List.png, UI.md §৩.গ) */
class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;
    protected static string $view = 'filament.resources.order-resource.pages.list-orders';

    /** All Status সিলেক্টের অপশন (গ্রুপসহ) */
    public const STATUS_OPTIONS = [
        'to_call' => 'To call (Pending + On hold)',
        Order::PENDING => 'Pending',
        Order::ON_HOLD => 'On hold',
        Order::CONFIRMED => 'Confirmed',
        Order::SHIPPED => 'Shipped',
        Order::PROCESSING => 'Processing',
        Order::DELIVERED => 'Delivered',
        Order::RETURNED => 'Returned',
        Order::CANCELLED => 'Cancelled',
        'duplicates' => 'Possible duplicates',
        'preorders' => 'Pre-orders (not shipped yet)',
    ];
    public const DATE_OPTIONS = ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month'];
    public const PAYMENT_OPTIONS = ['cod' => 'COD', 'bkash' => 'bKash', 'sslcommerz' => 'SSLCommerz', 'nagad' => 'Nagad', 'paid' => 'Paid', 'unpaid' => 'Unpaid'];
    public const COURIER_OPTIONS = ['pathao' => 'Pathao', 'steadfast' => 'Steadfast', 'redx' => 'RedX', 'paperfly' => 'Paperfly', 'ecourier' => 'eCourier', 'manual' => 'Other courier', 'none' => 'Not assigned'];

    #[Url]
    public ?string $status = null;
    #[Url]
    public ?string $date = null;
    #[Url]
    public ?string $source = null;
    #[Url]
    public ?string $payment = null;
    #[Url]
    public ?string $courier = null;
    #[Url(as: 'q')]
    public ?string $search = null;

    public function getHeading(): string
    {
        return ''; // শিরোনাম view-এ
    }

    public function getBreadcrumbs(): array
    {
        return [];
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'date', 'source', 'payment', 'courier'], true)) {
            $this->resetPage();
        }
    }

    public function applyFilters(): void
    {
        $this->resetPage();
    }

    public function setStatusFilter(?string $status): void
    {
        $this->status = $status;
        $this->resetPage();
    }

    public function table(\Filament\Tables\Table $table): \Filament\Tables\Table
    {
        return OrderResource::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $this->applyBar(OrderResource::baseQuery($query)));
    }

    /** ফিল্টার সারি → কোয়েরি */
    public function applyBar(Builder $q): Builder
    {
        // মডিউল store_sales: দোকানের বিক্রি (Sales + POS) Sales পেজে — এখানে শুধু অনলাইন অর্ডার
        $q->when(\App\Services\Sales\StoreSales::on(), fn ($q) => $q->whereNotIn('orders.source', Order::COUNTER_SOURCES));
        $statuses = match ($this->status) {
            'to_call' => [Order::PENDING, Order::ON_HOLD],
            'duplicates' => \App\Support\DuplicateOrders::OPEN,
            'ready' => [Order::CONFIRMED],
            Order::DELIVERED => [Order::DELIVERED, Order::PARTIAL_DELIVERED],
            null, '' => null,
            default => array_key_exists($this->status, Order::STATUSES) ? [$this->status] : null,
        };
        $q->when($statuses, fn ($q) => $q->whereIn('orders.status', $statuses));
        $q->when($this->status === 'duplicates', fn ($q) => \App\Support\DuplicateOrders::only($q));
        $q->when($this->status === 'preorders', fn ($q) => $q->where('orders.is_preorder', true)->whereIn('orders.status', [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED]));
        $q->when($this->source && array_key_exists($this->source, Order::SOURCES), fn ($q) => $q->where('orders.source', $this->source));
        match ($this->payment) {
            'cod', 'bkash', 'sslcommerz', 'nagad' => $q->where('payment_method', $this->payment),
            'paid' => $q->where('payment_status', 'paid'),
            'unpaid' => $q->where('payment_status', '!=', 'paid'),
            default => null,
        };
        match ($this->courier) {
            'pathao', 'steadfast', 'redx', 'paperfly', 'ecourier', 'manual' => $q->whereHas('latestShipment', fn ($s) => $s->where('courier', $this->courier)),
            'none' => $q->doesntHave('shipments'),
            default => null,
        };
        $now = now();
        [$from, $to] = match ($this->date) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'last_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            default => [null, null],
        };
        $q->when($from, fn ($q) => $q->whereBetween('orders.created_at', [$from, $to]));
        if ($term = trim((string) $this->search)) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], ltrim($term, '#')).'%';
            $q->where(fn ($w) => $w->where('order_no', 'like', $like)->orWhere('phone', 'like', $like)->orWhere('name', 'like', $like));
        }

        return $q;
    }

    /** কার্ডের সংখ্যা (সব অর্ডার) */
    public function statusCounts(): array
    {
        $c = Order::query()->when(\App\Services\Sales\StoreSales::on(), fn ($q) => $q->whereNotIn('source', Order::COUNTER_SOURCES))
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'total' => (int) $c->sum(),
            'pending' => (int) ($c[Order::PENDING] ?? 0),
            'on_hold' => (int) ($c[Order::ON_HOLD] ?? 0),
            'confirmed' => (int) ($c[Order::CONFIRMED] ?? 0),
            'processing' => (int) ($c[Order::PROCESSING] ?? 0),
            'shipped' => (int) ($c[Order::SHIPPED] ?? 0),
            'delivered' => (int) (($c[Order::DELIVERED] ?? 0) + ($c[Order::PARTIAL_DELIVERED] ?? 0)),
            'cancelled' => (int) ($c[Order::CANCELLED] ?? 0),
        ];
    }

    public function getTabs(): array
    {
        $sales = \App\Services\Sales\StoreSales::on();
        $counts = Order::query()->when($sales, fn ($q) => $q->whereNotIn('source', Order::COUNTER_SOURCES))
            ->selectRaw('source, count(*) as c')->groupBy('source')->pluck('c', 'source');
        $tab = fn (string $source, string $label, string $icon) => Tab::make($label.' ('.number_format((int) ($counts[$source] ?? 0)).')')
            ->icon($icon)->modifyQueryUsing(fn (Builder $query) => $query->where('orders.source', $source));

        // অনলাইন স্টোর বন্ধ (শুধু দোকান): অনলাইন সোর্সের ট্যাব শুধু পুরনো অর্ডার থাকলে
        $online = \App\Support\SalesChannels::online();

        return [
            'all' => Tab::make('All Orders ('.number_format((int) $counts->sum()).')')->icon('heroicon-o-shopping-cart'),
            ...array_filter([
                Order::SOURCE_WEBSITE => $tab(Order::SOURCE_WEBSITE, 'Website', 'heroicon-o-computer-desktop'),
                Order::SOURCE_LANDING => $tab(Order::SOURCE_LANDING, 'Landing Page', 'heroicon-o-square-3-stack-3d'),
                Order::SOURCE_WHATSAPP => $tab(Order::SOURCE_WHATSAPP, 'WhatsApp', 'heroicon-o-chat-bubble-oval-left-ellipsis'),
                Order::SOURCE_FACEBOOK => $tab(Order::SOURCE_FACEBOOK, 'Facebook', 'heroicon-o-hand-thumb-up'),
                Order::SOURCE_PHONE => $tab(Order::SOURCE_PHONE, 'Phone', 'heroicon-o-phone'),
                Order::SOURCE_ADMIN => $tab(Order::SOURCE_ADMIN, 'Admin', 'heroicon-o-user'),
            ], fn ($t, $src) => $online || ($counts[$src] ?? 0), ARRAY_FILTER_USE_BOTH),
            ...(! $sales && (\App\Support\Modules::enabled('pos') || ($counts[Order::SOURCE_POS] ?? 0)) ? [Order::SOURCE_POS => $tab(Order::SOURCE_POS, 'POS', 'heroicon-o-calculator')] : []),
        ];
    }

    /** হেডারের Bulk Action ড্রপডাউন (টেবিলের bulk action-এ যায়) */
    public function bulkMenu(): array
    {
        $canExport = \App\Support\Permissions::can('orders', 'export');

        return array_values(array_filter([
            ['bulkStatus', 'Change status', 'heroicon-o-arrow-path'],
            ['bulk_pathao', 'Send to Pathao', 'heroicon-o-truck'],
            ['bulk_steadfast', 'Send to Steadfast', 'heroicon-o-truck'],
            ...(\App\Support\Modules::enabled('more_couriers') ? [
                ['bulk_redx', 'Send to RedX', 'heroicon-o-truck'],
                ['bulk_paperfly', 'Send to Paperfly', 'heroicon-o-truck'],
                ['bulk_ecourier', 'Send to eCourier', 'heroicon-o-truck'],
            ] : []),
            ['printInvoices', 'Print invoices', 'heroicon-o-printer'],
            ['assignMe', 'Assign to me', 'heroicon-o-user'],
            $canExport ? ['exportCsv', 'Export selected (CSV)', 'heroicon-o-arrow-down-tray'] : null,
        ]));
    }

    protected function getHeaderActions(): array
    {
        return []; // হেডার view-এ (Create Order · Bulk Action · Export — স্যাম্পলের ক্রমে)
    }

    /** Export: ফিল্টার/ট্যাব/সার্চ অনুযায়ী সব অর্ডার (শুধু ম্যানেজার/সুপার অ্যাডমিন — কাস্টমারের ফোন থাকে) */
    public function exportCsvAction(): Actions\Action
    {
        return Actions\Action::make('exportCsv')->label('Export')
            ->visible(fn () => \App\Support\Permissions::can('orders', 'export'))
            ->action(fn () => app(OrderCsvExporter::class)
                ->download($this->getFilteredTableQuery(), 'orders-'.now()->format('Ymd-His').'.csv'));
    }
}
