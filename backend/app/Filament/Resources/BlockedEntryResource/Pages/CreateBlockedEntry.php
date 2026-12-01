<?php

namespace App\Filament\Resources\BlockedEntryResource\Pages;

use App\Filament\Resources\BlockedEntryResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateBlockedEntry extends CreateRecord
{
    protected static string $resource = BlockedEntryResource::class;
}
