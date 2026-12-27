<?php

namespace App\Filament\Pages\Garage;

use App\Models\Order;
use App\Models\RepairJob;
use App\Models\Vehicle;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/** গ্যারেজের আয়-লাভ: গাড়ি, মিস্ত্রি আর কাজ ধরে (বিল হওয়ার তারিখে; ছাড় কার্ডের ওপর) */
class GarageReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $title = 'Garage report';
    protected static ?string $slug = 'garage/report';
    protected static string $view = 'filament.garage.report';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $by = 'vehicle';

    public const BY = ['vehicle' => 'Vehicles', 'mechanic' => 'Mechanics', 'work' => 'Work'];

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->fix();
    }

    public function updated(): void
    {
        $this->fix();
    }

    private function fix(): void
    {
        $ok = fn (string $d) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
        $this->from = $ok($this->from) ? $this->from : now()->startOfMonth()->toDateString();
        $this->to = $ok($this->to) && $this->to >= $this->from ? $this->to : max($this->from, now()->toDateString());
        $this->by = isset(self::BY[$this->by]) ? $this->by : 'vehicle';
    }

    private function jobs()
    {
        return DB::table('repair_jobs as j')->join('garage_cards as c', 'c.repair_job_id', '=', 'j.id')->where('j.status', RepairJob::DELIVERED)
            ->whereBetween('j.closed_at', [Carbon::parse($this->from)->startOfDay(), Carbon::parse($this->to)->endOfDay()])
            ->where(fn ($q) => $q->whereNull('j.order_id')->orWhereNotIn('j.order_id', DB::table('orders')->select('id')->whereIn('status', [Order::CANCELLED, Order::RETURNED])));
    }

    /** কার্ড ধরে: মজুরি, পার্টস, পার্টসের খরচ, বাইরের খরচ, ছাড় */
    private function perJob(): Collection
    {
        $works = DB::table('garage_works')->selectRaw('repair_job_id, sum(price) labour, sum(coalesce(outside_cost, 0)) outside')->groupBy('repair_job_id');
        $parts = DB::table('repair_parts')->selectRaw('repair_job_id, sum(round(qty * unit_price, 2)) parts, sum(round(qty * coalesce(unit_cost, 0), 2)) cost')->groupBy('repair_job_id');

        return $this->jobs()->leftJoinSub($works, 'w', 'w.repair_job_id', '=', 'j.id')->leftJoinSub($parts, 'p', 'p.repair_job_id', '=', 'j.id')->leftJoin('orders as o', 'o.id', '=', 'j.order_id')
            ->selectRaw('j.id, c.vehicle_id, c.comeback_of, coalesce(w.labour, 0) labour, coalesce(w.outside, 0) outside, coalesce(p.parts, 0) parts, coalesce(p.cost, 0) cost, coalesce(o.discount, 0) discount')->get();
    }

    private static function sums(Collection $rows): array
    {
        $s = fn (string $k) => round((float) $rows->sum($k), 2);

        return ['n' => $rows->count(), 'labour' => $s('labour'), 'parts' => $s('parts'), 'discount' => $s('discount'), 'income' => round($s('labour') + $s('parts') - $s('discount'), 2),
            'cost' => round($s('cost') + $s('outside'), 2), 'profit' => round($s('labour') + $s('parts') - $s('discount') - $s('cost') - $s('outside'), 2)];
    }

    public function data(): array
    {
        $jobs = $this->perJob();
        $total = self::sums($jobs) + ['comeback' => $jobs->whereNotNull('comeback_of')->count()];
        if ($this->by === 'vehicle') {
            $v = Vehicle::whereIn('id', $jobs->pluck('vehicle_id')->unique())->get()->keyBy('id');

            return [$total, $jobs->groupBy('vehicle_id')->map(fn ($r, $id) => ['name' => $v[$id]->plate ?? '—', 'sub' => $v[$id]?->title(), 'id' => $id] + self::sums($r))->sortByDesc('profit')->take(200)->values()];
        }
        $w = $this->jobs()->join('garage_works as w', 'w.repair_job_id', '=', 'j.id');
        if ($this->by === 'mechanic') {
            // ফেরত আসা (comeback) = যে কার্ডে কাজ করেছিলেন সেটার জন্য পরে কেউ ফেরত এসেছে
            $rows = $w->leftJoin('users as u', 'u.id', '=', 'w.mechanic_id')->groupBy('w.mechanic_id', 'u.name', DB::raw('w.supplier_id is not null'))
                ->selectRaw('u.name, w.supplier_id is not null outside, count(*) works, count(distinct j.id) n, sum(w.price) labour, sum(round(w.price * coalesce(w.commission_percent, 0) / 100, 2)) commission, sum(coalesce(w.outside_cost, 0)) outside_cost,
                    count(distinct case when exists (select 1 from garage_cards b where b.comeback_of = j.id) then j.id end) back')->get();

            return [$total, $rows->map(fn ($r) => ['name' => $r->outside ? 'Outside workshops' : ($r->name ?? 'No mechanic'), 'works' => (int) $r->works, 'n' => (int) $r->n, 'labour' => (float) $r->labour, 'commission' => (float) $r->commission,
                'outside' => (float) $r->outside_cost, 'back' => (int) $r->back])->sortByDesc('labour')->values()];
        }
        $rows = $w->groupBy('w.name')->selectRaw('w.name, count(*) works, sum(w.price) labour, sum(coalesce(w.outside_cost, 0)) outside_cost, avg(case when w.started_at is not null and w.done_at is not null then timestampdiff(minute, w.started_at, w.done_at) end) mins')->get();

        return [$total, $rows->map(fn ($r) => ['name' => $r->name, 'works' => (int) $r->works, 'labour' => (float) $r->labour, 'outside' => (float) $r->outside_cost, 'profit' => round($r->labour - $r->outside_cost, 2), 'mins' => $r->mins === null ? null : (int) $r->mins])
            ->sortByDesc('labour')->take(200)->values()];
    }
}
