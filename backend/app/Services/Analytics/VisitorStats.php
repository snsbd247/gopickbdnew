<?php

namespace App\Services\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Visitors পেজের হিসাব */
class VisitorStats
{
    private CarbonImmutable $from;
    private CarbonImmutable $to;

    public function __construct(int $days = 30)
    {
        $this->to = CarbonImmutable::now()->endOfDay();
        $this->from = $this->to->subDays(max(1, $days) - 1)->startOfDay();
    }

    private function q()
    {
        return DB::table('page_views')->whereBetween('created_at', [$this->from, $this->to]);
    }

    public function summary(): array
    {
        $r = $this->q()->selectRaw('count(*) as views, count(distinct visitor_id) as visitors, count(distinct session_id) as sessions')->first();
        $today = DB::table('page_views')->where('created_at', '>=', now()->startOfDay())
            ->selectRaw('count(*) as views, count(distinct visitor_id) as visitors')->first();
        $online = DB::table('page_views')->where('created_at', '>=', now()->subMinutes(5))->distinct()->count('visitor_id');
        // অর্ডারে কনভার্শন: ওয়েবসাইট + ল্যান্ডিং অর্ডার ÷ সেশন
        $orders = DB::table('orders')->whereBetween('created_at', [$this->from, $this->to])
            ->whereIn('source', ['website', 'landing_page'])->count();

        return [
            'views' => (int) $r->views, 'visitors' => (int) $r->visitors, 'sessions' => (int) $r->sessions,
            'today_views' => (int) $today->views, 'today_visitors' => (int) $today->visitors, 'online' => $online,
            'pages_per_session' => $r->sessions ? round($r->views / $r->sessions, 1) : 0,
            'conversion' => $r->sessions ? round($orders / $r->sessions * 100, 2) : null,
        ];
    }

    /** @return Collection<int, array{date:string, visitors:int, views:int}> */
    public function daily(): Collection
    {
        $rows = $this->q()->selectRaw('date(created_at) as d, count(distinct visitor_id) as visitors, count(*) as views')
            ->groupBy('d')->get()->keyBy(fn ($r) => (string) $r->d);
        $out = collect();
        for ($d = $this->from; $d <= $this->to; $d = $d->addDay()) {
            $r = $rows->get($d->toDateString());
            $out->push(['date' => $d->toDateString(), 'visitors' => (int) ($r->visitors ?? 0), 'views' => (int) ($r->views ?? 0)]);
        }

        return $out;
    }

    public function bySource(): Collection
    {
        // সেশনের প্রথম পেজের সোর্স (একই সেশনের পরের পেজ "direct" ধরা হয় না)
        $first = DB::table('page_views as p')
            ->joinSub($this->q()->selectRaw('session_id, min(id) as first_id')->groupBy('session_id'), 'f', 'f.first_id', '=', 'p.id')
            ->selectRaw('p.source, count(*) as sessions')->groupBy('p.source')->orderByDesc('sessions')->get();

        return $first->map(fn ($r) => ['source' => $r->source, 'sessions' => (int) $r->sessions]);
    }

    public function byDevice(): Collection
    {
        return $this->q()->selectRaw('device, count(distinct visitor_id) as visitors')->groupBy('device')->orderByDesc('visitors')->get()
            ->map(fn ($r) => ['device' => $r->device, 'visitors' => (int) $r->visitors]);
    }

    public function topPages(int $limit = 10): Collection
    {
        return $this->q()->selectRaw('path, page_type, count(*) as views, count(distinct visitor_id) as visitors')
            ->groupBy('path', 'page_type')->orderByDesc('views')->limit($limit)->get()
            ->map(fn ($r) => ['path' => $r->path, 'type' => $r->page_type, 'views' => (int) $r->views, 'visitors' => (int) $r->visitors]);
    }

    public function byPageType(): Collection
    {
        return $this->q()->selectRaw('page_type, count(*) as views')->groupBy('page_type')->orderByDesc('views')->get()
            ->map(fn ($r) => ['type' => $r->page_type, 'views' => (int) $r->views]);
    }

    /** সবচেয়ে বেশি দেখা IP */
    public function topIps(int $limit = 10): Collection
    {
        return $this->q()->whereNotNull('ip')
            ->selectRaw('ip, count(*) as views, count(distinct session_id) as visits, min(created_at) as first_seen, max(created_at) as last_seen, max(device) as device')
            ->groupBy('ip')->orderByDesc('views')->limit($limit)->get()
            ->map(fn ($r) => ['ip' => $r->ip, 'views' => (int) $r->views, 'visits' => (int) $r->visits, 'first' => $r->first_seen, 'last' => $r->last_seen, 'device' => $r->device]);
    }
}
