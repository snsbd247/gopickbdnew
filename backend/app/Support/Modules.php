<?php

namespace App\Support;

use App\Services\Settings\SettingsRepository;

/**
 * মডিউল চালু/বন্ধ (ফেজ ৯ — White-label)। শুধু Platform owner বদলাতে পারে (Settings → Modules)।
 * সেটিং `platform.modules` = JSON {key: bool}; না থাকলে ডিফল্ট।
 * বন্ধ মডিউলের মেনু, পেজ আর API দেখা যায় না (Filament canAccess + `module:` middleware)।
 */
class Modules
{
    public const KEY = 'platform.modules';

    /** key => [নাম, বিবরণ, ডিফল্ট চালু?, তৈরি হয়েছে কোন ফেজে (null = তৈরি)] */
    public const ALL = [
        'storefront' => ['Online store', 'The website shop: catalogue, cart, checkout, customer accounts, couriers (Pathao/Steadfast) & COD, bKash, delivery zones, minimum order & free delivery, banners, reviews, newsletter, abandoned carts. Off = the website shows a shop-info page only and these menus hide.', true, null],
        'landing_pages' => ['Landing pages', 'Product landing pages for ads (/lp/...) with their own design and order form.', true, null],
        'purchases' => ['Purchase & suppliers', 'Purchase orders, receiving stock, supplier payments, supplier ledger.', true, null],
        'expenses' => ['Expenses', 'Expense entries and categories (also from the POS cash drawer), profit after expenses.', true, null],
        'visitors' => ['Visitor analytics', 'Visitor counts, sources and IP log of website visits.', true, null],
        'accounting' => ['Accounting', 'Double-entry books with plain-language Debit/Credit: chart of accounts, vouchers, ledgers, cash book, trial balance, P&L, balance sheet, VAT, opening balances. Sales, purchases, expenses, POS cash and shifts post automatically.', true, null],
        'inventory' => ['Inventory (multi-warehouse)', 'Warehouses, stock movements, transfers, stock count, batches & expiry. (Stock levels and barcode labels always work.)', true, null],
        'returns' => ['Returns & damage', 'Return requests (also from the customer account), courier returns, QC, refunds, damaged stock.', true, null],
        'wallet' => ['Wallet', 'Customer store credit: refunds, cashback, shop credit — spend at checkout.', true, null],
        'hrm' => ['HRM', 'Employees, attendance, leave, salary advances and monthly payroll with payslips.', true, null],
        'pos' => ['POS (point of sale)', 'Sell in the shop: barcode scan, cash/card/bKash/split/due payments, thermal receipt or A4 invoice, shifts & Z-report, cash in/out with purpose, hold carts, counters, POS report, cashier sales report.', false, null],
        'loose' => ['Sell by weight (loose items)', 'Products sold by kg/litre with decimals (1.250 kg): weight box in POS, weight-label scale barcodes, step-wise quantity on the website, real weight at packing.', false, null],
        'multivendor' => ['Multi-vendor & commission', 'Vendors with their own panel (/vendor), product approval, commission, vendor wallet and payouts.', false, null],
    ];

    /**
     * ব্যবসার ধরন (plan.md §১৪.গ): এক ক্লিকে এই ৪টা সুইচ বসে। বাকি মডিউল (হিসাব, স্টক...) বদলায় না।
     * key => [নাম, [storefront, pos, multivendor, landing_pages]]
     */
    public const MODES = [
        'online' => ['Online store only', [true, false, false, true]],
        'pos' => ['Shop only (POS)', [false, true, false, false]],
        'online_pos' => ['Online store + shop (POS)', [true, true, false, true]],
        'marketplace' => ['Marketplace (online + vendors)', [true, false, true, true]],
        'all' => ['Everything together', [true, true, true, true]],
    ];

    public const MODE_KEYS = ['storefront', 'pos', 'multivendor', 'landing_pages'];

    /** নির্ভরতা: key => [কোন মডিউল লাগে (যেকোনো একটা), কারণ] */
    public const NEEDS = [
        'landing_pages' => [['storefront'], 'Needs the online store.'],
        'multivendor' => [['storefront', 'pos'], 'Needs the online store or POS (somewhere to sell).'],
    ];

    /** ধরনের সুইচগুলো => [key => bool] */
    public static function modeStates(string $mode): array
    {
        return array_combine(self::MODE_KEYS, self::MODES[$mode][1]);
    }

    /** এখনকার অবস্থা কোন ধরনের সাথে মেলে; না মিললে 'custom' */
    public static function currentMode(?array $states = null): string
    {
        $states ??= self::states();
        foreach (self::MODES as $key => $_) {
            if (array_intersect_key($states, array_flip(self::MODE_KEYS)) == self::modeStates($key)) {
                return $key;
            }
        }

        return 'custom';
    }

    /** বাছাই ঠিক আছে কিনা: সমস্যা থাকলে বার্তা, না থাকলে null */
    public static function validate(array $states): ?string
    {
        $on = fn (string $k) => (bool) ($states[$k] ?? self::ALL[$k][2]);
        if (! $on('storefront') && ! $on('pos')) {
            return 'Keep at least one way to sell: the online store or POS.';
        }
        foreach (self::NEEDS as $key => [$needs, $why]) {
            if ($on($key) && ! collect($needs)->contains(fn ($n) => $on($n))) {
                return self::ALL[$key][0].': '.$why;
            }
        }

        return null;
    }

    public static function isBuilt(string $key): bool
    {
        return isset(self::ALL[$key]) && self::ALL[$key][3] === null;
    }

    /** @return array<string, bool> */
    public static function states(): array
    {
        $saved = json_decode((string) app(SettingsRepository::class)->get(self::KEY, '{}'), true);
        $saved = is_array($saved) ? $saved : [];
        $out = [];
        foreach (self::ALL as $key => [, , $default]) {
            // তৈরি না হওয়া মডিউল সবসময় বন্ধ
            $out[$key] = self::isBuilt($key) && (bool) ($saved[$key] ?? $default);
        }
        // বিক্রির অন্তত একটা পথ থাকবেই
        if (! $out['storefront'] && ! $out['pos']) {
            $out['storefront'] = true;
        }
        // নির্ভরতা: যার উপর নির্ভর করে সেটা বন্ধ হলে নির্ভরশীলও বন্ধ
        foreach (self::NEEDS as $key => [$needs]) {
            if ($out[$key] && ! collect($needs)->contains(fn ($n) => $out[$n])) {
                $out[$key] = false;
            }
        }

        return $out;
    }

    public static function enabled(string $key): bool
    {
        return self::states()[$key] ?? false;
    }

    /** @param array<string, bool> $states */
    public static function save(array $states): void
    {
        $clean = json_decode((string) app(SettingsRepository::class)->get(self::KEY, '{}'), true);
        $clean = is_array($clean) ? array_intersect_key($clean, self::ALL) : [];
        foreach (self::ALL as $key => $_) {
            if (self::isBuilt($key) && array_key_exists($key, $states)) {
                $clean[$key] = (bool) $states[$key];
            }
        }
        app(SettingsRepository::class)->set(self::KEY, json_encode($clean));
    }
}
