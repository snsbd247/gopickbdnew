<?php

namespace App\Filament\Resources\VehicleResource\Pages;

use App\Filament\Resources\GarageJobResource;
use App\Filament\Resources\VehicleResource;
use App\Models\RepairJob;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Support\Collection;

/** এক গাড়ির পুরো ইতিহাস */
class ViewVehicle extends ViewRecord
{
    protected static string $resource = VehicleResource::class;
    protected static string $view = 'filament.garage.vehicle';

    public function getTitle(): string
    {
        return $this->record->plate;
    }

    public function jobs(): Collection
    {
        return RepairJob::whereHas('card', fn ($q) => $q->where('vehicle_id', $this->record->id))->with(['card', 'works', 'parts', 'order'])->latest('id')->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('openCard')->label('New job card')->icon('heroicon-o-plus')->visible(fn () => GarageJobResource::canCreate())
                ->url(fn () => GarageJobResource::getUrl('create').'?plate='.urlencode($this->record->plate)),
            Actions\EditAction::make(),
        ];
    }
}
