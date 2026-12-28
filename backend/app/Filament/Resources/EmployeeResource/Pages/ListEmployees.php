<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListEmployees extends ListRecords
{
    use NrListPage;

    protected static string $resource = EmployeeResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Employees', 'subtitle' => 'Staff, their job, salary structure and login', 'icon' => 'heroicon-o-identification', 'unit' => 'employees', 'search' => 'Search name, ID or phone...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Attendance', 'icon' => 'heroicon-o-calendar-days', 'url' => \App\Filament\Pages\AttendanceSheet::getUrl()],
            ['label' => 'Payroll', 'icon' => 'heroicon-o-banknotes', 'url' => \App\Filament\Resources\PayrollRunResource::getUrl()],
            ['label' => 'Add Employee', 'icon' => 'heroicon-o-plus', 'url' => EmployeeResource::getUrl('create'), 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        $active = Employee::where('status', 'active');
        $today = now()->toDateString();

        return array_values(array_filter([
            ['Active staff', (clone $active)->count(), 'pink', 'heroicon-o-user-group', 'active'],
            ['Present today', Attendance::whereDate('date', $today)->whereIn('status', ['present', 'late', 'half_day'])->count(), 'green', 'heroicon-o-check-circle', null],
            ['On leave today', Attendance::whereDate('date', $today)->where('status', 'leave')->count(), 'blue', 'heroicon-o-sun', null],
            ['Leave requests', LeaveRequest::where('status', 'pending')->count(), 'amber', 'heroicon-o-inbox', null],
            EmployeeResource::seesPay() ? ['Monthly payroll', Ui::money((clone $active)->get()->sum(fn ($e) => $e->grossSalary())), 'purple', 'heroicon-o-banknotes', null] : null,
            ['Left', Employee::where('status', '!=', 'active')->count(), 'red', 'heroicon-o-arrow-right-on-rectangle', 'left'],
        ]));
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'left' ? $q->where('status', '!=', 'active') : $q->where('status', 'active');
    }

    public function nrFilters(): array
    {
        return [
            'department' => ['All departments', Department::orderBy('name')->pluck('name', 'id')->all()],
            'status' => ['All statuses', Employee::STATUSES],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('department'), fn ($q, $v) => $q->where('department_id', $v));
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'employee_code', 'phone'];
    }
}
