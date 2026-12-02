<?php

namespace App\Filament\Resources\SalaryAdvanceResource\Pages;

use App\Filament\Resources\SalaryAdvanceResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\SalaryAdvance;
use Filament\Resources\Pages\ManageRecords;

class ManageSalaryAdvances extends ManageRecords
{
    use NrListPage;

    protected static string $resource = SalaryAdvanceResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Salary advances', 'subtitle' => 'Advances and loans to staff — installments are cut in payroll. Give one from Employees (⋯ banknote button).', 'icon' => 'heroicon-o-arrow-path', 'unit' => 'advances', 'search' => 'Search...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Employees', 'icon' => 'heroicon-o-identification', 'url' => \App\Filament\Resources\EmployeeResource::getUrl()],

        ];
    }

    public function nrCards(): array
    {
        return [
            ['Open advances', SalaryAdvance::where('status', 'open')->count(), 'amber', 'heroicon-o-arrow-path', null],
            ['Still to recover', Ui::money((float) SalaryAdvance::where('status', 'open')->sum('remaining')), 'red', 'heroicon-o-banknotes', null],
            ['Given this year', Ui::money((float) SalaryAdvance::whereYear('given_on', now()->year)->sum('amount')), 'blue', 'heroicon-o-calendar', null],
        ];
    }
}
