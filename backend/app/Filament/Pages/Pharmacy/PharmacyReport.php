<?php

namespace App\Filament\Pages\Pharmacy;

use App\Models\DamageRecord;
use App\Models\Medicine;
use App\Models\Order;
use App\Services\Pharmacy\Pharmacy;
use App\Support\Permissions;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

/** জেনেরিক, কোম্পানি বা ওষুধ ধরে বিক্রি-লাভ; আর মেয়াদে লোকসান */
class PharmacyReport extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $title = 'Pharmacy report';
    protected static ?string $slug = 'pharmacy/report';
    protected static string $view = 'filament.pharmacy.report';
    protected static bool $shouldRegisterNavigation = false;

    public const BY = ['generic' => 'Generics', 'company' => 'Companies', 'medicine' => 'Medicines', 'expiry' => 'Expiry loss'];

    public const TOP = 200;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url]
    public string $by = 'generic';

    public static function canAccess(): bool
    {
        return Pharmacy::on() && Permissions::canOpen(static::class);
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
        $this->by = isset(self::BY[$this->by]) ? $this->by : 'generic';
    }

    /** @return array{0: array, 1: Collection} মোট, সারি */
    public function data(): array
    {
        $days = [Carbon::parse($this->from)->startOfDay(), Carbon::parse($this->to)->endOfDay()];
        // বিলের ছাড় লাইনের দামের অনুপাতে ভাগ; অনলাইন অর্ডার ডেলিভারি হলে তবেই বিক্রি
        $base = DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')->join('medicines as m', 'm.product_id', '=', 'i.product_id')
            ->where('o.status', Order::DELIVERED)->whereBetween('o.created_at', $days);
        $net = 'i.line_total * (1 - least(1, coalesce(o.discount, 0) / nullif(o.subtotal, 0)))';
        $sum = "sum(i.qty) qty, sum(coalesce({$net}, i.line_total)) sale, sum(i.qty * coalesce(i.unit_cost, 0)) cost";
        $loss = DamageRecord::query()->whereIn('product_id', Medicine::select('product_id'))->where('reason', 'expired')->whereBetween('created_at', $days);
        $t = (clone $base)->selectRaw($sum)->first();
        $lost = (clone $loss)->get();
        $total = ['sale' => (float) $t->sale, 'cost' => (float) $t->cost, 'profit' => (float) $t->sale - (float) $t->cost, 'expired' => $lost->sum(fn ($d) => $d->value()), 'back' => (float) $lost->sum('recovered')];
        if ($this->by === 'expiry') {
            $med = Medicine::whereIn('product_id', $lost->pluck('product_id')->unique())->get()->keyBy('product_id');

            return [$total, $lost->groupBy(fn ($d) => $med->get($d->product_id)?->company ?? '')->map(fn ($g, $c) => ['name' => $c ?: 'No company written', 'n' => $g->count(), 'value' => $g->sum(fn ($d) => $d->value()),
                'back' => (float) $g->sum('recovered'), 'wait' => $g->where('status', 'to_supplier')->sum(fn ($d) => $d->value())])->sortByDesc('value')->values()];
        }
        $q = clone $base;
        match ($this->by) {
            'medicine' => $q->groupBy('i.product_id')->selectRaw('max(i.product_name) name, max(m.generic) sub, '.$sum),
            default => $q->groupBy('m.'.$this->by)->selectRaw("m.{$this->by} name, count(distinct i.product_id) items, ".$sum),
        };

        return [$total, $q->orderByRaw('sale desc')->limit(self::TOP)->get()->map(fn ($r) => ['name' => $r->name ?: ($this->by === 'company' ? 'No company written' : '—'), 'sub' => $r->sub ?? (isset($r->items) ? $r->items.($r->items == 1 ? ' medicine' : ' medicines') : null),
            'qty' => (float) $r->qty, 'sale' => (float) $r->sale, 'cost' => (float) $r->cost, 'profit' => $r->sale - $r->cost])];
    }
}
