<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\AttendanceSheet;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Services\Hrm\AttendanceMonth;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\SimpleXlsx;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** মাসের হাজিরা রিপোর্ট (v1.54.0): A4 landscape / ?format=xlsx; পেজের ফিল্টারগুলোই চলে */
class AttendancePrintController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, AttendanceMonth $svc)
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(AttendanceSheet::canAccess(), 403);

        $month = AttendanceMonth::month((string) $request->query('month'));
        $start = Carbon::parse($month.'-01');
        $dept = (int) $request->query('dept') ?: null;
        $q = mb_substr((string) $request->query('q'), 0, 60);
        $data = $svc->build($month, AttendanceMonth::staff($start->toDateString(), $start->copy()->endOfMonth()->toDateString(), $q, $dept)->get());
        $label = $start->format('F Y').($dept ? ' · '.Department::find($dept)?->name : '');

        if ($request->query('format') === 'xlsx') {
            $bin = SimpleXlsx::build(AttendanceMonth::matrix($data, 'Attendance '.$label.' · '.Brand::name()), 'Attendance');

            return response()->streamDownload(fn () => print ($bin), 'attendance-'.$month.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->view('print.attendance-month', $data + [
            'label' => $label, 'xlsx' => route('admin.attendance.month', array_filter(['month' => $month, 'dept' => $dept, 'q' => $q]) + ['format' => 'xlsx']),
            'site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $settings->get('general.phone'), 'address' => $settings->get('general.address_en')],
        ]);
    }
}
