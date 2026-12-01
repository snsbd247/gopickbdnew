<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Services\Notification\NotificationService;
use App\Services\Payment\BkashClient;
use App\Services\Payment\BkashPaymentService;
use Throwable;

/**
 * অর্ডার নেয়ার পরের ধাপ (ওয়েবসাইট + ল্যান্ডিং একই নিয়মে):
 *  - বিকাশে পুরো পেমেন্ট / ডেলিভারি চার্জ অগ্রিম লাগলে → বিকাশ পেমেন্ট শুরু
 *  - না লাগলে → সাথে সাথে কনফার্মেশন মেসেজ
 */
class OrderPlacement
{
    public function __construct(
        private BkashClient $bkash,
        private BkashPaymentService $payments,
        private NotificationService $notifications,
    ) {}

    public function bkashEnabled(): bool
    {
        return $this->bkash->enabled();
    }

    /** @return array{payment_url:?string, payment_error:?string} */
    public function afterPlaced(Order $order): array
    {
        if ($this->payments->dueFor($order) === null) {
            $this->notifications->notify($order, 'order_placed');

            return ['payment_url' => null, 'payment_error' => null];
        }

        try {
            return ['payment_url' => $this->payments->start($order), 'payment_error' => null];
        } catch (Throwable $e) {
            report($e);

            return ['payment_url' => null, 'payment_error' => __('payment.start_failed')];
        }
    }
}
