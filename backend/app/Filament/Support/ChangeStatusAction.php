<?php

namespace App\Filament\Support;

use App\Models\Order;
use App\Services\Order\OrderStatusService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action as TableAction;
use Filament\Actions\Action as PageAction;
use Filament\Tables\Actions\BulkAction;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/** স্ট্যাটাস বদলানোর অ্যাকশন — শুধু অনুমোদিত পরের স্ট্যাটাসগুলো দেখায় */
class ChangeStatusAction
{
    private static function form(?Order $order): array
    {
        $options = $order
            ? collect($order->allowedNextStatuses())->mapWithKeys(fn ($s) => [$s => Order::STATUSES[$s]])->all()
            : Order::STATUSES;

        return [
            Forms\Components\Select::make('status')->label('New status')->options($options)->required(),
            Forms\Components\Textarea::make('note')->rows(2)->maxLength(500),
        ];
    }

    private static function run(Order $order, array $data): void
    {
        try {
            app(OrderStatusService::class)->change($order, $data['status'], $data['note'] ?? null, auth()->user());
            Notification::make()->title("{$order->order_no} → ".Order::STATUSES[$data['status']])->success()->send();
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function table(): TableAction
    {
        return TableAction::make('changeStatus')->label('Status')->icon('heroicon-o-arrow-path')
            ->visible(fn (Order $record) => $record->allowedNextStatuses() !== [])
            ->form(fn (Order $record) => self::form($record))
            ->action(fn (Order $record, array $data) => self::run($record, $data));
    }

    public static function page(): PageAction
    {
        return PageAction::make('changeStatus')->label('Change status')->icon('heroicon-o-arrow-path')
            ->visible(fn (Order $record) => $record->allowedNextStatuses() !== [])
            ->form(fn (Order $record) => self::form($record))
            ->action(fn (Order $record, array $data) => self::run($record, $data));
    }

    public static function bulk(): BulkAction
    {
        return BulkAction::make('bulkStatus')->label('Change status')->icon('heroicon-o-arrow-path')
            ->form(self::form(null))
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records, array $data) {
                $ok = 0;
                $skipped = [];
                foreach ($records as $order) {
                    try {
                        app(OrderStatusService::class)->change($order, $data['status'], $data['note'] ?? null, auth()->user());
                        $ok++;
                    } catch (InvalidArgumentException) {
                        $skipped[] = $order->order_no;
                    }
                }
                Notification::make()
                    ->title("{$ok} order(s) updated")
                    ->body($skipped ? 'Skipped (not allowed from current status): '.implode(', ', $skipped) : null)
                    ->{$skipped ? 'warning' : 'success'}()
                    ->send();
            });
    }
}
