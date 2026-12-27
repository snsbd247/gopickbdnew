<?php

namespace App\Services\Pharmacy;

use App\Jobs\SendShopSms;
use App\Models\Order;
use App\Models\Refill;
use App\Services\Due\DueBook;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;

/** নিয়মিত রোগীর ওষুধ কবে শেষ হবে আর (সম্মতি থাকলে) রিমাইন্ডার। SMS-এ ওষুধের নাম কখনো যায় না। */
class Refills
{
    public const MAX_PER_DAY = 200;

    public function __construct(private SettingsRepository $settings) {}

    public function daysBefore(): int
    {
        return max(0, min(30, (int) $this->settings->get(Pharmacy::REFILL_DAYS, 3)));
    }

    /** বিক্রির পরে: যতটা নিয়েছেন ততদিন পিছিয়ে যায় */
    public function sold(Order $o): void
    {
        if (\App\Sync\Node::isLocal() || $o->phone === \App\Services\Pos\PosService::WALK_IN_PHONE) {
            return; // refills শুধু মূল সাইটে
        }
        $qty = $o->items->groupBy('product_id')->map(fn ($g) => (float) $g->sum('qty'));
        foreach (Refill::where('customer_id', $o->customer_id)->whereIn('product_id', $qty->keys()->filter())->get() as $r) {
            $from = $r->runs_out_on && $r->runs_out_on->gt(today()) ? $r->runs_out_on : today();
            $r->update(['runs_out_on' => $from->copy()->addDays((int) floor($qty[$r->product_id] / max(0.01, $r->per_day)))->toDateString()]);
        }
    }

    public function message(\Illuminate\Support\Carbon $day): string
    {
        $phone = $this->settings->get('general.phone');

        return Brand::name().': your regular medicine may finish '.($day->lte(today()) ? 'today' : 'around '.$day->format('j M')).'. Come to the shop'.($phone ? ' or call '.$phone : '').' to get it again.';
    }

    /** দৈনিক (pharmacy:refill-remind): এক কাস্টমারকে দিনে একটা SMS @return int */
    public function runAuto(): int
    {
        if (! Pharmacy::on() || ! DueBook::canSend() || (string) $this->settings->get(Pharmacy::REFILL_SMS) !== '1') {
            return 0;
        }
        $rows = Refill::with('customer')->where('remind', true)->whereBetween('runs_out_on', [today()->subDays(3)->toDateString(), today()->addDays($this->daysBefore())->toDateString()])
            ->where(fn ($q) => $q->whereNull('reminded_for')->orWhereColumn('reminded_for', '!=', 'runs_out_on'))->orderBy('runs_out_on')->limit(2000)->get()->groupBy('customer_id');
        $n = 0;
        foreach ($rows as $list) {
            $c = $list->first()->customer;
            DB::table('refills')->whereIn('id', $list->modelKeys())->update(['reminded_for' => DB::raw('runs_out_on')]); // আগে চিহ্ন, পরে SMS
            if (! $c || $c->is_blocked || ! Phone::normalize((string) $c->phone)) {
                continue;
            }
            SendShopSms::dispatch($c->phone, $this->message($list->min('runs_out_on')), 'refill');
            if (++$n >= self::MAX_PER_DAY) {
                break;
            }
        }

        return $n;
    }
}
