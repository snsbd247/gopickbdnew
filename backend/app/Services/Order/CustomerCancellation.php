<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\OrderCancellation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * কাস্টমার নিজে অর্ডার বাতিল (ট্র্যাকিং পেজ বা অ্যাকাউন্ট থেকে)।
 * শুধু কনফার্মের আগে (pending / on hold), আর কোনো আগাম টাকা (বিকাশ/ওয়ালেট) না থাকলে —
 * টাকা দেয়া থাকলে রিফান্ডের ব্যাপার, তাই দোকানে যোগাযোগ করতে হবে।
 */
class CustomerCancellation
{
    public const CANCELLABLE = [Order::PENDING, Order::ON_HOLD];

    public function __construct(private OrderStatusService $status) {}

    public static function allowed(Order $order): bool
    {
        return in_array($order->status, self::CANCELLABLE, true) && (float) $order->advance_paid <= 0;
    }

    /** @return array<string, array|string> ভ্যালিডেশনের নিয়ম (দুই API-তে একই) */
    public static function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'in:'.implode(',', OrderCancellation::REASONS)],
            'note' => ['nullable', 'string', 'max:500', 'required_if:reason,other'],
        ];
    }

    public function cancel(Order $order, string $reason, ?string $note, string $channel, ?User $user = null, ?string $ip = null): OrderCancellation
    {
        if (! self::allowed($order)) {
            throw ValidationException::withMessages(['reason' => __(
                in_array($order->status, self::CANCELLABLE, true) ? 'cancel.paid' : 'cancel.too_late'
            )]);
        }
        $note = trim((string) $note) ?: null;

        $record = DB::transaction(function () use ($order, $reason, $note, $channel, $user, $ip) {
            $label = __('cancel.reasons.'.$reason, [], 'en');
            try {
                $this->status->change($order, Order::CANCELLED, 'Cancelled by customer: '.$label.($note ? ' — '.$note : ''), $user, 'customer');
            } catch (\InvalidArgumentException) { // এর মধ্যে স্টাফ কনফার্ম করে ফেললে
                throw ValidationException::withMessages(['reason' => __('cancel.too_late')]);
            }

            return OrderCancellation::create([
                'order_id' => $order->id,
                'user_id' => $user?->id,
                'channel' => $channel,
                'reason' => $reason,
                'note' => $note,
                'ip' => $ip,
            ]);
        });

        DB::afterCommit(fn () => rescue(fn () => self::notifyStaff($order->refresh(), $record), report: true));

        return $record;
    }

    /** অ্যাডমিনের ঘণ্টা-আইকনে নোটিফিকেশন */
    public static function notifyStaff(Order $o, OrderCancellation $c): void
    {
        $users = User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get();
        if ($users->isEmpty()) {
            return;
        }
        \Filament\Notifications\Notification::make()
            ->title('Order #'.$o->order_no.' cancelled by customer')
            ->body($o->name.' · '.$o->phone.' · '.$c->reasonLabel())
            ->icon('heroicon-o-x-circle')->iconColor('danger')
            ->actions([\Filament\Notifications\Actions\Action::make('view')->label('Cancellations')
                ->url(\App\Filament\Resources\OrderCancellationResource::getUrl())->markAsRead()])
            ->sendToDatabase($users);
    }
}
