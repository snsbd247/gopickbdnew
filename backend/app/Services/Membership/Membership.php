<?php

namespace App\Services\Membership;

use App\Models\Customer;
use App\Models\MemberTier;
use App\Models\Order;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Phone;
use App\Sync\Node;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * মেম্বারশিপ (মডিউল membership, plan.md §১৪.ঠ-১৩)।
 *
 * ধাপ = গত X দিনের কেনাকাটা (ফেরত বাদ)। ছাড় শুধু দোকানের বিক্রিতে (POS আর Sales), আর শুধু সাধারণ দামের লাইনে:
 * ডিলার, গ্রুপ বা অফারের দামে নয়; কুপন দিলে মেম্বারের ছাড় বসে না; ছাড় পেলে সেই বিলে cashback নেই (একই সুবিধা দুবার নয়)।
 */
class Membership
{
    public const PERIOD = 'membership.period_days'; // 0 = শুরু থেকে সব কেনাকাটা

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled('membership');
    }

    public function periodDays(): int
    {
        return max(0, min(3650, (int) $this->settings->get(self::PERIOD, 365)));
    }

    /** বিক্রির সময় কত % ছাড় (মেম্বার না হলে null) */
    public static function tierFor(?string $phone): ?MemberTier
    {
        $p = self::on() ? Phone::normalize((string) $phone) : null;
        $id = $p ? Customer::where('phone', $p)->whereNotNull('member_no')->value('member_tier_id') : null;

        return $id ? MemberTier::find($id) : null;
    }

    /** কার্ডের কোড (স্ক্যান) → কাস্টমার */
    public static function byCard(string $code): ?Customer
    {
        return self::on() && preg_match('/^M\d{8}$/i', trim($code)) ? Customer::where('member_no', strtoupper(trim($code)))->first() : null;
    }

    public function join(Customer $c): Customer
    {
        if (! self::on()) {
            throw new RuntimeException('Membership is turned off.');
        }
        if (Node::isLocal()) {
            throw new RuntimeException('New members are added on the main site.');
        }
        if ($c->phone === \App\Services\Pos\PosService::WALK_IN_PHONE || ! Phone::normalize((string) $c->phone)) {
            throw new RuntimeException('A member needs a mobile number.');
        }
        if (! $c->member_no) {
            do {
                $no = 'M'.random_int(10000000, 99999999);
            } while (Customer::where('member_no', $no)->exists());
            $c->forceFill(['member_no' => $no, 'member_since' => today()->toDateString()])->save();
        }

        return $this->refresh($c);
    }

    public function leave(Customer $c): void
    {
        $c->forceFill(['member_no' => null, 'member_tier_id' => null, 'member_tier_fixed' => false, 'member_since' => null])->save();
    }

    /** ধাপ হাতে বসানো; null = আবার কেনাকাটা অনুযায়ী */
    public function fix(Customer $c, ?int $tierId): Customer
    {
        if ($tierId) {
            $c->forceFill(['member_tier_id' => MemberTier::findOrFail($tierId)->id, 'member_tier_fixed' => true])->save();

            return $c;
        }
        $c->forceFill(['member_tier_fixed' => false])->save();

        return $this->refresh($c);
    }

    public function spent(Customer $c): float
    {
        return round((float) ($this->spending()->where('orders.customer_id', $c->id)->first()?->spent ?? 0), 2);
    }

    /** কাস্টমার ধরে মেয়াদের ভেতরের কেনাকাটা: ডেলিভারি হওয়া অর্ডার − ফেরত মালের দাম */
    private function spending()
    {
        $days = $this->periodDays();
        // টাকায় ফেরত দিলেও মাল ফেরত, তাই returnCreditSql নয়, পুরো ফেরত মালের দাম
        $back = DB::table('return_requests as rr')->join('return_items as ri', 'ri.return_request_id', '=', 'rr.id')->whereIn('rr.status', ['received', 'completed'])
            ->groupBy('rr.order_id')->selectRaw('rr.order_id, sum(ri.qty * ri.unit_price) v');

        return DB::table('orders')->leftJoinSub($back, 'b', 'b.order_id', '=', 'orders.id')->whereNull('orders.deleted_at')->whereNull('orders.service_kind')
            ->where('orders.status', Order::DELIVERED)->when($days > 0, fn ($q) => $q->where('orders.created_at', '>=', today()->subDays($days)))
            ->groupBy('orders.customer_id')->selectRaw('orders.customer_id, sum(greatest(0, orders.total - orders.delivery_charge - coalesce(b.v, 0))) spent');
    }

    private function pick(float $spent): ?int
    {
        return MemberTier::where('min_spent', '<=', $spent)->orderByDesc('min_spent')->orderByDesc('id')->value('id');
    }

    /** একজনের ধাপ আবার হিসাব (বিক্রির পরে) */
    public function refresh(Customer $c): Customer
    {
        if (! Node::isLocal() && $c->member_no && ! $c->member_tier_fixed && ($id = $this->pick($this->spent($c))) !== $c->member_tier_id) {
            $c->forceFill(['member_tier_id' => $id])->save();
        }

        return $c;
    }

    /** সবার ধাপ (রোজ রাতে; সীমা বা মেয়াদ বদলালেও) */
    public function refreshAll(): int
    {
        if (! self::on() || Node::isLocal()) {
            return 0;
        }
        $n = 0;
        Customer::whereNotNull('member_no')->where('member_tier_fixed', false)->select('id', 'member_no', 'member_tier_id', 'member_tier_fixed')->chunkById(500, function ($list) use (&$n) {
            $spent = $this->spending()->whereIn('orders.customer_id', $list->modelKeys())->pluck('spent', 'customer_id');
            foreach ($list as $c) {
                $id = $this->pick((float) ($spent[$c->id] ?? 0));
                if ($id !== $c->member_tier_id) {
                    $c->forceFill(['member_tier_id' => $id])->save();
                    $n++;
                }
            }
        });

        return $n;
    }

    /** পরের ধাপ আর কত টাকা বাকি @return array{0: MemberTier, 1: float}|null */
    public function next(Customer $c): ?array
    {
        $spent = $this->spent($c);
        $t = MemberTier::where('min_spent', '>', $spent)->orderBy('min_spent')->first();

        return $t ? [$t, round($t->min_spent - $spent, 2)] : null;
    }
}
