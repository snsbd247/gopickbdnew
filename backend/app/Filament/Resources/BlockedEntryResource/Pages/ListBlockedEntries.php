<?php

namespace App\Filament\Resources\BlockedEntryResource\Pages;

use App\Filament\Resources\BlockedEntryResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListBlockedEntries extends ListRecords
{
    protected static string $resource = BlockedEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
