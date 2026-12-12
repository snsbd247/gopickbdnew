<?php

namespace App\Observers;

use App\Models\Expense;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Models\SupplierPayment;
use App\Services\Accounting\AutoPoster;

/**
 * মডেলের ঘটনা → অটো জার্নাল (ফেজ ১০)। AppServiceProvider-এ রেজিস্টার করা।
 * `updated`-এ getOriginal() আগের মান দেয় (Laravel syncOriginal পরে করে)।
 */
class AccountingObserver
{
    private function poster(): AutoPoster
    {
        return app(AutoPoster::class);
    }

    public function updated($model): void
    {
        if (! AutoPoster::on()) {
            return;
        }
        match (true) {
            $model instanceof Order => $this->order($model),
            $model instanceof Payment => $this->payment($model),
            $model instanceof Shipment => $this->shipment($model),
            $model instanceof Purchase => $this->purchase($model),
            $model instanceof Expense => $this->poster()->expenseSaved($model),
            default => null,
        };
    }

    public function created($model): void
    {
        if (! AutoPoster::on()) {
            return;
        }
        match (true) {
            $model instanceof SupplierPayment => $this->poster()->supplierPaid($model),
            $model instanceof \App\Models\OrderPayment => $this->poster()->orderPaymentReceived($model),
            $model instanceof Expense => $this->poster()->expenseSaved($model),
            $model instanceof Payment && $model->status === Payment::COMPLETED => $this->poster()->paymentCompleted($model),
            $model instanceof \App\Models\StockMovement => $this->poster()->stockMoved($model),
            default => null,
        };
    }

    public function deleted($model): void
    {
        if (AutoPoster::on() && $model instanceof Expense) {
            $this->poster()->expenseDeleted($model);
        }
    }

    private function order(Order $o): void
    {
        if (! $o->wasChanged('status')) {
            return;
        }
        $from = $o->getOriginal('status');
        $delivered = [Order::DELIVERED, Order::PARTIAL_DELIVERED];
        if (in_array($o->status, $delivered, true) && ! in_array($from, $delivered, true)) {
            $this->poster()->orderDelivered($o);
        } elseif ($o->status === Order::RETURNED && in_array($from, $delivered, true)) {
            $this->poster()->orderReturnedAfterDelivery($o);
        } elseif (in_array($from, $delivered, true) && ! in_array($o->status, $delivered, true)) {
            $this->poster()->orderDeliveryUndone($o); // ভুল ডেলিভারি উল্টানো (v1.18.0)
        }
    }

    private function payment(Payment $p): void
    {
        if (! $p->wasChanged('status')) {
            return;
        }
        if ($p->status === Payment::COMPLETED) {
            $this->poster()->paymentCompleted($p);
        } elseif ($p->status === Payment::REFUNDED) {
            $this->poster()->paymentRefunded($p);
        }
    }

    private function shipment(Shipment $s): void
    {
        if (! $s->wasChanged('cod_settled')) {
            return;
        }
        $s->cod_settled ? $this->poster()->codSettled($s) : $this->poster()->codUnsettled($s);
    }

    private function purchase(Purchase $p): void
    {
        if ($p->wasChanged('status') && $p->status === Purchase::RECEIVED) {
            $this->poster()->purchaseReceived($p);
        }
    }
}
