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
        'landing_pages' => ['Landing pages', 'Product landing pages for ads (/lp/...) with their own order form.', true, null],
        'purchases' => ['Purchase & suppliers', 'Purchase orders, receiving stock, supplier payments.', true, null],
        'expenses' => ['Expenses', 'Expense entries, categories and profit after expenses.', true, null],
        'visitors' => ['Visitor analytics', 'Visitor counts, sources, IP log of storefront visits.', true, null],
        'accounting' => ['Accounting', 'Double-entry books, vouchers, ledgers, P&L, balance sheet, VAT.', true, null],
        'inventory' => ['Inventory (multi-warehouse)', 'Warehouses, stock ledger, transfers, stock count, batches & expiry, barcode labels.', true, null],
        'returns' => ['Returns & damage', 'Return requests (also from the customer account), courier returns, QC, refunds, damaged stock.', true, null],
        'wallet' => ['Wallet', 'Customer store credit: refunds, cashback, shop credit — spend at checkout.', true, null],
        'hrm' => ['HRM', 'Employees, attendance, leave, salary advances and monthly payroll with payslips.', true, null],
        'pos' => ['POS (point of sale)', 'Sell in the shop: barcode scan, cash/card/bKash/split/due payments, receipts, shifts & cash register, hold carts.', false, null],
        'multivendor' => ['Multi-vendor & commission', 'Vendors with their own panel (/vendor), product approval, commission, vendor wallet and payouts.', false, null],
    ];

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

        return $out;
    }

    public static function enabled(string $key): bool
    {
        return self::states()[$key] ?? false;
    }

    /** @param array<string, bool> $states */
    public static function save(array $states): void
    {
        $clean = [];
        foreach (self::ALL as $key => $_) {
            if (self::isBuilt($key) && array_key_exists($key, $states)) {
                $clean[$key] = (bool) $states[$key];
            }
        }
        app(SettingsRepository::class)->set(self::KEY, json_encode($clean));
    }
}
