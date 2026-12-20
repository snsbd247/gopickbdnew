<?php

namespace App\Filament\Resources\SrRouteResource\Pages;

use App\Filament\Resources\SrRouteResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditSrRoute extends EditRecord
{
    protected static string $resource = SrRouteResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }
}
