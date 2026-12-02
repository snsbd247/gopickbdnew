<?php

namespace App\Filament\Resources\ReturnRequestResource\Pages;

use App\Filament\Resources\ReturnRequestResource;
use App\Models\Order;
use App\Services\Returns\ReturnService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CreateReturnRequest extends CreateRecord
{
    protected static string $resource = ReturnRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ReturnService::class)->create(Order::findOrFail($data['order_id']), $data['lines'] ?? [], $data['reason'],
                $data['reason_note'] ?? null, [], 'admin', 'customer', auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return ReturnRequestResource::getUrl('view', ['record' => $this->record]);
    }
}
