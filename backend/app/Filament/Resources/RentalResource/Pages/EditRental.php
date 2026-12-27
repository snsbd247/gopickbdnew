<?php

namespace App\Filament\Resources\RentalResource\Pages;

use App\Filament\Resources\RentalResource;
use App\Filament\Support\RunsService;
use App\Services\Rentals\Rentals;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditRental extends EditRecord
{
    use RunsService;

    protected static string $resource = RentalResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return $data + ['lines' => $this->record->lines()->get(['rental_item_id', 'qty'])->toArray()];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->go('rentals', 'edit', fn () => app(Rentals::class)->save($record, $data, auth()->user()));
    }

    protected function getRedirectUrl(): string
    {
        return RentalResource::getUrl('view', ['record' => $this->record]);
    }
}
