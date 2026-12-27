<?php

namespace App\Filament\Resources\GarageServiceResource\Pages;

use App\Filament\Resources\GaragePackageResource;
use App\Filament\Resources\GarageServiceResource;
use App\Filament\Support\NrListPage;
use App\Models\GaragePackage;
use App\Models\GarageService;
use Filament\Resources\Pages\ManageRecords;

class ManageGarageServices extends ManageRecords
{
    use NrListPage;

    protected static string $resource = GarageServiceResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Work list', 'subtitle' => 'The work you do and the usual labour price', 'icon' => 'heroicon-o-queue-list', 'unit' => 'works', 'search' => 'Search work...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            ['label' => 'Packages', 'icon' => 'heroicon-o-gift', 'url' => GaragePackageResource::getUrl()],
            GarageServiceResource::canCreate() ? ['label' => 'Add work', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true] : null,
        ]));
    }

    public function nrCards(): array
    {
        return [['In use', GarageService::where('is_active', true)->count(), 'blue', 'heroicon-o-queue-list', null], ['Packages', GaragePackage::where('is_active', true)->count(), 'pink', 'heroicon-o-gift', null]];
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
