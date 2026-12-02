<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Filament\Resources\LeaveRequestResource;
use App\Filament\Support\NrListPage;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Hrm\HrService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ManageLeaveRequests extends ManageRecords
{
    use NrListPage;

    protected static string $resource = LeaveRequestResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Leave', 'subtitle' => 'Leave requests — approved days show on the attendance sheet and count in payroll', 'icon' => 'heroicon-o-sun', 'unit' => 'requests', 'search' => 'Search employee...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Holidays', 'icon' => 'heroicon-o-calendar', 'url' => \App\Filament\Resources\HolidayResource::getUrl()],
            ['label' => 'Add Leave', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function createAction(): Actions\CreateAction
    {
        return Actions\CreateAction::make()->using(function (array $data) {
            try {
                return app(HrService::class)->requestLeave(Employee::findOrFail($data['employee_id']), (int) $data['leave_type_id'], $data['from_date'], $data['to_date'], $data['reason'] ?? null);
            } catch (Throwable $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
                throw new Halt;
            }
        });
    }

    public function nrCards(): array
    {
        $today = now()->toDateString();

        return [
            ['Waiting', LeaveRequest::where('status', 'pending')->count(), 'amber', 'heroicon-o-inbox', 'pending'],
            ['On leave today', LeaveRequest::where('status', 'approved')->where('from_date', '<=', $today)->where('to_date', '>=', $today)->count(), 'blue', 'heroicon-o-sun', 'today'],
            ['Approved (year)', (float) LeaveRequest::where('status', 'approved')->whereYear('from_date', now()->year)->sum('days').' days', 'green', 'heroicon-o-check-circle', 'approved'],
            ['Leave types', LeaveType::where('is_active', true)->count(), 'purple', 'heroicon-o-tag', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $today = now()->toDateString();

        return match ($card) {
            'today' => $q->where('status', 'approved')->where('from_date', '<=', $today)->where('to_date', '>=', $today),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return ['status' => ['All statuses', LeaveRequest::STATUSES], 'type' => ['All types', LeaveType::pluck('name', 'id')->all()]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('type'), fn ($q, $v) => $q->where('leave_type_id', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['reason'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->whereHas('employee', fn ($e) => $e->where('name', 'like', $like)->orWhere('employee_code', 'like', $like));
    }
}
