<?php

namespace App\Filament\Resources\PayrollRunResource\Pages;

use App\Filament\Resources\PayrollRunResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\SalaryAdvance;
use App\Services\Hrm\PayrollService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ListPayrollRuns extends ListRecords
{
    use NrListPage;

    protected static string $resource = PayrollRunResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Payroll', 'subtitle' => 'Monthly salaries: build → check overtime, bonus, deductions → approve → pay', 'icon' => 'heroicon-o-banknotes', 'unit' => 'months', 'search' => 'Search month (2026-12)...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Employees', 'icon' => 'heroicon-o-identification', 'url' => \App\Filament\Resources\EmployeeResource::getUrl()],
            ['label' => 'Run payroll', 'icon' => 'heroicon-o-plus', 'action' => 'runPayroll', 'solid' => true],
        ];
    }

    public function runPayrollAction(): Action
    {
        return Action::make('runPayroll')->label('Run payroll')
            ->form([Forms\Components\TextInput::make('month')->label('Month (YYYY-MM)')->required()->regex('/^\d{4}-\d{2}$/')
                ->default(now()->subMonthNoOverflow()->format('Y-m'))->helperText('Usually last month. Attendance and approved leave of that month are used.')])
            ->action(function (array $data) {
                try {
                    $run = app(PayrollService::class)->generate($data['month'], auth()->user());
                    $this->redirect(PayrollRunResource::getUrl('view', ['record' => $run]));
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function nrCards(): array
    {
        $last = PayrollRun::orderByDesc('month')->first();

        return [
            ['Last payroll', $last ? $last->label() : '—', 'pink', 'heroicon-o-calendar', null],
            ['Last net pay', Ui::money($last?->total_net ?? 0), 'green', 'heroicon-o-banknotes', null],
            ['To pay', Ui::money((float) PayrollRun::where('status', 'approved')->sum('total_net')), 'amber', 'heroicon-o-clock', 'approved'],
            ['Paid this year', Ui::money((float) PayrollRun::where('status', 'paid')->where('month', 'like', now()->year.'-%')->sum('total_net')), 'blue', 'heroicon-o-check-circle', 'paid'],
            ['Advances due', Ui::money((float) SalaryAdvance::where('status', 'open')->sum('remaining')), 'red', 'heroicon-o-arrow-path', null],
            ['Active staff', Employee::where('status', 'active')->count(), 'purple', 'heroicon-o-user-group', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $q->where('status', $card);
    }

    public function nrSearchColumns(): array
    {
        return ['month'];
    }
}
