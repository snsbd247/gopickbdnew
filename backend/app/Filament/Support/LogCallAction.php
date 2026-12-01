<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Models\OrderCall;
use App\Services\Order\OrderStatusService;
use Filament\Actions\Action as PageAction;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action as TableAction;
use InvalidArgumentException;

/**
 * কনফার্মেশন কল লগ। ফলাফল অনুযায়ী স্ট্যাটাস নিজে থেকে বদলায়:
 * confirmed → Confirmed, cancelled → Cancelled, wrong_number → On hold।
 */
class LogCallAction
{
    private const STATUS_FOR = [
        'confirmed' => Order::CONFIRMED,
        'cancelled' => Order::CANCELLED,
        'wrong_number' => Order::ON_HOLD,
    ];

    private static function form(): array
    {
        return [
            Forms\Components\ToggleButtons::make('result')->required()->inline()->live()->options(OrderCall::RESULTS)
                ->colors(['confirmed' => 'success', 'cancelled' => 'danger', 'wrong_number' => 'danger', 'no_answer' => 'warning', 'busy' => 'warning', 'callback' => 'info']),
            Forms\Components\DateTimePicker::make('callback_at')->label('Call back at')
                ->visible(fn (Get $get) => in_array($get('result'), ['callback', 'busy'], true)),
            Forms\Components\Textarea::make('note')->rows(2)->maxLength(500),
        ];
    }

    public static function run(Order $order, array $data): void
    {
        $order->calls()->create([
            'staff_id' => auth()->id(),
            'result' => $data['result'],
            'note' => $data['note'] ?? null,
            'callback_at' => $data['callback_at'] ?? null,
        ]);
        if (! $order->assigned_to) {
            $order->update(['assigned_to' => auth()->id()]);
        }

        $to = self::STATUS_FOR[$data['result']] ?? null;
        if ($to && $order->canTransitionTo($to)) {
            try {
                app(OrderStatusService::class)->change($order, $to, 'Call: '.OrderCall::RESULTS[$data['result']].($data['note'] ? ' — '.$data['note'] : ''), auth()->user());
            } catch (InvalidArgumentException) {
                // স্ট্যাটাস বদলানো না গেলেও কল লগ থাকবে
            }
        }

        Notification::make()->title('Call logged: '.OrderCall::RESULTS[$data['result']])->success()->send();
    }

    public static function table(): TableAction
    {
        return TableAction::make('logCall')->label('Call')->icon('heroicon-o-phone')->color('success')
            ->visible(fn (Order $record) => in_array($record->status, [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED], true))
            ->modalDescription(fn (Order $record) => $record->name.' · '.$record->phone)
            ->form(self::form())
            ->action(fn (Order $record, array $data) => self::run($record, $data));
    }

    public static function page(): PageAction
    {
        return PageAction::make('logCall')->label('Log call')->icon('heroicon-o-phone')->color('success')
            ->form(self::form())
            ->action(fn (Order $record, array $data) => self::run($record, $data));
    }
}
