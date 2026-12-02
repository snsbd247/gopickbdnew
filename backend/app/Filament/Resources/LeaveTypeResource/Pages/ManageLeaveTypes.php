<?php

namespace App\Filament\Resources\LeaveTypeResource\Pages;

use App\Filament\Resources\LeaveTypeResource;
use App\Filament\Support\NrListPage;
use App\Models\LeaveType;
use Filament\Resources\Pages\ManageRecords;

class ManageLeaveTypes extends ManageRecords
{
    use NrListPage;

    protected static string $resource = LeaveTypeResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Leave types', 'subtitle' => 'Casual, sick, annual, unpaid … and how many days per year', 'icon' => 'heroicon-o-tag', 'unit' => 'types', 'search' => 'Search...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Employees', 'icon' => 'heroicon-o-identification', 'url' => \App\Filament\Resources\EmployeeResource::getUrl()],
            ['label' => 'Add Leave Type', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        return [
            ['Leave types', LeaveType::where('is_active', true)->count(), 'pink', 'heroicon-o-tag', null],
            ['Paid', LeaveType::where('is_paid', true)->count(), 'green', 'heroicon-o-check-circle', null],
        ];
    }
}
