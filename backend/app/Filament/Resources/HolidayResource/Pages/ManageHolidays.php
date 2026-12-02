<?php

namespace App\Filament\Resources\HolidayResource\Pages;

use App\Filament\Resources\HolidayResource;
use App\Filament\Support\NrListPage;
use App\Models\Holiday;
use Filament\Resources\Pages\ManageRecords;

class ManageHolidays extends ManageRecords
{
    use NrListPage;

    protected static string $resource = HolidayResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Holidays', 'subtitle' => 'Public and office holidays — not counted as working days', 'icon' => 'heroicon-o-calendar', 'unit' => 'holidays', 'search' => 'Search holiday...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Employees', 'icon' => 'heroicon-o-identification', 'url' => \App\Filament\Resources\EmployeeResource::getUrl()],
            ['label' => 'Add Holiday', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        return [
            ['This year', Holiday::whereYear('date', now()->year)->count(), 'pink', 'heroicon-o-calendar', null],
            ['Coming up', Holiday::where('date', '>=', now()->toDateString())->count(), 'green', 'heroicon-o-sun', null],
            ['Weekly off', implode(', ', array_map('ucfirst', \App\Services\Hrm\HrService::weeklyOff())), 'blue', 'heroicon-o-calendar-days', null],
        ];
    }
}
