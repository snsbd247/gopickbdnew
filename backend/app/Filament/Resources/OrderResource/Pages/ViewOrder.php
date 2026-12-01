<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\ChangeStatusAction;
use App\Models\Order;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            \App\Filament\Support\LogCallAction::page(),
            \App\Filament\Support\CourierActions::sendPage(),
            \App\Filament\Support\CourierActions::fraudPage(),
            ChangeStatusAction::page(),
            Actions\Action::make('invoice')->icon('heroicon-o-printer')->color('gray')
                ->url(fn (Order $record) => route('admin.invoices', ['ids' => $record->id]))->openUrlInNewTab(),
            Actions\Action::make('refund')->label('Refund bKash')->icon('heroicon-o-receipt-refund')->color('danger')
                ->visible(fn (Order $record) => auth()->user()?->isSuperAdmin() && $record->payments()->where('status', 'completed')->exists())
                ->requiresConfirmation()
                ->form([
                    \Filament\Forms\Components\Select::make('payment_id')->label('Payment')->required()
                        ->options(fn (Order $record) => $record->payments()->where('status', 'completed')->get()
                            ->mapWithKeys(fn ($p) => [$p->id => '৳'.number_format((float) $p->amount).' · '.$p->trx_id])),
                    \Filament\Forms\Components\TextInput::make('reason')->required()->maxLength(200),
                ])
                ->action(function (Order $record, array $data) {
                    try {
                        app(\App\Services\Payment\BkashPaymentService::class)->refund($record->payments()->findOrFail($data['payment_id']), $data['reason'], auth()->id());
                        \Filament\Notifications\Notification::make()->title('Refunded')->success()->send();
                    } catch (\Throwable $e) {
                        \Filament\Notifications\Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
            Actions\EditAction::make()
                ->visible(fn (Order $record) => in_array($record->status, OrderResource::EDITABLE_STATUSES, true)),
        ];
    }
}
