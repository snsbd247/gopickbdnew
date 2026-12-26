<?php

namespace App\Filament\Resources\ShiftResource\Pages;

use App\Filament\Pages\ShiftRosterPage;
use App\Filament\Resources\ShiftResource;
use App\Filament\Support\NrListPage;
use App\Models\Shift;
use App\Services\Hrm\HrService;
use Filament\Resources\Pages\ManageRecords;

class ManageShifts extends ManageRecords
{
    use NrListPage;

    protected static string $resource = ShiftResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Shifts', 'subtitle' => 'Working times to choose from in the shift roster', 'icon' => 'heroicon-o-clock', 'unit' => 'shifts', 'search' => 'Search shift...'];
    }

    public function nrButtons(): array
    {
        return array_values(array_filter([
            ShiftRosterPage::canAccess() ? ['label' => 'Shift roster', 'icon' => 'heroicon-o-calendar-days', 'url' => ShiftRosterPage::getUrl()] : null,
            ['label' => 'Add Shift', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ]));
    }

    public function nrCards(): array
    {
        return [
            ['In use', Shift::where('is_active', true)->count(), 'green', 'heroicon-o-clock', null],
            ['Night shifts', Shift::all()->filter->overnight()->count(), 'purple', 'heroicon-o-moon', null],
            ['Usual hours', HrService::officeStart().'–'.HrService::officeEnd(), 'blue', 'heroicon-o-building-office', null],
        ];
    }
}
