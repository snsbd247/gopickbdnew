<?php

namespace App\Filament\Resources\OrderCancellationResource\Pages;

use App\Filament\Resources\OrderCancellationResource;
use App\Filament\Support\NrListPage;
use App\Models\OrderCancellation;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন */
class ListOrderCancellations extends ListRecords
{
    use NrListPage;

    protected static string $resource = OrderCancellationResource::class;

    /** পেজ খুললে সব নতুন বাতিল "দেখা হয়েছে" — মেন্যুর লাল ব্যাজ চলে যায় (যোগাযোগের হিসাব আলাদা: Not contacted কার্ড) */
    public function mount(): void
    {
        parent::mount();
        OrderCancellation::whereNull('seen_at')->update(['seen_at' => now()]);
    }

    public function nrMeta(): array
    {
        return ['title' => 'Cancellations', 'subtitle' => 'Orders cancelled by customers, with reasons and follow-up calls / SMS', 'icon' => 'heroicon-o-x-circle', 'unit' => 'cancellations', 'search' => 'Search by order no, name or phone...'];
    }

    public function nrCards(): array
    {
        $c = OrderCancellation::selectRaw('follow_up, COUNT(*) n')->groupBy('follow_up')->pluck('n', 'follow_up');

        return [
            ['Total', (int) $c->sum(), 'pink', 'heroicon-o-x-circle', null],
            ['Today', OrderCancellation::whereDate('created_at', today())->count(), 'amber', 'heroicon-o-calendar', 'today'],
            ['Not contacted', (int) ($c['new'] ?? 0), 'red', 'heroicon-o-bell-alert', 'new'],
            ['Contacted', (int) ($c['contacted'] ?? 0), 'blue', 'heroicon-o-phone', 'contacted'],
            ['Ordered again', (int) ($c['recovered'] ?? 0), 'green', 'heroicon-o-arrow-path', 'recovered'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'today' ? $q->whereDate('order_cancellations.created_at', today()) : $q->where('follow_up', $card);
    }

    public function nrFilters(): array
    {
        return [
            'follow_up' => ['All follow-up', OrderCancellation::FOLLOW_UP],
            'reason' => ['All reasons', collect(OrderCancellation::REASONS)->mapWithKeys(fn ($r) => [$r => __('cancel.reasons.'.$r, [], 'en')])->all()],
            'channel' => ['Guest & account', ['guest' => 'Guest', 'account' => 'Account']],
            'date' => ['Any time', ['today' => 'Today', 'yesterday' => 'Yesterday', '7d' => 'Last 7 days', '30d' => 'Last 30 days', 'month' => 'This month', 'last_month' => 'Last month']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('follow_up'), fn ($q, $v) => $q->where('follow_up', $v))
            ->when($this->fv('reason'), fn ($q, $v) => $q->where('reason', $v))
            ->when($this->fv('channel'), fn ($q, $v) => $q->where('channel', $v));
        $col = 'order_cancellations.created_at';
        match ($this->fv('date')) {
            'today' => $q->whereDate($col, today()),
            'yesterday' => $q->whereDate($col, today()->subDay()),
            '7d' => $q->where($col, '>=', now()->subDays(7)),
            '30d' => $q->where($col, '>=', now()->subDays(30)),
            'month' => $q->where($col, '>=', now()->startOfMonth()),
            'last_month' => $q->whereBetween($col, [now()->subMonthNoOverflow()->startOfMonth(), now()->startOfMonth()]),
            default => null,
        };

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['order'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->whereHas('order', fn ($o) => $o->where(fn ($w) => $w->where('order_no', 'like', $like)->orWhere('name', 'like', $like)->orWhere('phone', 'like', $like)));
    }
}
