<?php

namespace App\Filament\Resources\FleetVehicleResource\Pages;

use App\Filament\Resources\FleetVehicleResource;
use Filament\Resources\Pages\CreateRecord;

class CreateFleetVehicle extends CreateRecord
{
    protected static string $resource = FleetVehicleResource::class;
    protected static bool $canCreateAnother = false;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return $data + ['created_by' => auth()->id()];
    }

    protected function getRedirectUrl(): string
    {
        return FleetVehicleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
