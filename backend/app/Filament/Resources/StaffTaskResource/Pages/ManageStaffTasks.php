<?php

namespace App\Filament\Resources\StaffTaskResource\Pages;

use App\Filament\Resources\StaffTaskResource;
use App\Filament\Support\NrListPage;
use App\Models\Employee;
use App\Models\StaffTask;
use App\Services\Hrm\TaskService;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageStaffTasks extends ManageRecords
{
    use NrListPage;

    protected static string $resource = StaffTaskResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Tasks', 'subtitle' => 'Work given to staff — status and history', 'icon' => 'heroicon-o-clipboard-document-list', 'unit' => 'tasks', 'search' => 'Search task or staff...'];
    }

    public function nrButtons(): array
    {
        return StaffTaskResource::canCreate() ? [['label' => 'Give a task', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true]] : [];
    }

    public function createAction(): \Filament\Actions\CreateAction
    {
        return \Filament\Actions\CreateAction::make()->label('Give a task')->modalHeading('Give a task')
            ->using(fn (array $data) => app(TaskService::class)->create($data, auth()->user()));
    }

    public function nrCards(): array
    {
        return [
            ['To do', StaffTask::where('status', 'todo')->count(), 'blue', 'heroicon-o-clipboard-document-list', 'todo'],
            ['In progress', StaffTask::where('status', 'in_progress')->count(), 'amber', 'heroicon-o-arrow-path', 'in_progress'],
            ['Overdue', StaffTask::overdue()->count(), 'pink', 'heroicon-o-exclamation-triangle', 'overdue'],
            ['Done this month', StaffTask::where('status', 'done')->where('completed_at', '>=', now()->startOfMonth())->count(), 'green', 'heroicon-o-check-circle', 'done_month'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'overdue' => $q->overdue(),
            'done_month' => $q->where('status', 'done')->where('completed_at', '>=', now()->startOfMonth()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All Status', StaffTask::STATUSES + ['open' => 'Not finished']],
            'employee' => ['All Staff', Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all()],
            'priority' => ['Any priority', StaffTask::PRIORITIES],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $v === 'open' ? $q->open() : $q->where('status', $v));
        $q->when($this->fv('employee'), fn ($q, $v) => $q->where('employee_id', (int) $v));
        $q->when($this->fv('priority'), fn ($q, $v) => $q->where('priority', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['title'];
    }
}
