<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\DemoRecord;
use App\Models\IncompleteOrder;
use App\Models\NotificationLog;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Abandoned carts থেকে স্টাফের পাঠানো SMS (একজন বা বাছাই করা অনেকজন) — queue-তে, কারণ বাইরের API কল (v1.39.1)।
 * পাঠানো গেলে কার্ট New → Contacted আর নোটে লেখা থাকে; "Last seen" (updated_at) বদলায় না।
 */
class SendCartSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $cartId, public string $message, public ?int $userId = null) {}

    public function handle(SmsManager $sms): void
    {
        $cart = IncompleteOrder::find($this->cartId);
        if (! $cart || $cart->status === IncompleteOrder::CONVERTED || DemoRecord::has($cart)) {
            return; // এর মধ্যে অর্ডার করে ফেলেছে, বা ডেমো ডেটা — SMS নয়
        }

        $r = $sms->deliver($cart->phone, $this->message);
        NotificationLog::create([
            'order_id' => null, 'customer_id' => Customer::where('phone', $cart->phone)->value('id'), 'phone' => $cart->phone,
            'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'abandoned_cart', 'message' => $this->message,
            'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
        ]);

        if (! $r['ok']) {
            self::warnFailed($this->userId, (string) $r['error']);
        }

        if ($r['ok']) {
            $cart->timestamps = false;
            $cart->forceFill([
                'status' => $cart->status === IncompleteOrder::NEW ? IncompleteOrder::CONTACTED : $cart->status,
                'contacted_by' => $cart->contacted_by ?? $this->userId,
                'note' => trim(($cart->note ? $cart->note."\n" : '').now()->format('d M, h:i A').' · SMS sent'),
            ])->save();
        }
    }

    /**
     * SMS না গেলে পাঠানো স্টাফকে বেলে জানানো (মালিক 2026-12-24) — বাছাই করে একসাথে পাঠালে
     * প্রতিটার জন্য আলাদা নয়, ১০ মিনিটে একবার (কারণসহ; "SMS failed" ফিল্টারে পুরো তালিকা)।
     */
    public static function warnFailed(?int $userId, string $error): void
    {
        $user = $userId ? \App\Models\User::find($userId) : null;
        if (! $user || ! \Illuminate\Support\Facades\Cache::add('cart-sms-failed:'.$user->id, 1, now()->addMinutes(10))) {
            return;
        }
        $reason = str_contains(strtolower($error), 'balance') ? 'The SMS account has no balance — recharge it.' : \Illuminate\Support\Str::limit($error, 160);
        \Filament\Notifications\Notification::make()->title('Some abandoned-cart SMS were not sent')->body($reason)
            ->icon('heroicon-o-exclamation-triangle')->iconColor('danger')
            ->actions([\Filament\Notifications\Actions\Action::make('view')->label('See failed')
                ->url(\App\Filament\Resources\IncompleteOrderResource::getUrl())->markAsRead()])
            ->sendToDatabase($user);
    }
}
