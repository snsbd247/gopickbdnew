<?php

namespace App\Services\Accounting;

use App\Services\Settings\SettingsRepository;

/**
 * VAT (ফেজ ১০; মালিকের সিদ্ধান্ত: ব্যবস্থা থাকবে, ডিফল্ট বন্ধ)।
 * সেটিং: tax.vat_enabled, tax.vat_rate (%), tax.vat_inclusive (দাম VAT-সহ কিনা)।
 * VAT শুধু পণ্যের দামে (ছাড়ের পরে), ডেলিভারি চার্জে নয়।
 */
class Vat
{
    public function __construct(private SettingsRepository $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('tax.vat_enabled') && $this->rate() > 0;
    }

    public function rate(): float
    {
        return max(0, min(100, (float) $this->settings->get('tax.vat_rate', 0)));
    }

    public function inclusive(): bool
    {
        return (string) $this->settings->get('tax.vat_inclusive', '1') !== '0';
    }

    /** @return array{0: float, 1: bool} [VAT-এর পরিমাণ, দামের ভেতরে কিনা] */
    public function on(float $goods): array
    {
        if (! $this->enabled() || $goods <= 0) {
            return [0.0, true];
        }
        $r = $this->rate();
        $incl = $this->inclusive();

        return [round($incl ? $goods * $r / (100 + $r) : $goods * $r / 100, 2), $incl];
    }
}
