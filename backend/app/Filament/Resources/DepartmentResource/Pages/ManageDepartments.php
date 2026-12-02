<?php

namespace App\Filament\Resources\DepartmentResource\Pages;

use App\Filament\Resources\DepartmentResource;
use App\Filament\Support\NrListPage;
use App\Models\Department;
use Filament\Resources\Pages\ManageRecords;

class ManageDepartments extends ManageRecords
{
    use NrListPage;

    protected static string $resource = DepartmentResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Departments', 'subtitle' => 'Sales, packing, delivery, office …', 'icon' => 'heroicon-o-building-office', 'unit' => 'departments', 'search' => 'Search...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Employees', 'icon' => 'heroicon-o-identification', 'url' => \App\Filament\Resources\EmployeeResource::getUrl()],
            ['label' => 'Add Department', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        return [
            ['Departments', Department::count(), 'pink', 'heroicon-o-building-office', null],
            ['With staff', Department::has('employees')->count(), 'green', 'heroicon-o-user-group', null],
        ];
    }
}
