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
        return Attendance::where('employee_id', self::me()?->id)->whereDate('date', now()->toDateString())->first();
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
