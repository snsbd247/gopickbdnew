<?php

namespace App\Filament\Pages\Pos;

use App\Filament\Support\PosAccess;
use App\Models\Order;
use App\Models\OrderPayment;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/** POS রিপোর্ট: পদ্ধতি/ক্যাশিয়ার/কাউন্টার অনুযায়ী বিক্রি, সবচেয়ে বেশি বিক্রি, দোকান বনাম অনলাইন */
class PosReport extends Page
{
    use PosAccess;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $title = 'POS report';
    protected static ?string $slug = 'pos/report';
    protected static string $view = 'filament.pages.pos-report';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public function mount(): void
    {
        $this->from ??= now()->startOfMonth()->toDateString();
        $this->to ??= now()->toDateString();
    }

    public function preset(string $p): void
    {
        [$f, $t] = match ($p) {
            'today' => [now(), now()],
            'yesterday' => [now()->subDay(), now()->subDay()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            default => [now()->startOfMonth(), now()],
        };
        $this->from = $f->toDateString();
        $this->to = $t->toDateString();
    }

    public function data(): array
    {
        $range = [\Carbon\Carbon::parse($this->from)->startOfDay(), \Carbon\Carbon::parse($this->to)->endOfDay()];
        $pos = Order::where('orders.source', Order::SOURCE_POS)->whereBetween('orders.created_at', $range)->where('orders.status', '!=', Order::CANCELLED);
        $online = Order::whereNotIn('source', Order::COUNTER_SOURCES)->whereBetween('created_at', $range)->whereIn('status', [Order::DELIVERED, Order::PARTIAL_DELIVERED]);
        $pays = OrderPayment::whereBetween('created_at', $range)->whereHas('order', fn ($q) => $q->where('source', Order::SOURCE_POS));

        return [
            'count' => (clone $pos)->count(),
            'sales' => (float) (clone $pos)->sum('orders.total'),
            'discount' => (float) (clone $pos)->sum('orders.discount'),
            'due' => (float) (clone $pos)->whereIn('orders.payment_status', ['unpaid', 'partial'])->get()->sum(fn (Order $o) => $o->posDue()),
            'online' => ['count' => (clone $online)->count(), 'sales' => (float) (clone $online)->sum('total')],
            'methods' => (clone $pays)->selectRaw('method, sum(amount) as total, count(*) as n')->groupBy('method')->orderByDesc('total')->get(),
            'cashiers' => (clone $pos)->join('users', 'users.id', '=', 'orders.created_by')
                ->selectRaw('users.name, count(*) as n, sum(orders.total) as total')->groupBy('users.id', 'users.name')->orderByDesc('total')->get(),
            'counters' => (clone $pos)->join('pos_sessions', 'pos_sessions.id', '=', 'orders.pos_session_id')->join('pos_terminals', 'pos_terminals.id', '=', 'pos_sessions.pos_terminal_id')
                ->selectRaw('pos_terminals.name, count(*) as n, sum(orders.total) as total')->groupBy('pos_terminals.id', 'pos_terminals.name')->orderByDesc('total')->get(),
            'top' => \App\Support\Branches::apply(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id'), 'orders.branch_id')
                ->where('orders.source', Order::SOURCE_POS)->whereBetween('orders.created_at', $range)->where('orders.status', '!=', Order::CANCELLED)->whereNull('orders.deleted_at')
                ->selectRaw('order_items.product_name, order_items.variant_label, sum(order_items.qty) as qty, sum(order_items.line_total) as total')
                ->groupBy('order_items.product_name', 'order_items.variant_label')->orderByDesc('qty')->limit(15)->get(),
        ];
    }
}
