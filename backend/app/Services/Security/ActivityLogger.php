<?php

namespace App\Services\Security;

use App\Models;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Throwable;

/**
 * কাজের হিসাব (plan.md §১৪.ঠ-১): দাম, স্টক, অর্ডার, পেমেন্ট, স্টাফ, সেটিং — কে কখন বদলাল বা মুছল, আগের আর পরের মান।
 * - শুধু লগইন করা স্টাফের কাজ (কাস্টমার বা রাতের কাজ নয়)।
 * - গোপন ঘর (পাসওয়ার্ড, key, টোকেন, NID…) আর encrypted সেটিং কখনো লেখা হয় না: শুধু "changed (hidden)"।
 * - হিসাব লিখতে সমস্যা হলে আসল কাজ আটকায় না।
 */
class ActivityLogger
{
    public const KEEP_DAYS = 365;

    private const SECRET = '/password|secret|token|api_?key|private|nid|salary_account|payout|remember|pin$|comm_key|recovery/i';

    /** সব মডেলে বাদ: নিজে থেকে বদলানো হিসাবের ঘর */
    private const SKIP = ['id', 'created_at', 'updated_at', 'slug', 'sort', 'token', 'created_by', 'updated_by', 'last_login_at'];

    /**
     * মডেল => [এলাকা, নামের ঘর, বাদ দেয়া ঘর (বা 'only' => শুধু এগুলো), নতুন যোগও লেখা হবে?]
     *
     * @return array<class-string, array{0: string, 1: string, 2: array, 3?: bool}>
     */
    public static function watched(): array
    {
        return [
            Models\Product::class => ['Products', 'name', ['stock', 'track_serial']],
            Models\ProductVariant::class => ['Products', 'sku', ['stock']],
            Models\ProductGroupPrice::class => ['Products', 'product.name', ['vkey']],
            Models\Offer::class => ['Offers & coupons', 'name', ['sold_qty', 'orders_count', 'discount_given']],
            Models\Coupon::class => ['Offers & coupons', 'code', ['used_count']],
            Models\Order::class => ['Orders', 'order_no', ['only' => ['status', 'payment_status', 'payment_method', 'subtotal', 'discount', 'delivery_charge', 'total', 'cod_amount', 'advance_paid', 'name', 'phone', 'address', 'warehouse_id', 'customer_id']]],
            Models\OrderItem::class => ['Orders', 'order.order_no', ['only' => ['product_name', 'variant_label', 'qty', 'unit_price', 'line_total']]],
            Models\OrderPayment::class => ['Payments', 'receipt_no', []],
            Models\Payment::class => ['Payments', 'trx_id', ['raw']],
            Models\Cheque::class => ['Payments', 'cheque_no', []],
            Models\ReturnRequest::class => ['Orders', 'return_no', ['photos']],
            Models\Purchase::class => ['Purchases', 'purchase_no', []],
            Models\PurchaseItem::class => ['Purchases', 'purchase.purchase_no', ['only' => ['description', 'qty', 'unit_cost', 'line_total', 'batch_no', 'expiry_date']]],
            Models\SupplierPayment::class => ['Purchases', 'receipt_no', []],
            Models\Supplier::class => ['Purchases', 'name', []],
            Models\GarageWork::class => ['Garage', 'job.job_no', ['only' => ['name', 'price', 'mechanic_id', 'outside_cost']]],
            Models\GaragePart::class => ['Garage', 'job.job_no', ['only' => ['name', 'qty', 'unit_price']]],
            Models\GarageService::class => ['Garage', 'name', []],
            Models\GaragePackage::class => ['Garage', 'name', []],
            Models\Medicine::class => ['Pharmacy', 'product.name', []],
            Models\CompanyReturn::class => ['Pharmacy', 'return_no', []],
            Models\MemberTier::class => ['Customers', 'name', []],
            Models\EmiPlan::class => ['EMI', 'plan_no', ['photos', 'customer_nid', 'guarantor_nid', 'reminded_for']],
            Models\EmiFine::class => ['EMI', 'plan.plan_no', []],
            Models\SmsCampaign::class => ['SMS campaigns', 'name', ['people', 'parts']],
            Models\SmsOptOut::class => ['SMS campaigns', 'phone', []],
            Models\Contract::class => ['Contracts', 'contract_no', ['next_bill_on', 'warned_for']],
            Models\Lead::class => ['Leads', 'name', ['reminded_on']],
            Models\Budget::class => ['Budget', 'account.name', ['warned']],
            Models\Loan::class => ['Loans', 'loan_no', []],
            Models\LoanInstalment::class => ['Loans', 'loan.loan_no', ['reminded']],
            Models\OwnerMove::class => ['Loans', 'name', []],
            Models\FleetVehicle::class => ['Own vehicles', 'plate', ['papers_warned']],
            Models\FleetLog::class => ['Own vehicles', 'vehicle.plate', []],
            Models\JobPost::class => ['Recruitment', 'title', []],
            Models\JobApplicant::class => ['Recruitment', 'name', ['cv']],
            Models\Rental::class => ['Rentals', 'rental_no', ['reminded']],
            Models\RentalItem::class => ['Rentals', 'name', []],
            Models\Expense::class => ['Expenses', 'expense_date', []],
            Models\Customer::class => ['Customers', 'phone', ['only' => ['name', 'phone', 'email', 'is_blocked', 'dealer_status', 'credit_limit', 'customer_group_id', 'address', 'member_no', 'member_tier_fixed']]],
            Models\StockMovement::class => ['Stock', 'product.name', ['only' => ['qty', 'type', 'note', 'warehouse_id']], true],
            Models\ProductBatch::class => ['Stock', 'batch_no', ['qty_left']],
            Models\Employee::class => ['HR', 'name', ['documents', 'photo'], true],
            Models\SalaryAdvance::class => ['HR', 'employee.name', ['remaining']],
            Models\Payslip::class => ['HR', 'employee.name', ['paid_amount', 'paid_at']],
            Models\JournalEntry::class => ['Accounts', 'entry_no', []],
            Models\Account::class => ['Accounts', 'name', []],
            Models\User::class => ['Staff', 'name', ['email_verified_at', 'phone_verified_at', 'avatar'], true],
            Models\Setting::class => ['Settings', 'key', ['only' => ['value']], true],
            Models\DeliveryZone::class => ['Settings', 'name', []],
            Models\Warehouse::class => ['Settings', 'name', []],
            Models\Branch::class => ['Settings', 'name', []],
        ];
    }

    public static function register(): void
    {
        foreach (self::watched() as $class => $cfg) {
            foreach (['updated', 'deleted', ...(($cfg[3] ?? false) ? ['created'] : [])] as $e) {
                Event::listen("eloquent.{$e}: {$class}", fn (Model $m) => self::record($e, $m));
            }
        }
    }

    private static function actor(): ?User
    {
        $u = auth()->user();

        return $u instanceof User && $u->type !== User::TYPE_CUSTOMER ? $u : null;
    }

    private static function record(string $event, Model $m): void
    {
        if (! self::actor() || \App\Sync\Node::applying()) {
            return;
        }
        // স্টক: বিক্রি-কেনার নিজে থেকে হওয়া লাইন নয়, শুধু হাতে বদলানো
        if ($m instanceof Models\StockMovement && ! in_array($m->type, ['adjustment', 'manual', 'count', 'damage', 'opening'], true)) {
            return;
        }
        // কাস্টমারের লগইন অ্যাকাউন্ট স্টাফের হিসাব নয়
        if ($m instanceof User && $m->type === User::TYPE_CUSTOMER) {
            return;
        }
        try {
            [$area, $label, $rule] = self::watched()[$m::class];
            $changes = self::diff($event, $m, $rule);
            if ($event === 'updated' && $changes === []) {
                return;
            }
            self::write($event, $area, $m, self::label($m, $label), $changes ?: null);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private static function diff(string $event, Model $m, array $rule): array
    {
        $only = $rule['only'] ?? null;
        $old = $event === 'created' ? [] : $m->getRawOriginal();
        $new = $event === 'deleted' ? [] : $m->getAttributes();
        $keys = $event === 'updated' ? array_keys($m->getChanges()) : array_keys($old + $new);
        $out = [];
        foreach ($keys as $k) {
            if (in_array($k, self::SKIP, true) || ($only ? ! in_array($k, $only, true) : in_array($k, $rule, true))) {
                continue;
            }
            $hidden = preg_match(self::SECRET, $k) || str_starts_with((string) ($m->getCasts()[$k] ?? ''), 'encrypted') || in_array($k, $m->getHidden(), true)
                || ($m instanceof Models\Setting && ($m->is_encrypted || ($old['is_encrypted'] ?? false) || preg_match(self::SECRET, $m->key)));
            [$a, $b] = [$old[$k] ?? null, $new[$k] ?? null];
            if ($hidden) {
                if ($event === 'updated') {
                    $out[$k] = ['•••', 'changed (hidden)'];
                }

                continue;
            }
            [$a, $b] = [self::show($m, $k, $a), self::show($m, $k, $b)];
            if ($a !== $b && ! ($a === null && $b === '') && ! ($a === '' && $b === null)) {
                $out[$k] = [$a, $b];
            }
        }

        return $out;
    }

    /** পড়ার মতো মান: নামের JSON, অন্য টেবিলের নাম, ছোট করা লেখা */
    private static function show(Model $m, string $k, mixed $v): mixed
    {
        if ($v === null || is_bool($v)) {
            return $v === null ? null : ($v ? 'Yes' : 'No');
        }
        if (($m->getCasts()[$k] ?? '') === 'boolean') {
            return $v ? 'Yes' : 'No';
        }
        if (str_ends_with($k, '_id') && is_numeric($v)) {
            $rel = Str::camel(substr($k, 0, -3));
            if (method_exists($m, $rel)) {
                $r = $m->{$rel}()->getRelated()->newQueryWithoutScopes()->find($v);

                return $r ? self::label($r, $r->getAttribute('name') !== null ? 'name' : 'id') : '#'.$v;
            }

            return '#'.$v;
        }
        if (is_string($v) && str_starts_with($v, '{"')) {
            $j = json_decode($v, true);
            $v = is_array($j) && isset($j['en']) && is_string($j['en']) ? $j['en'] : $v;
        }
        if (is_numeric($v)) {
            return str_contains((string) $v, '.') ? rtrim(rtrim((string) $v, '0'), '.') : (string) $v;
        }

        return mb_strimwidth(trim(strip_tags((string) $v)), 0, 300, '…');
    }

    private static function label(Model $m, string $attr): string
    {
        $v = data_get($m, $attr);
        if (is_array($v)) {
            $v = $v['en'] ?? reset($v);
        }
        if ($v instanceof \DateTimeInterface) {
            $v = $v->format('d M Y');
        }

        return mb_substr((string) ($v !== null && $v !== '' ? $v : '#'.$m->getKey()), 0, 190);
    }

    public static function write(string $action, string $area, ?Model $on, string $subject, ?array $changes = null, ?User $by = null): void
    {
        $u = $by ?? self::actor() ?? ($on instanceof User ? $on : null);
        rescue(fn () => ActivityLog::create([
            'user_id' => $u?->id, 'user_name' => $u ? mb_substr($u->name, 0, 120) : null, 'action' => $action, 'area' => $area,
            'subject_type' => $on ? class_basename($on) : null, 'subject_id' => $on?->getKey(), 'subject' => mb_substr($subject, 0, 190),
            'changes' => $changes, 'ip' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->ip(),
        ]), report: true);
    }
}
