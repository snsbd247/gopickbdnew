<?php

namespace App\Filament\Resources\AppointmentServiceResource\Pages;

use App\Filament\Resources\AppointmentServiceResource;
use App\Filament\Support\NrListPage;
use App\Models\AppointmentService;
use Filament\Resources\Pages\ManageRecords;

class ManageAppointmentServices extends ManageRecords
{
    use NrListPage;

    protected static string $resource = AppointmentServiceResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Booking services', 'subtitle' => 'What customers can book, how long it takes and who does it', 'icon' => 'heroicon-o-queue-list', 'unit' => 'services', 'search' => 'Search service...'];
    }

    public function nrCards(): array
    {
        return [['In use', AppointmentService::where('is_active', true)->count(), 'blue', 'heroicon-o-queue-list', null], ['Online', AppointmentService::where('is_active', true)->where('is_online', true)->count(), 'green', 'heroicon-o-globe-alt', null]];
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
