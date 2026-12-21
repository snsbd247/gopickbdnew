<?php

namespace App\Filament\Resources\CustomerGroupResource\Pages;

use App\Filament\Resources\CustomerGroupResource;
use App\Models\CustomerGroup;
use Filament\Actions;
use Filament\Resources\Pages\ManageRecords;

class ManageCustomerGroups extends ManageRecords
{
    protected static string $resource = CustomerGroupResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()->label('New group')
                ->after(fn (CustomerGroup $record) => $record->is_default ? CustomerGroup::whereKeyNot($record->id)->update(['is_default' => false]) : null),
        ];
    }
}
