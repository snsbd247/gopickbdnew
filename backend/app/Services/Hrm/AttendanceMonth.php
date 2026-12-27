<?php

namespace App\Services\Hrm;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * মাসের হাজিরা (v1.54.0, মালিক 2026-12-27: "monthly Report nai. daily ta dekhacche"):
 * কর্মী × দিন, সাথে মোট (উপস্থিত, দেরি, আগে বের, অনুপস্থিত, ছুটি, ঘণ্টা)। পেজ, A4 আর Excel তিন জায়গায় এই একই হিসাব।
 * দেরি আর ওভারটাইম গোনার নিয়ম বেতনেরটাই (HrService)।
 */
class AttendanceMonth
{
    /** code => [লেখা, পুরো নাম] */
    public const CODES = [
        'present' => ['P', 'Present'], 'late' => ['L', 'Late'], 'half_day' => ['½', 'Half day'], 'absent' => ['A', 'Absent'], 'leave' => ['Lv', 'Leave'],
        'holiday' => ['H', 'Holiday'], 'off' => ['W', 'Weekly off'], 'none' => ['?', 'Not marked'], 'blank' => ['', ''],
    ];

    public function __construct(private HrService $hr, private Roster $roster) {}

    /** ঠিক মাস (YYYY-MM), না হলে চলতি মাস */
    public static function month(?string $m): string
    {
        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string) $m) ? (string) $m : now()->format('Y-m');
    }

    /** ওই সময়ে চাকরিতে ছিল এমন কর্মী; নাম, কোড বা মোবাইল আর বিভাগ ধরে ছাঁকা */
    public static function staff(string $from, string $to, ?string $q = null, ?int $department = null): Builder
    {
        $q = trim((string) $q);
        $like = '%'.addcslashes($q, '%_\\').'%';

        return Employee::with(['designation', 'department'])->where('joining_date', '<=', $to)
            ->where(fn ($w) => $w->where('status', 'active')->orWhere('exit_date', '>=', $from))
            ->when($department, fn ($w) => $w->where('department_id', $department))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('employee_code', 'like', $like)->orWhere('phone', 'like', $like)))
            ->orderBy('name');
    }

    /**
     * @param  Collection<int, Employee>  $staff
     * @return array{days: array<int, array{date: string, d: int, dow: string, off: bool}>, rows: array<int, array<string, mixed>>}
     */
    public function build(string $month, Collection $staff): array
    {
        $start = Carbon::parse($month.'-01')->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        [$from, $to, $today] = [$start->toDateString(), $end->toDateString(), now()->toDateString()];
        $ids = $staff->modelKeys();

        $this->roster->load($ids, $from, $to);
        $holidays = Holiday::whereBetween('date', [$from, $to])->get()->mapWithKeys(fn ($h) => [$h->date->toDateString() => $h->name])->all();
        $marks = Attendance::whereIn('employee_id', $ids)->whereBetween('date', [$from, $to])->get()->groupBy('employee_id');
        $leaves = LeaveRequest::with('type')->whereIn('employee_id', $ids)->where('status', 'approved')->where('from_date', '<=', $to)->where('to_date', '>=', $from)->get()->groupBy('employee_id');

        $days = [];
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $days[] = ['date' => $d->toDateString(), 'd' => $d->day, 'dow' => $d->format('D'), 'off' => $this->hr->isOff($d, array_keys($holidays))];
        }

        $rows = [];
        foreach ($staff as $e) {
            $mine = $marks->get($e->id, collect())->keyBy(fn ($a) => $a->date->toDateString());
            $cells = [];
            $sum = ['present' => 0.0, 'late' => 0, 'early' => 0, 'half_day' => 0, 'absent' => 0, 'leave' => 0, 'none' => 0, 'minutes' => 0];
            foreach ($days as $day) {
                $c = $this->cell($e, $day, $mine->get($day['date']), $holidays, $leaves->get($e->id, collect()), $today);
                $cells[$day['date']] = $c;
                $sum['present'] += match ($c['code']) { 'present', 'late' => 1, 'half_day' => .5, default => 0 };
                foreach (['late', 'half_day', 'absent', 'leave', 'none'] as $k) {
                    $sum[$k] += $c['code'] === $k ? 1 : 0;
                }
                $sum['early'] += $c['early'] > 0 ? 1 : 0;
                $sum['minutes'] += $c['minutes'];
            }
            $rows[$e->id] = ['employee' => $e, 'cells' => $cells, 'sum' => $sum + ['overtime' => HrService::overtimeHours($mine->values())]];
        }

        return ['days' => $days, 'rows' => $rows];
    }

    /** @return array{code: string, in: string, out: string, late: int, early: int, minutes: int, note: string} */
    private function cell(Employee $e, array $day, ?Attendance $a, array $holidays, Collection $leaves, string $today): array
    {
        $c = ['code' => 'blank', 'in' => '', 'out' => '', 'late' => 0, 'early' => 0, 'minutes' => 0, 'note' => ''];
        $date = $day['date'];
        $shift = $this->roster->shiftFor($e->id, $date);

        if ($a) {
            $c['code'] = $a->status;
            $c['in'] = $a->check_in ? substr((string) $a->check_in, 0, 5) : '';
            $c['out'] = $a->check_out ? substr((string) $a->check_out, 0, 5) : '';
            $c['note'] = (string) $a->note;
            if (in_array($a->status, ['present', 'late', 'half_day'], true)) {
                // অর্ধদিবসে দেরি বা আগে বের হওয়া গোনা হয় না (বেতনেও না)
                $c['late'] = $a->status === 'half_day' ? 0 : HrService::lateMinutes($c['in'], $shift);
                $c['early'] = $a->status === 'half_day' ? 0 : HrService::earlyMinutes($c['out'], $date, $shift);
                $c['minutes'] = self::worked($c['in'], $c['out'], (bool) $shift?->overnight());
                if ($a->status === 'present' && $c['late'] > 0) {
                    $c['code'] = 'late'; // বেতনের হিসাবেও এভাবেই গোনে (HrService::lateDays)
                }
            }

            return $c;
        }
        if (($e->joining_date && $date < $e->joining_date->toDateString()) || ($e->exit_date && $date > $e->exit_date->toDateString())) {
            return $c;
        }
        if ($shift ? $shift->off : $day['off']) {
            return ['code' => isset($holidays[$date]) && ! $shift ? 'holiday' : 'off', 'note' => $holidays[$date] ?? ''] + $c;
        }
        if ($l = $leaves->first(fn ($l) => $date >= $l->from_date->toDateString() && $date <= $l->to_date->toDateString())) {
            return ['code' => 'leave', 'note' => (string) $l->type?->name] + $c;
        }

        // আজকের দিন এখনো শেষ হয়নি, তাই "Not marked" শুধু গত দিনের জন্য
        return ['code' => $date < $today ? 'none' : 'blank'] + $c;
    }

    /** কত মিনিট অফিসে; Out না থাকলে বা উল্টো হলে ০ (রাতের শিফটে ভোরের Out = পরদিন) */
    private static function worked(string $in, string $out, bool $overnight): int
    {
        if ($in === '' || $out === '') {
            return 0;
        }
        $m = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $d = $m($out) - $m($in);

        return $d < 0 && $overnight ? $d + 1440 : max(0, $d);
    }

    public static function hours(int $minutes): string
    {
        return $minutes ? intdiv($minutes, 60).':'.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) : '—';
    }

    /** Excel-এর সারি: মোট আগে, তারপর প্রতিটা দিন */
    public static function matrix(array $data, string $title): array
    {
        $out = [[$title], ['Employee ID', 'Name', 'Department', 'Present', 'Late', 'Early out', 'Half day', 'Absent', 'Leave', 'Not marked', 'Hours', 'Overtime hours', ...array_map(fn ($d) => $d['d'].' '.$d['dow'], $data['days'])]];
        foreach ($data['rows'] as $r) {
            [$e, $s] = [$r['employee'], $r['sum']];
            $out[] = [$e->employee_code, $e->name, $e->department?->name ?? '', $s['present'], $s['late'], $s['early'], $s['half_day'], $s['absent'], $s['leave'], $s['none'], round($s['minutes'] / 60, 2), $s['overtime'],
                ...array_values(array_map(fn ($c) => trim(self::CODES[$c['code']][0].' '.($c['in'] ? $c['in'].($c['out'] ? '-'.$c['out'] : '') : '')), $r['cells']))];
        }
        $out[] = ['', 'P = Present, L = Late, ½ = Half day, A = Absent, Lv = Leave, H = Holiday, W = Weekly off, ? = Not marked'];

        return $out;
    }
}
