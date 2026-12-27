<?php

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** পারচেজ: মোট হিসাব আর "Received" করলে স্টক বাড়ানো + কেনা দাম (cost) আপডেট */
class PurchaseService
{
    public function recalc(Purchase $p): Purchase
    {
        $subtotal = (float) $p->items()->sum('line_total');
        $p->update(['subtotal' => $subtotal, 'total' => max(0, round($subtotal + (float) $p->other_cost - (float) $p->discount, 2))]);

        return $p;
    }

    /**
     * সাপ্লায়ারকে টাকা দেয়া (ফেজ ১০): প্রতিটা পেমেন্ট আলাদা লাইন (supplier_payments), হিসাবে অটো-এন্ট্রি।
     */
    public function pay(Purchase $p, float $amount, ?int $accountId = null, ?string $reference = null, ?User $by = null, ?string $date = null): \App\Models\SupplierPayment
    {
        return DB::transaction(function () use ($p, $amount, $accountId, $reference, $by, $date) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            if ($p->status === Purchase::CANCELLED) {
                throw new RuntimeException('This purchase is cancelled — payments cannot be added.');
            }
            $amount = round($amount, 2);
            if ($amount <= 0 || $amount > $p->due() + 0.009) {
                throw new RuntimeException('Amount must be between 1 and the due amount ('.number_format($p->due(), 2).').');
            }
            $sp = \App\Models\SupplierPayment::create([
                'supplier_id' => $p->supplier_id, 'purchase_id' => $p->id, 'paid_on' => $date ?? now()->toDateString(),
                'amount' => $amount, 'account_id' => $accountId, 'reference' => $reference, 'created_by' => $by?->id,
            ]);
            $p->update(['paid' => round((float) $p->paid + $amount, 2)]);

            return $sp;
        });
    }

    /** বাতিল: শুধু Draft/Ordered, আর টাকা দেয়া না থাকলে */
    public function cancel(Purchase $p): Purchase
    {
        return DB::transaction(function () use ($p) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            if (! in_array($p->status, [Purchase::DRAFT, Purchase::ORDERED], true)) {
                throw new RuntimeException("Purchase {$p->purchase_no} is already {$p->status}.");
            }
            self::assertNoPayments($p);
            $p->update(['status' => Purchase::CANCELLED]);

            return $p;
        });
    }

    /** টাকা দেয়া পারচেজ বাতিল/মুছা যাবে না */
    public static function assertNoPayments(Purchase $p): void
    {
        if ($p->hasPayments()) {
            throw new RuntimeException('This purchase has supplier payments ('.number_format((float) $p->paid, 2).'). Reverse or move the payments first — it cannot be cancelled or deleted.');
        }
    }

    public function receive(Purchase $p, ?User $by = null): Purchase
    {
        return DB::transaction(function () use ($p, $by) {
            $p = Purchase::lockForUpdate()->findOrFail($p->id);
            if ($p->status === Purchase::RECEIVED || $p->status === Purchase::CANCELLED) {
                throw new RuntimeException("Purchase {$p->purchase_no} is already {$p->status}.");
            }
            if ($p->items()->count() === 0) {
                throw new RuntimeException('Add at least one product before receiving.');
            }
            \App\Services\Pharmacy\Pharmacy::checkReceive($p->load('items')->items); // ওষুধে ব্যাচ, মেয়াদ, MRP
            app(\App\Services\Serial\Serials::class)->checkPurchase($p->load('items')); // সিরিয়ালের সংখ্যা/ডুপ্লিকেট (মডিউল serials)
            // গুদামে ঢোকা + লেজার + weighted average কেনা দাম + ব্যাচ (ফেজ ১১)
            app(StockService::class)->receivePurchase($p->load('items'));
            $p->update(['status' => Purchase::RECEIVED, 'received_at' => now(), 'received_by' => $by?->id]);

            return $p->fresh();
        });
    }
}
