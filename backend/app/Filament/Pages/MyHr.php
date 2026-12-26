<?php

namespace App\Filament\Pages;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Payslip;
use App\Services\Hrm\HrService;
use App\Support\Modules;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;

/** "My HR" (ফেজ ১৪): লগইনের সাথে যুক্ত কর্মী নিজে চেক-ইন/আউট, ছুটির আবেদন, নিজের payslip */
class MyHr extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-user-circle';
    protected static ?string $title = 'My HR';
    protected static ?string $slug = 'hr/me';
    protected static string $view = 'filament.pages.my-hr';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Modules::enabled('hrm') && (bool) self::me();
    }

    public static function me(): ?Employee
    {
        $u = auth()->user();

        return $u ? Employee::where('user_id', $u->id)->where('status', 'active')->first() : null;
    }

    public function today(): ?Attendance
    {
        $me = self::me();

        // রাতের শিফটে ভোরে = আগের দিনের হাজিরা
        return $me ? Attendance::where('employee_id', $me->id)->whereDate('date', app(\App\Services\Hrm\Roster::class)->workDate($me->id, now()))->first() : null;
    }

    /** আজ থেকে ১৪ দিনের রোস্টার (v1.47.0): [তারিখ, শিফট|null] */
    public function roster(): array
    {
        $r = app(\App\Services\Hrm\Roster::class);
        if (! $r->enabled() || ! ($me = self::me())) {
            return [];
        }
        $days = array_map(fn ($i) => [now()->addDays($i), $r->shiftFor($me->id, now()->addDays($i))], range(0, 13));

        return array_filter(array_column($days, 1)) ? $days : [];
    }

    /** নিজের এই মাসের বিক্রি আর কমিশন (চালু থাকলে) */
    public function commission(): ?array
    {
        $me = self::me();
        if (! $me?->user_id || ! \App\Services\Hrm\Commissions::on()) {
            return null;
        }
        $row = app(\App\Services\Hrm\Commissions::class)->month(now()->format('Y-m'), [$me])[$me->id] ?? null;

        return $row && ($row['sales'] > 0 || $row['returns'] > 0 || $row['amount'] > 0) ? $row : null;
    }

    public function check(): void
    {
        try {
            $a = app(HrService::class)->selfCheck(auth()->user());
            Notification::make()->title($a->check_out ? 'Checked out at '.substr($a->check_out, 0, 5) : 'Checked in at '.substr($a->check_in, 0, 5))->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function leaves()
    {
        return LeaveRequest::with('type')->where('employee_id', self::me()?->id)->latest('id')->limit(10)->get();
    }

    public function balances(): array
    {
        $me = self::me();
        $hr = app(HrService::class);

        return LeaveType::where('is_active', true)->get()->map(fn ($t) => [$t->name, $hr->leaveBalance($me, $t)])->all();
    }

    public function payslips()
    {
        return Payslip::with('run')->where('employee_id', self::me()?->id)->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))
            ->latest('id')->limit(12)->get();
    }

    /** আমাকে দেয়া কাজ (v1.43.0): খোলা কাজ আগে, তারপর শেষ হওয়াগুলো */
    public function tasks()
    {
        return \App\Models\StaffTask::with('assigner')->where('employee_id', self::me()?->id)
            ->orderByRaw("CASE WHEN status IN ('todo','in_progress') THEN 0 ELSE 1 END")->orderByRaw('due_date IS NULL')->orderBy('due_date')->latest('id')->limit(30)->get();
    }

    private function myTask(int $id): \App\Models\StaffTask
    {
        return \App\Models\StaffTask::where('employee_id', self::me()?->id)->findOrFail($id);
    }

    public function setTaskStatus(int $id, string $status): void
    {
        if (! in_array($status, ['todo', 'in_progress', 'done'], true)) {
            return; // বাতিল শুধু যিনি কাজ দিয়েছেন
        }
        try {
            app(\App\Services\Hrm\TaskService::class)->setStatus($this->myTask($id), $status, auth()->user());
            Notification::make()->title('Task: '.\App\Models\StaffTask::STATUSES[$status])->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function taskAction(): Action
    {
        return Action::make('task')->label('Open')->link()
            ->modalHeading(fn (array $arguments) => $this->myTask((int) $arguments['id'])->title)->modalWidth('4xl')
            ->modalContent(fn (array $arguments) => view('filament.partials.staff-task-body', ['t' => $this->myTask((int) $arguments['id'])->load(['employee', 'assigner', 'events.user']), 'canEdit' => false]))
            ->form([Forms\Components\Textarea::make('body')->label('Add a comment')->rows(2)->maxLength(2000)])
            ->modalSubmitActionLabel('Save comment')
            ->action(function (array $data, array $arguments) {
                if (filled($data['body'] ?? null)) {
                    app(\App\Services\Hrm\TaskService::class)->comment($this->myTask((int) $arguments['id']), $data['body'], auth()->user());
                    Notification::make()->title('Comment added')->success()->send();
                }
            });
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('leave')->label('Ask for leave')->icon('heroicon-o-sun')
                ->form([
                    Forms\Components\Select::make('leave_type_id')->label('Type')->options(fn () => LeaveType::where('is_active', true)->pluck('name', 'id'))->required(),
                    Forms\Components\DatePicker::make('from')->required()->native(false)->minDate(now()->subDays(7)),
                    Forms\Components\DatePicker::make('to')->required()->native(false)->afterOrEqual('from'),
                    Forms\Components\Textarea::make('reason')->rows(2)->maxLength(500),
                ])
                ->action(function (array $data) {
                    try {
                        app(HrService::class)->requestLeave(self::me(), (int) $data['leave_type_id'], $data['from'], $data['to'], $data['reason'] ?? null);
                        Notification::make()->title('Leave request sent')->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
