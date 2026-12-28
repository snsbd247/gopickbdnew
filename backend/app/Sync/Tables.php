<?php

namespace App\Sync;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * কোন টেবিল কীভাবে সিংক হয় — "কনফ্লিক্ট হয় না" নিয়মের মূল (plan.md §১৪.ছ)।
 *
 * - MASTER: শুধু ক্লাউডে বদলায় (পণ্য, দাম, ইউজার, হিসাবের খাত, স্টাফ...) → শাখার PC-তে শুধু পড়া।
 * - SNAPSHOT: ছোট টেবিল (সেটিং, রোল/পার্মিশন) — ক্লাউড থেকে পুরোটা, checksum বদলালে।
 * - SHARED: যেকোনো নোড নতুন সারি যোগ করে (ID কখনো মেলে না); কাস্টমার একই ফোনে এক হয়ে যায়।
 * - BRANCH: শাখার জিনিস — যে শাখার PC আছে, সেই শাখার সারি শুধু ওই PC বদলায়; ক্লাউড তখন শুধু দেখে।
 * - DUAL: শাখা-থেকে-শাখা ট্রান্সফার — পাঠায় এক শাখা, গ্রহণ করে আরেক শাখা (status শুধু সামনে যায়)।
 * - এর বাইরের টেবিল সিংক হয় না (ক্যাশ, সেশন, কিউ, বিকাশ/কুরিয়ার লগ — বাইরের API শুধু ক্লাউডে চলে)।
 */
class Tables
{
    public const MASTER = [
        'users', 'branches', 'warehouses', 'pos_terminals', 'accounts', 'categories', 'brands', 'vendors',
        'products', 'product_variants', 'product_images', 'coupons', 'delivery_zones', 'expense_categories', 'suppliers', 'medicines', 'customer_groups', 'member_tiers', 'product_group_prices',
        'departments', 'designations', 'employees', 'leave_types', 'holidays', 'shifts', 'shift_rosters', 'message_templates',
        'payroll_runs', 'payslips', 'leave_requests', 'salary_advances', 'blocked_entries',
    ];

    public const SNAPSHOT = ['settings', 'roles', 'permissions', 'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'branch_user'];

    public const SHARED = ['customers', 'journal_entries', 'journal_lines', 'stock_movements', 'order_status_histories', 'serial_events'];

    /** শাখা খোঁজার নিয়ম: ['col', কলাম] | ['wh', গুদামের কলাম] | ['parent', কলাম, টেবিল] | ['dual', from, to] */
    public const BRANCH = [
        'orders' => ['col', 'branch_id'],
        'order_items' => ['parent', 'order_id', 'orders'],
        'order_payments' => ['parent', 'order_id', 'orders'],
        'order_calls' => ['parent', 'order_id', 'orders'],
        'prescriptions' => ['parent', 'order_id', 'orders'], // মডিউল pharmacy (v1.51.0)
        'due_instalments' => ['parent', 'order_id', 'orders'],
        'pos_sessions' => ['col', 'branch_id'],
        'pos_cash_movements' => ['parent', 'pos_session_id', 'pos_sessions'],
        'expenses' => ['col', 'branch_id'],
        'purchases' => ['col', 'branch_id'],
        'purchase_items' => ['parent', 'purchase_id', 'purchases'],
        'supplier_payments' => ['parent', 'purchase_id', 'purchases'],
        'cheques' => ['parent', 'order_id', 'orders'], // চেকে বিক্রি (v1.37.0)
        'purchase_returns' => ['parent', 'purchase_id', 'purchases'], // সাপ্লায়ারকে মাল ফেরত (v1.36.0)
        'purchase_return_items' => ['parent', 'purchase_return_id', 'purchase_returns'],
        'product_batches' => ['wh', 'warehouse_id'],
        'batch_movements' => ['parent', 'product_batch_id', 'product_batches'], // কোন ব্যাচ থেকে গেল (v1.49.0)
        'stock_locations' => ['wh', 'warehouse_id'], // তাক (v1.49.0)
        'product_locations' => ['parent', 'stock_location_id', 'stock_locations'],
        'stock_counts' => ['wh', 'warehouse_id'],
        'stock_count_items' => ['parent', 'stock_count_id', 'stock_counts'],
        'damage_records' => ['wh', 'warehouse_id'],
        'return_requests' => ['parent', 'order_id', 'orders'],
        'return_items' => ['parent', 'return_request_id', 'return_requests'],
        'attendances' => ['parent', 'employee_id', 'employees'],
        'stock_transfers' => ['dual', 'from_warehouse_id', 'to_warehouse_id'],
        'stock_transfer_items' => ['parent', 'stock_transfer_id', 'stock_transfers'],
        'product_serials' => ['wh', 'warehouse_id'], // সিরিয়াল (মডিউল serials): যে গুদামে আছে সেই শাখার
    ];

    /** শেয়ার্ড টেবিলে শাখার ট্যাগ (কোন শাখার PC-তে পাঠানো হবে); না থাকলে সবাইকে */
    public const SHARED_BRANCH = [
        'journal_entries' => ['col', 'branch_id'],
        'journal_lines' => ['parent', 'journal_entry_id', 'journal_entries'],
        'order_status_histories' => ['parent', 'order_id', 'orders'],
        'serial_events' => ['parent', 'product_serial_id', 'product_serials'],
    ];

    /** যেটুকু প্রতিটা নোড নিজে হিসাব করে — কখনো পাঠানো হয় না, বদলালে পাহারাও লাগে না */
    public const DERIVED = [
        'products' => ['stock', 'updated_at'],
        'product_variants' => ['stock', 'updated_at'],
        'coupons' => ['used_count', 'updated_at'],
        'users' => ['remember_token'],
    ];

    /** ক্লাউডই ঠিক করে (সব শাখার অর্ডার মিলিয়ে) — শাখার PC এগুলো পাঠায় না, শুধু নেয় */
    public const CLOUD_AUTHORITY = [
        'customers' => ['total_orders', 'delivered_orders', 'returned_orders', 'cancelled_orders', 'total_spent', 'loyalty_points',
            'last_risk_score', 'last_risk_level', 'whatsapp_status', 'whatsapp_checked_at', 'is_blocked', 'block_reason',
            'dealer_status', 'business_name', 'dealer_note', 'credit_limit', 'dealer_applied_at', 'dealer_approved_at',
            'member_no', 'member_tier_id', 'member_tier_fixed', 'member_since'],
    ];

    /** শাখার PC-তে লেখা যাবে না (টাকার ব্যালান্স — অফলাইনে দুবার খরচ ঠেকাতে) */
    public const ONLINE_ONLY = ['wallets', 'wallet_transactions', 'shipments', 'payments', 'vendor_payouts', 'gift_cards', 'subscriptions', 'tickets', 'ticket_messages', 'rider_deposits', 'production_runs', 'production_run_items', 'push_subscriptions', 'push_campaigns', 'push_messages', 'sr_routes', 'sr_route_customers', 'sr_visits', 'sr_targets', 'warranty_claims', 'affiliates', 'affiliate_referrals', 'affiliate_payouts', 'offers', 'quotations', 'order_feedback', 'purchase_orders', 'purchase_order_items', 'purchase_order_receipts',
        'repair_jobs', 'repair_parts', 'repair_payments', 'repair_events',
        'vehicles', 'garage_cards', 'garage_services', 'garage_works', 'garage_parts', 'garage_approvals', 'garage_photos', 'garage_packages', 'product_fitments', 'vehicle_reminders',
        'appointment_services', 'appointment_service_user', 'appointments', 'contracts', 'contract_bills', 'refills', 'company_returns',
        'leads', 'lead_notes', 'budgets', 'loans', 'loan_instalments', 'owner_moves', 'fleet_vehicles', 'fleet_logs', 'job_posts', 'job_applicants', 'rental_items', 'rentals', 'rental_lines',
        'emi_plans', 'emi_fines', 'sms_campaigns', 'sms_campaign_people', 'sms_opt_outs',
        'fixed_assets', 'fixed_asset_depreciations', 'fixed_asset_payments', 'bank_statements', 'bank_statement_lines', 'bank_line_matches', 'commission_rules', 'salary_changes',
        'social_conversations', 'social_messages', 'canned_replies', 'ai_requests'];

    /** apply-এর ক্রম (মা আগে, সন্তান পরে) */
    public const ORDER = [
        'users', 'branches', 'accounts', 'warehouses', 'pos_terminals', 'categories', 'brands', 'vendors', 'products', 'product_variants',
        'product_images', 'customer_groups', 'member_tiers', 'product_group_prices', 'coupons', 'delivery_zones', 'expense_categories', 'suppliers', 'medicines', 'departments', 'designations', 'employees',
        'leave_types', 'holidays', 'shifts', 'shift_rosters', 'message_templates', 'blocked_entries', 'payroll_runs', 'payslips', 'leave_requests', 'salary_advances',
        'customers', 'pos_sessions', 'orders', 'order_items', 'order_payments', 'order_calls', 'prescriptions', 'due_instalments', 'cheques', 'order_status_histories', 'pos_cash_movements',
        'expenses', 'purchases', 'purchase_items', 'supplier_payments', 'purchase_returns', 'purchase_return_items', 'product_batches', 'batch_movements', 'stock_locations', 'product_locations', 'stock_counts', 'stock_count_items',
        'damage_records', 'return_requests', 'return_items', 'attendances', 'stock_transfers', 'stock_transfer_items',
        'product_serials', 'serial_events', 'stock_movements', 'journal_entries', 'journal_lines',
    ];

    private static array $cols = [];

    private static array $whBranch = [];

    public static function kind(string $t): ?string
    {
        return match (true) {
            in_array($t, self::MASTER, true) => 'master',
            in_array($t, self::SHARED, true) => 'shared',
            isset(self::BRANCH[$t]) => $t === 'stock_transfers' || $t === 'stock_transfer_items' ? 'dual' : 'branch',
            in_array($t, self::SNAPSHOT, true) => 'snapshot',
            default => null,
        };
    }

    /** row-by-row সিংক হয় (snapshot নয়) */
    public static function rowSynced(string $t): bool
    {
        return in_array(self::kind($t), ['master', 'shared', 'branch', 'dual'], true);
    }

    /** এই নোডে কোন কলামগুলো বদলালে সিংক/পাহারার দরকার নেই */
    public static function ignorable(string $t, array $columns): bool
    {
        $skip = self::DERIVED[$t] ?? [];
        if (Node::isLocal()) {
            $skip = array_merge($skip, self::CLOUD_AUTHORITY[$t] ?? [], ['updated_at']);
        }
        $real = array_diff($columns, $skip);

        return $columns !== [] && ($real === [] || $real === ['updated_at']);
    }

    /** পাঠানোর সময় বাদ দেওয়া কলাম (প্রেরকের দিক থেকে) */
    public static function strip(string $t, array $row, bool $fromLocal): array
    {
        $drop = self::DERIVED[$t] ?? [];
        if ($fromLocal) {
            $drop = array_merge($drop, self::CLOUD_AUTHORITY[$t] ?? []);
        }
        $drop = array_diff($drop, ['updated_at']);
        foreach ($drop as $c) {
            unset($row[$c]);
        }
        if ($t === 'settings') {
            unset($row['id']);
        }

        return $row;
    }

    /** @return string[] */
    public static function columns(string $t): array
    {
        return self::$cols[$t] ??= Schema::getColumnListing($t);
    }

    public static function flush(): void
    {
        self::$cols = [];
        self::$whBranch = [];
    }

    public static function warehouseBranch(?int $id): ?int
    {
        if (! $id) {
            return null;
        }
        if (! array_key_exists($id, self::$whBranch)) {
            self::$whBranch[$id] = ($b = DB::table('warehouses')->where('id', $id)->value('branch_id')) ? (int) $b : null;
        }

        return self::$whBranch[$id];
    }

    /**
     * সারিটা কোন শাখার: [শাখা, দ্বিতীয় শাখা (ট্রান্সফারে)]। null = সব শাখার জন্য (মাস্টার/কাস্টমার/স্টক লেজার)।
     *
     * @param  array<string, array<int, array>>  $batch  একই ব্যাচে আসা মা-সারি (table => id => row)
     * @return array{0: ?int, 1: ?int}
     */
    public static function branchOf(string $t, array $row, array $batch = []): array
    {
        $rule = self::BRANCH[$t] ?? self::SHARED_BRANCH[$t] ?? null;
        if ($rule === null) {
            return [null, null];
        }

        return match ($rule[0]) {
            'col' => [isset($row[$rule[1]]) ? (int) $row[$rule[1]] : null, null],
            'wh' => [self::warehouseBranch(isset($row[$rule[1]]) ? (int) $row[$rule[1]] : null), null],
            'dual' => [self::warehouseBranch((int) ($row[$rule[1]] ?? 0)), self::warehouseBranch((int) ($row[$rule[2]] ?? 0))],
            'parent' => self::parentBranch($rule[2], isset($row[$rule[1]]) ? (int) $row[$rule[1]] : null, $batch),
        };
    }

    private static function parentBranch(string $pt, ?int $pid, array $batch): array
    {
        if (! $pid) {
            return [null, null];
        }
        $parent = $batch[$pt][$pid] ?? (array) (DB::table($pt)->where('id', $pid)->first() ?? []);

        return $parent ? self::branchOf($pt, $parent, $batch) : [null, null];
    }

    /** কাস্টমারের id যেসব কলামে থাকে (মার্জের সময় বদলাতে) */
    public const CUSTOMER_REFS = [
        'orders' => 'customer_id', 'journal_lines' => 'customer_id', 'return_requests' => 'customer_id', 'reviews' => 'customer_id',
        'notification_logs' => 'customer_id', 'prescriptions' => 'customer_id', 'cheques' => 'customer_id', 'product_serials' => 'customer_id',
    ];
}
