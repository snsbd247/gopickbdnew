<?php

namespace App\Filament\Resources\RepairJobResource\Pages;

use App\Filament\Resources\RepairJobResource;
use App\Services\Repair\Repairs;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

class CreateRepairJob extends CreateRecord
{
    protected static string $resource = RepairJobResource::class;
    protected static ?string $title = 'New repair job';
    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(Repairs::class)->save(null, $data, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }
    }

    protected function getRedirectUrl(): string
    {
        return RepairJobResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->getRecord()->job_no.' saved — print the job card';
    }
}
