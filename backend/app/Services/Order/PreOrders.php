<?php

namespace App\Services\Order;

use App\Models\Product;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;

/**
 * Pre-order (মডিউল `preorder`, plan.md §১৪.জ-৩, v1.25.0)।
 *
 * পণ্যে "Pre-order" চালু থাকলে স্টক শেষ হলেও ওয়েবসাইটে অর্ডার নেয়া যায়। স্টক ঋণাত্মক হয় — সেটাই "কত পিস আনতে হবে";
 * মাল এলে পারচেজে স্টক বাড়লে ঋণ মিটে যায়। অর্ডারে `is_preorder`, তালিকায় চিহ্ন আর ফিল্টার।
 * সেটিং `preorder.advance` (ডিফল্ট চালু): pre-order-এ ডেলিভারি চার্জ বিকাশে অগ্রিম (পুরনো "advance" নিয়মে)।
 */
class PreOrders
{
    public const MODULE = 'preorder';

    public const ADVANCE = 'preorder.advance';

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    /** এই পণ্য স্টক ছাড়াও বিক্রি করা যায় কিনা */
    public static function allows(?Product $p): bool
    {
        return $p !== null && $p->preorder && static::on();
    }

    public static function advance(): bool
    {
        return app(SettingsRepository::class)->get(self::ADVANCE) !== '0';
    }

    /** স্টোরফ্রন্টে দেখানোর তথ্য (null = pre-order নয়) */
    public static function info(Product $p): ?array
    {
        return static::allows($p) ? ['ships_on' => $p->preorder_ships_on?->toDateString()] : null;
    }
}
