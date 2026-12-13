<?php

namespace App\Filament\Pages;

use App\Models\DamageRecord;
use App\Models\ReturnRequest;
use App\Support\Modules;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/** রিটার্ন আর ড্যামেজের রিপোর্ট (ফেজ ১২): পণ্য অনুযায়ী রিটার্নের হার, কারণ, কুরিয়ার, ড্যামেজের ক্ষতি */
class ReturnsReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-pie';
    protected static ?string $title = 'Returns & damage report';
    protected static ?string $slug = 'returns/report';
    protected static string $view = 'filament.pages.returns-report';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public int $days = 90;

    public static function canAccess(): bool
    {
        return Modules::enabled('returns') && \App\Support\Permissions::canOpen(static::class);
    }

    public function from(): string
    {
        return now()->subDays(max(1, $this->days) - 1)->startOfDay()->toDateTimeString();
    }

    public function byProduct()
    {
        $from = $this->from();
        $sold = \App\Support\Branches::apply(DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id'), 'o.branch_id')
            ->whereIn('o.status', ['delivered', 'partial_delivered', 'returned'])->where('o.created_at', '>=', $from)
            ->groupBy('i.product_id')->selectRaw('i.product_id, sum(i.qty) sold, max(i.product_name) name')->get()->keyBy('product_id');
        $ret = DB::table('return_items as ri')->join('return_requests as r', 'r.id', '=', 'ri.return_request_id')
            ->whereNotIn('r.status', ['rejected', 'cancelled'])->where('r.created_at', '>=', $from)
            ->groupBy('ri.product_id')->selectRaw('ri.product_id, sum(ri.qty) returned, max(ri.product_name) name')->get();

        return $ret->map(fn ($r) => (object) [
            'name' => $sold[$r->product_id]->name ?? $r->name, 'returned' => (int) $r->returned,
            'sold' => (int) ($sold[$r->product_id]->sold ?? 0),
            'rate' => ($s = (int) ($sold[$r->product_id]->sold ?? 0)) > 0 ? round($r->returned / $s * 100, 1) : null,
        ])->sortByDesc('returned')->take(20)->values();
    }

    public function byReason()
    {
        return ReturnRequest::where('created_at', '>=', $this->from())->whereNotIn('status', ['rejected', 'cancelled'])
            ->groupBy('reason')->selectRaw('reason, count(*) c')->orderByDesc('c')->get();
    }

    public function byCourier()
    {
        $from = $this->from();
        $shipped = DB::table('shipments')->where('created_at', '>=', $from)->groupBy('courier')->selectRaw('courier, count(*) c')->pluck('c', 'courier');
        $rto = DB::table('return_requests as r')->join('shipments as s', 's.order_id', '=', 'r.order_id')
            ->where('r.type', 'courier_rto')->where('r.created_at', '>=', $from)->groupBy('s.courier')->selectRaw('s.courier, count(distinct r.id) c')->pluck('c', 'courier');

        return collect($shipped)->map(fn ($c, $courier) => (object) ['courier' => ucfirst($courier), 'shipped' => $c, 'rto' => (int) ($rto[$courier] ?? 0),
            'rate' => $c ? round(($rto[$courier] ?? 0) / $c * 100, 1) : 0])->sortByDesc('rate')->values();
    }

    public function damage()
    {
        return DamageRecord::where('created_at', '>=', $this->from())->get()->groupBy('reason')
            ->map(fn ($g, $reason) => (object) ['reason' => DamageRecord::REASONS[$reason] ?? $reason, 'qty' => $g->sum('qty'), 'loss' => $g->sum(fn ($d) => $d->loss())])
            ->sortByDesc('loss')->values();
    }
}
