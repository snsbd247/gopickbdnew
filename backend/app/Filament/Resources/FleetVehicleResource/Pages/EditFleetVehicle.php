<?php

namespace App\Filament\Resources\FleetVehicleResource\Pages;

use App\Filament\Resources\FleetVehicleResource;
use Filament\Resources\Pages\EditRecord;

class EditFleetVehicle extends EditRecord
{
    protected static string $resource = FleetVehicleResource::class;

    protected function getRedirectUrl(): string
    {
        return FleetVehicleResource::getUrl('view', ['record' => $this->record]);
    }
}
