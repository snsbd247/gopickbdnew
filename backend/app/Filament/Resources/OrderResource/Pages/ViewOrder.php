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
            ChangeStatusAction::page(),
            Actions\Action::make('invoice')->icon('heroicon-o-printer')->color('gray')
                ->url(fn (Order $record) => route('admin.invoices', ['ids' => $record->id]))->openUrlInNewTab(),
            Actions\EditAction::make()
                ->visible(fn (Order $record) => in_array($record->status, OrderResource::EDITABLE_STATUSES, true)),
        ];
    }
}
