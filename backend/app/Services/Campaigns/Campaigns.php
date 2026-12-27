<?php

namespace App\Services\Campaigns;

use App\Jobs\SendCampaignSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\SmsCampaign;
use App\Models\SmsCampaignPerson;
use App\Models\SmsOptOut;
use App\Models\User;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use App\Support\Brand;
use App\Support\Modules;
use App\Sync\Node;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * SMS ক্যাম্পেইন (মডিউল sms_campaigns, plan.md §১৪.ঠ-১১)।
 *
 * পাঠানো শুরুর সময় কাস্টমারের তালিকা জমে যায় (sms_campaign_people), তারপর প্রতি মিনিটে অল্প কয়টা `low` queue-তে।
 * worker আগে default queue (OTP, অর্ডারের SMS) শেষ করে, তাই ক্যাম্পেইনের জন্য কারো কোড আটকায় না।
 * রাতে কখনো যায় না: সময়ের বাইরে পড়লে পরদিন সকালে নিজে থেকে আবার চলে।
 */
class Campaigns
{
    public const PRICE = 'sms_campaigns.price';      // একটা SMS-এর দাম (টাকা), খরচ দেখানোর জন্য
    public const FROM = 'sms_campaigns.from_hour';
    public const TO = 'sms_campaigns.to_hour';

    public const MAX_PEOPLE = 20000;
    public const PER_MINUTE = 40;
    public const RESULT_DAYS = 7;
    public const FAIL_STOP = 10; // পরপর এতগুলো না গেলে নিজে থেমে যায় (ব্যালান্স শেষ, ভুল সেটিং)

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled('sms_campaigns');
    }

    public function price(): float
    {
        return max(0, (float) $this->settings->get(self::PRICE, 0));
    }

    /** @return array{0:int,1:int} সেটিং যা-ই থাকুক, সকাল ৮টার আগে বা রাত ৯টার পরে নয় */
    public function hours(): array
    {
        $a = max(8, min(20, (int) $this->settings->get(self::FROM, 9)));

        return [$a, max($a + 1, min(21, (int) $this->settings->get(self::TO, 20)))];
    }

    public function inHours(?Carbon $t = null): bool
    {
        [$a, $b] = $this->hours();
        $h = ($t ?? now())->copy()->timezone('Asia/Dhaka')->hour;

        return $h >= $a && $h < $b;
    }

    // ---------------------------------------------------------------- কারা পাবে

    /** @param array $f bought_within, not_bought_for, min_spent, max_spent, min_orders, area, group_id, tier_id */
    public function audience(array $f): Builder
    {
        $n = fn (string $k) => is_numeric($f[$k] ?? null) && (float) $f[$k] > 0 ? (float) $f[$k] : null;
        $bought = fn (?int $days) => fn ($q) => $q->from('orders')->whereColumn('orders.customer_id', 'customers.id')->whereNull('orders.deleted_at')->where('orders.status', '!=', Order::CANCELLED)
            ->when($days, fn ($w) => $w->where('orders.created_at', '>=', today()->subDays($days)));

        return Customer::query()->where('customers.is_blocked', false)->where('customers.phone', '!=', PosService::WALK_IN_PHONE)->whereRaw("customers.phone regexp '^01[3-9][0-9]{8}$'")
            ->whereNotExists(fn ($q) => $q->from('sms_opt_outs')->whereColumn('sms_opt_outs.phone', 'customers.phone'))
            ->whereNotExists(fn ($q) => $q->from('demo_records')->where('record_type', (new Customer)->getMorphClass())->whereColumn('record_id', 'customers.id'))
            ->when($n('bought_within'), fn ($q, $d) => $q->whereExists($bought((int) $d)))
            // "আগে কিনেছিল, এখন আসে না": অন্তত একবার কিনেছে
            ->when($n('not_bought_for'), fn ($q, $d) => $q->whereExists($bought(null))->whereNotExists($bought((int) $d)))
            ->when($n('min_spent'), fn ($q, $v) => $q->where('customers.total_spent', '>=', $v))
            ->when($n('max_spent'), fn ($q, $v) => $q->where('customers.total_spent', '<=', $v))
            ->when($n('min_orders'), fn ($q, $v) => $q->where('customers.delivered_orders', '>=', (int) $v))
            ->when($n('group_id'), fn ($q, $v) => $q->where('customers.customer_group_id', (int) $v))
            ->when($n('tier_id'), fn ($q, $v) => $q->where('customers.member_tier_id', (int) $v))
            ->when(filled($f['area'] ?? null), function ($q) use ($f) {
                $like = '%'.addcslashes(trim((string) $f['area']), '%_\\').'%';
                $q->where(fn ($w) => $w->where('customers.address', 'like', $like)
                    ->orWhereExists(fn ($o) => $o->from('orders')->whereColumn('orders.customer_id', 'customers.id')->whereNull('orders.deleted_at')->where('orders.address', 'like', $like)));
            });
    }

    /** শর্তগুলো এক লাইনে (দেখানোর জন্য) @return array<int, string> */
    public static function describe(array $f): array
    {
        $m = fn ($v) => 'Tk '.number_format((float) $v);

        return array_values(array_filter([
            ! empty($f['bought_within']) ? 'Bought in the last '.(int) $f['bought_within'].' days' : null,
            ! empty($f['not_bought_for']) ? 'Not bought for '.(int) $f['not_bought_for'].' days' : null,
            ! empty($f['min_spent']) ? 'Bought '.$m($f['min_spent']).' or more in all' : null,
            ! empty($f['max_spent']) ? 'Bought '.$m($f['max_spent']).' or less in all' : null,
            ! empty($f['min_orders']) ? (int) $f['min_orders'].' orders or more' : null,
            filled($f['area'] ?? null) ? 'Address has "'.$f['area'].'"' : null,
            ! empty($f['group_id']) ? 'Group: '.(\App\Models\CustomerGroup::whereKey($f['group_id'])->value('name') ?? '—') : null,
            ! empty($f['tier_id']) ? 'Member tier: '.(\App\Models\MemberTier::whereKey($f['tier_id'])->value('name') ?? '—') : null,
        ]));
    }

    // ---------------------------------------------------------------- লেখা

    public function render(string $message, ?string $name, ?string $code): string
    {
        $phone = (string) $this->settings->get('general.phone');
        $text = strtr($message, ['{name}' => trim((string) $name) ?: 'Customer', '{shop}' => Brand::name(), '{phone}' => $phone, '{stop}' => url('/stop/'.($code ?? 'XXXXXXXX'))]);

        return SmsManager::isPlain(SmsManager::plain($text)) ? SmsManager::plain($text) : trim($text);
    }

    /** পাঠানোর আগের আন্দাজ @return array{people:int, parts:int, total:int, cost:float, text:string} */
    public function estimate(string $message, array $filters): array
    {
        $people = $this->audience($filters)->count();
        $text = $this->render($message, 'Rahim Uddin', null);
        $parts = SmsManager::parts($text);

        return ['people' => $people, 'parts' => $parts, 'total' => $people * $parts, 'cost' => round($people * $parts * $this->price(), 2), 'text' => $text];
    }

    // ---------------------------------------------------------------- চালানো

    public function start(SmsCampaign $c, ?Carbon $at, User $by): SmsCampaign
    {
        if (Node::isLocal()) {
            throw new RuntimeException('Campaigns are sent from the main site.');
        }
        if (! app(SmsManager::class)->ready()) {
            throw new RuntimeException('SMS is not set up yet. Fill in SMS settings first.');
        }

        return DB::transaction(function () use ($c, $at) {
            $c = SmsCampaign::lockForUpdate()->findOrFail($c->id);
            if ($c->status !== SmsCampaign::DRAFT) {
                throw new RuntimeException('This campaign was already started.');
            }
            $q = $this->audience((array) $c->filters);
            $n = (clone $q)->count();
            if ($n === 0) {
                throw new RuntimeException('No customer matches.');
            }
            if ($n > self::MAX_PEOPLE) {
                throw new RuntimeException('That is '.number_format($n).' people. One campaign can go to '.number_format(self::MAX_PEOPLE).' at most: choose fewer.');
            }
            $link = str_contains($c->message, '{stop}');
            $parts = 0;
            $total = 0;
            $q->select('customers.id', 'customers.name', 'customers.phone')->chunkById(1000, function ($list) use ($c, $link, &$parts, &$total) {
                $rows = $list->map(function ($p) use ($c, $link, &$parts) {
                    $code = $link ? Str::random(8) : null;
                    $parts += SmsManager::parts($this->render($c->message, $p->name, $code));

                    return ['sms_campaign_id' => $c->id, 'customer_id' => $p->id, 'phone' => $p->phone, 'code' => $code, 'status' => 'pending'];
                })->all();
                $total += SmsCampaignPerson::insertOrIgnore($rows);
            }, 'customers.id', 'id');
            $c->update(['status' => SmsCampaign::SENDING, 'send_at' => $at && $at->isFuture() ? $at : now(), 'people' => $total, 'parts' => $parts]);

            return $c;
        });
    }

    public function stop(SmsCampaign $c): void
    {
        if ($c->status !== SmsCampaign::SENDING) {
            throw new RuntimeException('This campaign is not running.');
        }
        $c->update(['status' => SmsCampaign::STOPPED, 'finished_at' => now()]);
        $c->list()->whereIn('status', ['pending', 'queued'])->update(['status' => 'skipped']);
    }

    /** cron (প্রতি মিনিটে): অল্প কয়টা queue-তে, শেষ হলে বন্ধ */
    public function tick(): int
    {
        if (! self::on() || Node::isLocal() || ! $this->inHours()) {
            return 0;
        }
        $n = 0;
        foreach (SmsCampaign::where('status', SmsCampaign::SENDING)->where('send_at', '<=', now())->orderBy('send_at')->get() as $c) {
            // queue বা সার্ভার মাঝপথে থেমে গেলে: ১ ঘণ্টা পুরনো queued আর পাঠানো হয় না (দুবার যাওয়ার চেয়ে বাদ ভালো)
            $c->list()->where('status', 'queued')->where('sent_at', '<', now()->subHour())->update(['status' => 'failed']);
            $waiting = $c->list()->where('status', 'queued')->count();
            foreach ($c->list()->where('status', 'pending')->orderBy('id')->limit(max(0, self::PER_MINUTE - $n - $waiting))->pluck('id') as $id) {
                if (SmsCampaignPerson::whereKey($id)->where('status', 'pending')->update(['status' => 'queued', 'sent_at' => now()])) {
                    SendCampaignSms::dispatch($id)->onQueue('low');
                    $n++;
                }
            }
            if (! $c->list()->whereIn('status', ['pending', 'queued'])->exists()) {
                $c->update(['status' => SmsCampaign::DONE, 'finished_at' => now()]);
            }
            if ($n >= self::PER_MINUTE) {
                break;
            }
        }

        return $n;
    }

    /** @return array{sent:int, failed:int, skipped:int, left:int} */
    public function counts(SmsCampaign $c): array
    {
        $by = $c->list()->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

        return ['sent' => (int) ($by['sent'] ?? 0), 'failed' => (int) ($by['failed'] ?? 0), 'skipped' => (int) ($by['skipped'] ?? 0), 'left' => (int) ($by['pending'] ?? 0) + (int) ($by['queued'] ?? 0)];
    }

    /** SMS পাওয়ার পর ৭ দিনে তারা কত কিনেছে @return array{people:int, orders:int, amount:float} */
    public function result(SmsCampaign $c): array
    {
        $r = DB::table('orders')->join('sms_campaign_people as p', 'p.customer_id', '=', 'orders.customer_id')->where('p.sms_campaign_id', $c->id)->where('p.status', 'sent')
            ->whereNull('orders.deleted_at')->whereNull('orders.service_kind')->whereNotIn('orders.status', [Order::CANCELLED, Order::RETURNED])
            ->whereColumn('orders.created_at', '>=', 'p.sent_at')->whereRaw('orders.created_at < date_add(p.sent_at, interval '.self::RESULT_DAYS.' day)')
            ->selectRaw('count(distinct orders.customer_id) people, count(*) orders, coalesce(sum(orders.total), 0) amount')->first();

        return ['people' => (int) $r->people, 'orders' => (int) $r->orders, 'amount' => round((float) $r->amount, 2)];
    }

    public static function optOut(string $phone, string $source = 'link', ?string $note = null, ?int $by = null): SmsOptOut
    {
        return SmsOptOut::firstOrCreate(['phone' => $phone], ['source' => $source, 'note' => $note, 'created_by' => $by]);
    }
}
