<?php

namespace App\Filament\Resources\EmployeeResource\Pages;

use App\Filament\Resources\EmployeeResource;
use App\Filament\Resources\StaffTaskResource;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Models\SalaryPayment;
use App\Models\StaffTask;
use App\Services\Hrm\HrService;
use App\Services\Hrm\TaskService;
use App\Support\Permissions;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;

/**
 * স্টাফের প্রোফাইল (v1.43.0, মালিক 2026-12-26): এক পাতায় হাজিরা, ছুটি, বেতন/পে স্লিপ/পেমেন্ট, অগ্রিম, কাজ।
 * বেতনের ট্যাব শুধু Payroll পার্মিশনে।
 */
class ViewEmployee extends Page
{
    use InteractsWithRecord;

    protected static string $resource = EmployeeResource::class;
    protected static string $view = 'filament.pages.employee-profile';

    #[Url]
    public string $tab = 'overview';

    #[Url]
    public string $month = '';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
        if (! preg_match('/^\d{4}-\d{2}$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
        $this->setTab($this->tab);
    }

    public function getTitle(): string
    {
        return $this->record->name;
    }

    public function canSeePay(): bool
    {
        return Permissions::allows(auth()->user(), 'payroll');
    }

    public function tabs(): array
    {
        return array_filter([
            'overview' => 'Overview', 'attendance' => 'Attendance', 'leave' => 'Leave',
            'salary' => $this->canSeePay() ? 'Salary & payslips' : null,
            'history' => $this->canSeePay() ? 'Salary history' : null,
            'advances' => $this->canSeePay() ? 'Advances' : null,
            'tasks' => 'Tasks',
        ]);
    }

    public function setTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, $this->tabs()) ? $tab : 'overview';
    }

    /** ব্রাউজার থেকে সরাসরি ট্যাব বদলালেও অনুমতি দেখা হয় */
    public function updatedTab(): void
    {
        $this->setTab($this->tab);
    }

    public function shiftMonth(int $by): void
    {
        $this->month = Carbon::parse($this->month.'-01')->addMonths($by)->format('Y-m');
    }

    public function monthRows()
    {
        $start = Carbon::parse($this->month.'-01');

        return $this->record->attendances()->whereBetween('date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])->orderBy('date')->get();
    }

    /** ওভারভিউয়ের সংখ্যাগুলো */
    public function stats(): array
    {
        $e = $this->record;
        $rows = $e->attendances()->whereBetween('date', [now()->startOfMonth()->toDateString(), now()->toDateString()])->get();
        $leaveYear = (float) LeaveRequest::where('employee_id', $e->id)->where('status', 'approved')->whereYear('from_date', now()->year)->sum('days');

        return [
            'present' => $rows->whereIn('status', ['present', 'late'])->count() + 0.5 * $rows->where('status', 'half_day')->count(),
            'late' => HrService::lateDays($rows),
            'absent' => $rows->where('status', 'absent')->count(),
            'leave_year' => $leaveYear,
            'advance' => ! $this->canSeePay() ? 0.0 : round((float) $e->advances()->where('status', 'open')->sum('remaining'), 2),
            'open_tasks' => $e->tasks()->open()->count(),
            'overdue' => $e->tasks()->overdue()->count(),
            'due_pay' => ! $this->canSeePay() ? 0.0 : round((float) $e->payslips()->whereHas('run', fn ($q) => $q->where('status', '!=', 'draft'))->get()->sum(fn (Payslip $p) => $p->due()), 2),
        ];
    }

    /** @return array<int, array{0: LeaveType, 1: float, 2: ?float}> ধরন, এ বছর নেয়া, বাকি */
    public function leaveSummary(): array
    {
        $hr = app(HrService::class);

        return LeaveType::orderBy('name')->get()->map(fn (LeaveType $t) => [$t,
            (float) LeaveRequest::where('employee_id', $this->record->id)->where('leave_type_id', $t->id)->where('status', 'approved')->whereYear('from_date', now()->year)->sum('days'),
            $hr->leaveBalance($this->record, $t)])->all();
    }

    public function leaves()
    {
        return LeaveRequest::with('type')->where('employee_id', $this->record->id)->latest('from_date')->limit(100)->get();
    }

    public function payslips()
    {
        abort_unless($this->canSeePay(), 403); // Livewire: পাবলিক মেথড ব্রাউজার থেকেও ডাকা যায়

        return Payslip::with('run')->where('employee_id', $this->record->id)->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->orderByDesc('payroll_runs.month')->select('payslips.*')->limit(36)->get();
    }

    public function payments()
    {
        abort_unless($this->canSeePay(), 403);

        return SalaryPayment::with(['payslip.run', 'account'])->where('employee_id', $this->record->id)->latest('paid_on')->latest('id')->limit(100)->get();
    }

    public function salaryChanges()
    {
        abort_unless($this->canSeePay(), 403);

        return \App\Models\SalaryChange::with('creator')->where('employee_id', $this->record->id)->latest('changed_on')->latest('id')->limit(100)->get();
    }

    public function tasks()
    {
        return StaffTask::with('assigner')->where('employee_id', $this->record->id)
            ->orderByRaw("CASE WHEN status IN ('todo','in_progress') THEN 0 ELSE 1 END")->latest('id')->limit(100)->get();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')->label('All employees')->color('gray')->url(EmployeeResource::getUrl()),
            Action::make('task')->label('Give a task')->icon('heroicon-o-clipboard-document-list')->color('gray')
                ->visible(fn () => StaffTaskResource::canCreate() && $this->record->status === 'active')
                ->fillForm(fn () => ['employee_id' => $this->record->id, 'priority' => 'normal'])
                ->form(fn (\Filament\Forms\Form $form) => StaffTaskResource::form($form))
                ->action(function (array $data) {
                    app(TaskService::class)->create($data, auth()->user());
                    Notification::make()->title('Task given')->success()->send();
                    $this->tab = 'tasks';
                }),
            Action::make('raise')->label('Change salary')->icon('heroicon-o-arrow-trending-up')->color('gray')
                ->visible(fn () => $this->canSeePay() && EmployeeResource::canEdit($this->record) && $this->record->status === 'active')
                ->modalDescription(fn () => 'Now '.\App\Filament\Support\Ui::money($this->record->grossSalary()).' a month. Payroll uses the new salary the next time you run or rebuild a month.')
                ->fillForm(fn () => $this->record->only(\App\Models\Employee::SALARY_FIELDS) + ['salary_from' => now()->toDateString()])
                ->form([
                    \Filament\Forms\Components\Grid::make(2)->schema([
                        ...collect(['basic_salary' => 'Basic', 'house_rent' => 'House rent', 'medical' => 'Medical', 'conveyance' => 'Conveyance', 'other_allowance' => 'Other allowance'])
                            ->map(fn ($label, $f) => \Filament\Forms\Components\TextInput::make($f)->label($label)->numeric()->minValue(0)->required()->prefix('৳'))->values()->all(),
                        \Filament\Forms\Components\DatePicker::make('salary_from')->label('New salary from')->required()->native(false),
                    ]),
                    \Filament\Forms\Components\TextInput::make('salary_reason')->label('Why the salary changed')->maxLength(200)->placeholder('Yearly increment'),
                ])
                ->action(function (array $data) {
                    abort_unless($this->canSeePay() && EmployeeResource::canEdit($this->record), 403);
                    $this->record->fill(array_intersect_key($data, array_flip(\App\Models\Employee::SALARY_FIELDS)));
                    if (! $this->record->isDirty(\App\Models\Employee::SALARY_FIELDS)) {
                        Notification::make()->title('Nothing changed')->warning()->send();

                        return;
                    }
                    $this->record->salaryReason = $data['salary_reason'] ?? null;
                    $this->record->salaryFrom = $data['salary_from'];
                    $this->record->save();
                    Notification::make()->title('Salary changed')->success()->send();
                    $this->tab = 'history';
                }),
            Action::make('edit')->label('Edit')->icon('heroicon-o-pencil-square')
                ->visible(fn () => EmployeeResource::canEdit($this->record))
                ->url(fn () => EmployeeResource::getUrl('edit', ['record' => $this->record])),
        ];
    }
}
