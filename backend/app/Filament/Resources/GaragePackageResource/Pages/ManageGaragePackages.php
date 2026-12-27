<?php

namespace App\Filament\Resources\GaragePackageResource\Pages;

use App\Filament\Resources\GaragePackageResource;
use App\Filament\Support\NrListPage;
use App\Models\GaragePackage;
use Filament\Resources\Pages\ManageRecords;

class ManageGaragePackages extends ManageRecords
{
    use NrListPage;

    protected static string $resource = GaragePackageResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Service packages', 'subtitle' => 'Several works and parts added to a job card with one press', 'icon' => 'heroicon-o-gift', 'unit' => 'packages', 'search' => 'Search package...'];
    }

    public function createAction(): \Filament\Actions\CreateAction
    {
        return \Filament\Actions\CreateAction::make()->modalWidth('4xl');
    }

    public function nrCards(): array
    {
        return [['In use', GaragePackage::where('is_active', true)->count(), 'pink', 'heroicon-o-gift', null]];
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
