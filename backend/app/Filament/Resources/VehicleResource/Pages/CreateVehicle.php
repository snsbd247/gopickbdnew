<?php

namespace App\Filament\Resources\VehicleResource\Pages;

use App\Filament\Resources\VehicleResource;
use App\Models\Vehicle;
use App\Services\Garage\Garage;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateVehicle extends CreateRecord
{
    protected static string $resource = VehicleResource::class;
    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        $v = new Vehicle($data);
        $v->customer_id = VehicleResource::ownerId($data);
        app(Garage::class)->saveServiceDue($v);

        return $v;
    }

    protected function getRedirectUrl(): string
    {
        return VehicleResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
