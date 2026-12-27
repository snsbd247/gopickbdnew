<?php

namespace App\Filament\Resources\VehicleResource\Pages;

use App\Filament\Resources\VehicleResource;
use App\Services\Garage\Garage;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditVehicle extends EditRecord
{
    protected static string $resource = VehicleResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $c = $this->getRecord()->customer;

        return $data + ['owner_phone' => $c?->phone, 'owner_name' => $c?->name];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record->fill($data);
        $record->customer_id = VehicleResource::ownerId($data);
        app(Garage::class)->saveServiceDue($record);

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return VehicleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
