<?php

namespace App\Filament\Resources\RentalResource\Pages;

use App\Filament\Resources\RentalResource;
use App\Filament\Support\RunsService;
use App\Services\Rentals\Rentals;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateRental extends CreateRecord
{
    use RunsService;

    protected static string $resource = RentalResource::class;
    protected static bool $canCreateAnother = false;
    protected static ?string $title = 'New rental';

    protected function handleRecordCreation(array $data): Model
    {
        return $this->go('rentals', 'create', fn () => app(Rentals::class)->save(null, $data, auth()->user()));
    }

    protected function getRedirectUrl(): string
    {
        return RentalResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
