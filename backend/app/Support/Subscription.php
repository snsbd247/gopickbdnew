<?php

namespace App\Support;

use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonImmutable;

/**
 * সফটওয়্যারের সাবস্ক্রিপশন (v1.38.0): Lifetime / Monthly / Yearly।
 * মেয়াদ + গ্রেস পিরিয়ড শেষ হলে শুধু Developer (is_developer) অ্যাডমিন/ভেন্ডর প্যানেলে ঢুকতে পারে,
 * বাকিরা "মেয়াদ শেষ" পেজে যায়। অনলাইন স্টোর চলতে থাকে। শুধু Developer বদলাতে পারে (Settings → Subscription)।
 * সেটিং ক্লাউড থেকে শাখার PC-তে সিংক হয়, তাই শাখাও একই নিয়মে চলে।
 */
class Subscription
{
    public const PLANS = ['lifetime' => 'Lifetime (no expiry)', 'monthly' => 'Monthly', 'yearly' => 'Yearly'];

    public const K_PLAN = 'platform.sub_plan';
    public const K_EXPIRES = 'platform.sub_expires';   // Y-m-d — এই দিনের শেষ পর্যন্ত চালু
    public const K_GRACE = 'platform.sub_grace_days';
    public const K_AMOUNT = 'platform.sub_amount';
    public const K_PAY_TO = 'platform.sub_pay_to';     // বিকাশ/নগদ/ব্যাংক — যেভাবে লেখা
    public const K_PHONE = 'platform.sub_phone';
    public const K_NOTE = 'platform.sub_note';
    public const K_LOG = 'platform.sub_log';           // JSON: শেষ ৫০টা বদল

    public const DEFAULT_GRACE = 3;
    public const WARN_DAYS = 7;

    private static function s(): SettingsRepository
    {
        return app(SettingsRepository::class);
    }

    public static function plan(): string
    {
        $p = (string) self::s()->get(self::K_PLAN, 'lifetime');

        return isset(self::PLANS[$p]) ? $p : 'lifetime';
    }

    public static function limited(): bool
    {
        return self::plan() !== 'lifetime';
    }

    public static function expiresOn(): ?CarbonImmutable
    {
        $d = self::s()->get(self::K_EXPIRES);
        try {
            return $d ? CarbonImmutable::parse($d)->startOfDay() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public static function graceDays(): int
    {
        return max(0, (int) self::s()->get(self::K_GRACE, self::DEFAULT_GRACE));
    }

    /** এই মুহূর্ত থেকে লক — মেয়াদের দিনের শেষ + গ্রেস দিন */
    public static function lockAt(): ?CarbonImmutable
    {
        $e = self::expiresOn();

        return self::limited() && $e ? $e->addDays(1 + self::graceDays()) : null;
    }

    public static function expired(): bool
    {
        $e = self::expiresOn();

        return self::limited() && $e !== null && now()->greaterThanOrEqualTo($e->addDay());
    }

    public static function locked(): bool
    {
        $at = self::lockAt();

        return $at !== null && now()->greaterThanOrEqualTo($at);
    }

    /** কে প্যানেল ব্যবহার করতে পারবে না: লক অবস্থায় Developer ছাড়া সবাই */
    public static function blocks(?User $u): bool
    {
        return $u !== null && ! $u->isDeveloper() && self::locked();
    }

    /** মেয়াদ শেষ হতে কত দিন বাকি (শেষ দিন = ০); মেয়াদ নেই হলে null */
    public static function daysLeft(): ?int
    {
        $e = self::expiresOn();

        return self::limited() && $e ? (int) now()->startOfDay()->diffInDays($e, false) : null;
    }

    /** অ্যাডমিনের উপরের সতর্কবার্তা (না থাকলে null) */
    public static function warning(): ?string
    {
        if (! self::limited() || ($left = self::daysLeft()) === null) {
            return null;
        }
        $date = self::expiresOn()->format('d M Y');
        if (self::expired()) {
            $lock = self::lockAt();

            return self::locked()
                ? "Subscription expired on {$date}. Only the developer can use the software until it is renewed."
                : "Subscription expired on {$date}. Your staff can use the software until ".$lock->subDay()->format('d M Y').' — please pay to renew.';
        }
        if ($left > self::WARN_DAYS) {
            return null;
        }

        return ($left === 0 ? 'Subscription ends today' : "Subscription ends in {$left} ".($left === 1 ? 'day' : 'days')." ({$date})")
            .' — please pay to keep using the software.';
    }

    public static function payment(): array
    {
        return [
            'amount' => self::s()->get(self::K_AMOUNT),
            'pay_to' => self::s()->get(self::K_PAY_TO),
            'phone' => self::s()->get(self::K_PHONE),
            'note' => self::s()->get(self::K_NOTE),
        ];
    }

    /** মেয়াদ বাড়ানো/কমানো (মাস) — মেয়াদ না থাকলে বা শেষ হয়ে গেলে আজ থেকে বাড়ে */
    public static function shift(int $months, ?User $by): CarbonImmutable
    {
        $base = self::expiresOn() ?? now()->toImmutable()->startOfDay();
        if ($months > 0 && $base->lessThan(now()->startOfDay())) {
            $base = now()->toImmutable()->startOfDay();
        }
        $new = $months >= 0 ? $base->addMonthsNoOverflow($months) : $base->subMonthsNoOverflow(-$months);
        self::setExpiry($new, $by, ($months > 0 ? '+' : '').$months.' month'.(abs($months) === 1 ? '' : 's'));

        return $new;
    }

    public static function setExpiry(?CarbonImmutable $date, ?User $by, string $what = 'date set'): void
    {
        $old = self::expiresOn()?->toDateString();
        self::s()->set(self::K_EXPIRES, $date?->toDateString());
        if (! self::limited() && $date) {
            self::s()->set(self::K_PLAN, 'monthly');
        }
        self::log($what, $old, $date?->toDateString(), $by);
    }

    public static function log(string $what, ?string $from, ?string $to, ?User $by): void
    {
        $log = self::history();
        array_unshift($log, ['at' => now()->toDateTimeString(), 'by' => $by?->name, 'what' => $what, 'from' => $from, 'to' => $to]);
        self::s()->set(self::K_LOG, json_encode(array_slice($log, 0, 50)));
    }

    /** @return array<int, array{at:string,by:?string,what:string,from:?string,to:?string}> */
    public static function history(): array
    {
        $l = json_decode((string) self::s()->get(self::K_LOG, '[]'), true);

        return is_array($l) ? $l : [];
    }
}
