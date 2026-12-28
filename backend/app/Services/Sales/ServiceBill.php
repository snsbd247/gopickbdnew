<?php

namespace App\Services\Sales;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\Vat;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderNumberGenerator;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * পণ্য ছাড়া বিল (চুক্তির মাসিক বিল, মেম্বারশিপ ফি, ভাড়া...): দোকানের বিক্রির মতোই একটা Order (INV-…), স্টক ছোঁয় না।
 * তাই বাকি, Due book, রসিদ, লেজার, রিপোর্ট সব আগের নিয়মে চলে। আয় বসে "Service income"-এ (orders.service_kind দেখে)।
 */
class ServiceBill
{
    public const KINDS = ['contract' => 'Contract', 'membership' => 'Membership', 'rental' => 'Rental', 'late_fee' => 'Late fee'];

    public function __construct(private StockService $stock) {}

    /**
     * @param  array<int, array{name:string, amount:float|int|string, qty?:float|int}>  $lines
     * @param  array{discount?:mixed, paid?:mixed, method?:?string, reference?:?string, note?:?string, warehouse_id?:?int}  $o
     */
    public function make(string $kind, Customer $c, array $lines, array $o, ?User $by): Order
    {
        if (! isset(self::KINDS[$kind])) {
            throw new RuntimeException('Unknown bill.');
        }
        $lines = collect($lines)->map(fn ($l) => ['name' => mb_substr(trim($l['name']), 0, 255), 'qty' => (float) ($l['qty'] ?? 1), 'price' => round((float) $l['amount'], 2)])
            ->each(fn ($l) => $l['price'] < 0 || $l['qty'] <= 0 ? throw new RuntimeException('Check the amount.') : null)->filter(fn ($l) => $l['price'] > 0)->values();
        $sub = round($lines->sum(fn ($l) => $l['price'] * $l['qty']), 2);
        $discount = round(max(0, (float) ($o['discount'] ?? 0)), 2);
        if ($sub <= 0 || $discount > $sub) {
            throw new RuntimeException($sub <= 0 ? 'The bill is empty.' : 'Discount is more than the bill.');
        }
        [$vat, $incl] = app(Vat::class)->on($sub - $discount);
        $total = round($sub - $discount + ($incl ? 0 : $vat), 2);
        $paid = round((float) ($o['paid'] ?? 0), 2);
        $method = (string) ($o['method'] ?? 'cash');
        if ($paid < 0 || $paid > $total + 0.001) {
            throw new RuntimeException('Payment is more than the bill (Tk '.number_format($total, 2).').');
        }
        if ($paid > 0 && (! isset(OrderPayment::METHODS[$method]) || $method === 'wallet')) {
            throw new RuntimeException('Choose the payment method.');
        }

        return OrderNumberGenerator::retryOnDuplicate(fn () => DB::transaction(function () use ($kind, $c, $lines, $o, $by, $sub, $discount, $vat, $total, $paid, $method) {
            $wh = Warehouse::withoutGlobalScope('branch')->findOrFail(($o['warehouse_id'] ?? null) ?: $this->stock->currentWarehouse()->id);
            $order = Order::create([
                'order_no' => StoreSales::nextInvoiceNo($wh->branch_id), 'branch_id' => $wh->branch_id, 'customer_id' => $c->id, 'source' => Order::SOURCE_STORE, 'warehouse_id' => $wh->id,
                'created_by' => $by?->id, 'assigned_to' => $by?->id, 'name' => $c->name, 'phone' => $c->phone, 'address' => $c->address ?: 'In-store — '.$wh->name,
                'subtotal' => $sub, 'delivery_charge' => 0, 'discount' => $discount, 'vat_amount' => $vat, 'total' => $total, 'advance_paid' => 0, 'cod_amount' => 0,
                'payment_method' => 'pos', 'payment_status' => $paid >= $total - 0.009 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'), 'status' => Order::PENDING,
                'customer_note' => filled($o['note'] ?? null) ? mb_substr($o['note'], 0, 500) : null, 'locale' => app()->getLocale(),
            ]);
            $order->forceFill(['service_kind' => $kind])->save(); // হিসাবের আগে
            foreach ($lines as $l) {
                $order->items()->create(['product_name' => $l['name'], 'unit_price' => $l['price'], 'unit_cost' => 0, 'qty' => $l['qty'], 'line_total' => round($l['price'] * $l['qty'], 2)]);
            }
            $order->load('items')->forceFill(['status' => Order::DELIVERED, 'confirmed_at' => now(), 'delivered_at' => now()])->save();
            $c->forceFill(['total_orders' => $c->total_orders + 1, 'delivered_orders' => $c->delivered_orders + 1, 'total_spent' => (float) $c->total_spent + $total])->save();
            $order->histories()->create(['from_status' => null, 'to_status' => Order::DELIVERED, 'note' => self::KINDS[$kind].' bill', 'changed_by' => $by?->id, 'source' => 'admin']);
            if ($paid > 0) {
                OrderPayment::create(['order_id' => $order->id, 'method' => $method, 'amount' => $paid, 'reference' => filled($o['reference'] ?? null) ? mb_substr($o['reference'], 0, 100) : null, 'received_by' => $by?->id]);
            }

            return $order->refresh();
        }));
    }
}
