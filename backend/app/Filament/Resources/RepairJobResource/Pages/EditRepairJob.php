<?php

namespace App\Filament\Resources\RepairJobResource\Pages;

use App\Filament\Resources\RepairJobResource;
use App\Services\Repair\Repairs;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class EditRepairJob extends EditRecord
{
    protected static string $resource = RepairJobResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(Repairs::class)->save($record, $data, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return RepairJobResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
