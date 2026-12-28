<?php

namespace App\Services\Hrm;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\SalaryAdvance;
use App\Models\Shift;
use App\Models\User;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonInterface;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * HRM (ফেজ ১৪): কাজের দিন, হাজিরা (হাতে/ইমপোর্ট/নিজে), ছুটি, অগ্রিম।
 * সাপ্তাহিক ছুটি আর অফিস শুরুর সময় সেটিং থেকে (Settings → General → HR)।
 */
class HrService
{
    public const WEEKDAYS = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];

    /** @return string[] সাপ্তাহিক ছুটির দিন (ডিফল্ট শুক্রবার) */
    public static function weeklyOff(): array
    {
        $v = (string) app(SettingsRepository::class)->get('general.weekly_off', 'friday');

        return array_values(array_intersect(self::WEEKDAYS, array_map('trim', explode(',', strtolower($v))))) ?: ['friday'];
    }

    public function isOff(CarbonInterface $d, ?array $holidays = null): bool
    {
        $holidays ??= Holiday::whereDate('date', $d->toDateString())->pluck('date')->map->toDateString()->all();

        return in_array(strtolower($d->englishDayOfWeek), self::weeklyOff(), true) || in_array($d->toDateString(), $holidays, true);
    }

    /**
     * কর্মী দিলে তার রোস্টার আগে: শিফট থাকলে কাজের দিন (শুক্রবার হলেও), Off থাকলে ছুটি; রোস্টারে না থাকলে সাধারণ নিয়ম।
     *
     * @return string[] কাজের দিনের তারিখ (Y-m-d)
     */
    public function workingDates(CarbonInterface|string $from, CarbonInterface|string $to, ?Employee $e = null): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        if ($to->lt($from)) {
            return [];
        }
        $holidays = Holiday::whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->map(fn ($h) => $h->date->toDateString())->all();
        $out = [];
        foreach (CarbonPeriod::create($from, $to) as $d) {
            $s = $e ? app(Roster::class)->shiftFor($e->id, $d) : null;
            if ($s ? ! $s->off : ! $this->isOff($d, $holidays)) {
                $out[] = $d->toDateString();
            }
        }

        return $out;
    }

    // ---- হাজিরা ----

    public function mark(Employee $e, string $date, string $status, ?string $in = null, ?string $out = null, ?string $note = null, string $source = 'manual'): Attendance
    {
        if (! array_key_exists($status, Attendance::STATUSES)) {
            throw new RuntimeException('Unknown attendance status.');
        }

        return Attendance::updateOrCreate(['employee_id' => $e->id, 'date' => Carbon::parse($date)->toDateString()], [
            'status' => $status, 'check_in' => $in ?: null, 'check_out' => $out ?: null, 'note' => $note, 'source' => $source,
        ]);
    }

    public static function officeStart(): string
    {
        return (string) (app(SettingsRepository::class)->get('general.office_start') ?: '10:00');
    }

    /** অফিস শেষ — এর আগে বের হলে Early out (মালিক 2026-12-24) */
    public static function officeEnd(): string
    {
        return (string) (app(SettingsRepository::class)->get('general.office_end') ?: '18:00');
    }

    /** অফিস শুরুর কত মিনিট পর পর্যন্ত Late নয় (ডিফল্ট ১৫) */
    public static function lateGrace(): int
    {
        $v = app(SettingsRepository::class)->get('general.late_grace');

        return $v === null || $v === '' ? 15 : max(0, (int) $v);
    }

    /** অফিস শেষের কত মিনিট আগে পর্যন্ত Early out নয় (ডিফল্ট ০) */
    public static function earlyGrace(): int
    {
        return max(0, (int) app(SettingsRepository::class)->get('general.early_grace', 0));
    }

    /** সেদিনের শিফট (রোস্টার চালু থাকলে); null = সাধারণ অফিস সময় */
    public static function shiftOf(?int $employeeId, \DateTimeInterface|string|null $date): ?Shift
    {
        return $employeeId && $date ? app(Roster::class)->shiftFor($employeeId, $date) : null;
    }

    private static function minutesOf(string $hm): int
    {
        [$h, $m] = array_map('intval', array_pad(explode(':', $hm), 2, 0));

        return $h * 60 + $m;
    }

    /** শিফট শেষের কত মিনিট পরে বের হয়েছে (আগে হলে ঋণাত্মক); রাতের শিফটে ভোরের সময় = পরদিন */
    private static function afterEnd(string $out, ?Shift $s): int
    {
        $o = self::minutesOf($out);
        if ($s?->overnight()) {
            return ($o < self::minutesOf($s->start()) ? $o + 1440 : $o) - (self::minutesOf($s->end()) + 1440);
        }

        return $o - self::minutesOf($s ? $s->end() : self::officeEnd());
    }

    /** Late in: অফিস (বা সেদিনের শিফট) শুরুর কত মিনিট পরে এসেছে (ছাড়ের ভেতরে হলে ০)। Off দিনে এলে Late নয়। */
    public static function lateMinutes(?string $in, ?Shift $s = null): int
    {
        if (! $in || $s?->off) {
            return 0;
        }
        $d = self::minutesOf($in) - self::minutesOf($s ? $s->start() : self::officeStart());
        if ($s && ($s->overnight() || $s->start() < '04:00')) {
            $d += $d < -720 ? 1440 : ($d > 720 ? -1440 : 0); // মাঝরাত পেরোনো সময়
        }

        return $d > ($s ? $s->late_grace : self::lateGrace()) ? $d : 0;
    }

    /**
     * Early out: অফিস (বা শিফট) শেষের কত মিনিট আগে বের হয়েছে (ছাড়ের ভেতরে হলে ০)।
     * অফিস শেষ না হওয়া পর্যন্ত শেষ পাঞ্চ = "এখনো অফিসে" — Early out নয় (মালিক 2026-12-27)।
     */
    public static function earlyMinutes(?string $out, \DateTimeInterface|string|null $date = null, ?Shift $s = null): int
    {
        if (! $out || $s?->off) {
            return 0;
        }
        if ($date !== null) {
            $day = Carbon::parse($date)->toDateString();
            $end = $s ? $s->endsAt($day) : Carbon::parse($day.' '.self::officeEnd());
            if (now()->lt($end) && $day <= now()->toDateString()) {
                return 0;
            }
        }
        $d = -self::afterEnd($out, $s);

        return $d > ($s ? $s->early_grace : self::earlyGrace()) ? $d : 0;
    }

    /** ওভারটাইম অটো (v1.43.0, মালিক 2026-12-26): হাজিরার Out সময় অফিস শেষের পরে হলে ঘণ্টা নিজে থেকে payroll-এ */
    public static function overtimeAuto(): bool
    {
        return (bool) app(SettingsRepository::class)->get('general.overtime_auto', false);
    }

    /** অফিস শেষের পর অন্তত এত মিনিট থাকলে তবেই ওভারটাইম (ডিফল্ট ৩০) */
    public static function overtimeMin(): int
    {
        $v = app(SettingsRepository::class)->get('general.overtime_min');

        return $v === null || $v === '' ? 30 : max(0, (int) $v);
    }

    /** এক দিনের ওভারটাইম মিনিট: অফিস শেষের পরে যত মিনিট (ন্যূনতমের কম হলে ০) */
    public static function overtimeMinutes(?string $out, ?Shift $s = null): int
    {
        if (! $out || $s?->off) {
            return 0;
        }
        $d = self::afterEnd($out, $s);

        return $d >= max(1, self::overtimeMin()) ? $d : 0;
    }

    /** হাজিরার সারিগুলো থেকে মোট ওভারটাইম ঘণ্টা (আধা ঘণ্টায় নিচে গোল) */
    public static function overtimeHours(iterable $attendances): float
    {
        $min = 0;
        foreach ($attendances as $a) {
            if (in_array($a->status, ['present', 'late', 'half_day'], true)) {
                $min += self::overtimeMinutes($a->check_out ? substr((string) $a->check_out, 0, 5) : null, self::shiftOf($a->employee_id, $a->date));
            }
        }

        return floor($min / 30) / 2;
    }

    /** হাজিরার সারিগুলোতে কয় দিন দেরি (সময় ধরে, বা হাতে "Late" দিলে) — অর্ধদিবস/অনুপস্থিত বাদ */
    public static function lateDays(iterable $attendances): int
    {
        $n = 0;
        foreach ($attendances as $a) {
            if ($a->status === 'late' || ($a->status === 'present' && self::lateMinutes($a->check_in, self::shiftOf($a->employee_id, $a->date)) > 0)) {
                $n++;
            }
        }

        return $n;
    }

    /** প্রতি কত বার লেটে ১ দিনের বেতন কাটা (০ = বন্ধ) — plan.md §১৪.ট-১২ */
    public static function lateCutEvery(): int
    {
        return max(0, (int) app(SettingsRepository::class)->get('general.late_cut_every', 0));
    }

    /** "1 h 05 min" / "25 min" */
    public static function minutesLabel(int $m): string
    {
        return $m >= 60 ? intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT).' min' : $m.' min';
    }

    /** কর্মী নিজে চেক-ইন/আউট (অ্যাডমিন লগইনের সাথে যুক্ত থাকলে) */
    public function selfCheck(User $u): Attendance
    {
        $e = Employee::where('user_id', $u->id)->where('status', 'active')->first();
        if (! $e) {
            throw new RuntimeException('Your login is not linked to an employee.');
        }
        $now = now();
        $date = app(Roster::class)->workDate($e->id, $now); // রাতের শিফটে ভোরে বের হলে আগের দিনের হাজিরা
        $a = Attendance::where('employee_id', $e->id)->whereDate('date', $date)->first();
        if (! $a || ! $a->check_in) {
            // অফিস শুরুর ছাড়ের (ডিফল্ট ১৫ মিনিট) পরে এলে "Late"
            $late = self::lateMinutes($now->format('H:i'), self::shiftOf($e->id, $date)) > 0;

            return $this->mark($e, $date, $late ? 'late' : 'present', $now->format('H:i:s'), null, null, 'self');
        }
        $a->update(['check_out' => $now->format('H:i:s')]);

        return $a;
    }

    /**
     * CSV ইমপোর্ট (বায়োমেট্রিক মেশিন বা Excel থেকে): employee_code,date,check_in,check_out,status
     *
     * @return array{saved: int, errors: string[]}
     */
    public function importCsv(string $path): array
    {
        $saved = 0;
        $errors = [];
        $fh = fopen($path, 'r');
        $head = array_map(fn ($h) => strtolower(trim((string) $h)), fgetcsv($fh) ?: []);
        $line = 1;
        while (($row = fgetcsv($fh)) !== false) {
            $line++;
            $r = array_combine(array_slice($head, 0, count($row)), array_slice($row, 0, count($head)));
            $e = Employee::where('employee_code', trim((string) ($r['employee_code'] ?? '')))->first();
            if (! $e) {
                $errors[] = "Line {$line}: unknown employee code";
                continue;
            }
            try {
                $date = Carbon::parse(trim((string) ($r['date'] ?? '')))->toDateString();
                $status = strtolower(trim((string) ($r['status'] ?? ''))) ?: (! empty($r['check_in']) ? 'present' : 'absent');
                $this->mark($e, $date, $status, trim((string) ($r['check_in'] ?? '')) ?: null, trim((string) ($r['check_out'] ?? '')) ?: null, null, 'import');
                $saved++;
            } catch (\Throwable $ex) {
                $errors[] = "Line {$line}: ".$ex->getMessage();
            }
        }
        fclose($fh);

        return ['saved' => $saved, 'errors' => array_slice($errors, 0, 20)];
    }

    // ---- ছুটি ----

    public function leaveBalance(Employee $e, LeaveType $t, ?int $year = null): ?float
    {
        if ($t->days_per_year <= 0) {
            return null; // সীমা নেই
        }
        $year ??= now()->year;
        $used = (float) LeaveRequest::where('employee_id', $e->id)->where('leave_type_id', $t->id)->where('status', 'approved')
            ->whereYear('from_date', $year)->sum('days');

        return round($t->days_per_year - $used, 1);
    }

    public function requestLeave(Employee $e, int $typeId, string $from, string $to, ?string $reason = null): LeaveRequest
    {
        $t = LeaveType::where('is_active', true)->findOrFail($typeId);
        $days = count($this->workingDates($from, $to, $e));
        if ($days <= 0) {
            throw new RuntimeException('Those dates are all off days.');
        }
        $bal = $this->leaveBalance($e, $t, Carbon::parse($from)->year);
        if ($bal !== null && $days > $bal) {
            throw new RuntimeException("Only {$bal} days of {$t->name} left this year.");
        }
        $overlap = LeaveRequest::where('employee_id', $e->id)->whereIn('status', ['pending', 'approved'])
            ->where('from_date', '<=', $to)->where('to_date', '>=', $from)->exists();
        if ($overlap) {
            throw new RuntimeException('There is already a leave request for these dates.');
        }

        return LeaveRequest::create(['employee_id' => $e->id, 'leave_type_id' => $t->id, 'from_date' => $from, 'to_date' => $to, 'days' => $days, 'reason' => $reason]);
    }

    public function decideLeave(LeaveRequest $l, bool $approve, ?User $by = null): LeaveRequest
    {
        if ($l->status !== 'pending') {
            throw new RuntimeException('This leave is already '.$l->status.'.');
        }

        return DB::transaction(function () use ($l, $approve, $by) {
            $l = LeaveRequest::with(['employee', 'type'])->lockForUpdate()->findOrFail($l->id);
            if ($l->status !== 'pending') {
                throw new RuntimeException('This leave is already '.$l->status.'.');
            }
            // আবেদনের পরে অন্য ছুটি অনুমোদন হয়ে সীমা শেষ হতে পারে
            if ($approve && $l->type && ($bal = $this->leaveBalance($l->employee, $l->type, $l->from_date->year)) !== null && (float) $l->days > $bal) {
                throw new RuntimeException("Only {$bal} days of {$l->type->name} left this year, this request is for ".(float) $l->days.'.');
            }
            $l->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $by?->id, 'decided_at' => now()]);
            if ($approve) {
                foreach ($this->workingDates($l->from_date, $l->to_date, $l->employee) as $d) {
                    $this->mark($l->employee, $d, 'leave', null, null, $l->type?->name);
                }
            }

            return $l;
        });
    }

    public function cancelLeave(LeaveRequest $l): void
    {
        DB::transaction(function () use ($l) {
            if ($l->status === 'approved') {
                Attendance::where('employee_id', $l->employee_id)->where('status', 'leave')
                    ->whereBetween('date', [$l->from_date->toDateString(), $l->to_date->toDateString()])->delete();
            }
            $l->update(['status' => 'cancelled']);
        });
    }

    // ---- অগ্রিম ----

    public function giveAdvance(Employee $e, float $amount, float $installment, ?int $accountId = null, ?string $note = null, ?string $date = null, ?User $by = null): SalaryAdvance
    {
        if ($amount <= 0 || $installment <= 0) {
            throw new RuntimeException('Amount and monthly installment must be more than 0.');
        }

        return DB::transaction(function () use ($e, $amount, $installment, $accountId, $note, $date, $by) {
            $a = SalaryAdvance::create([
                'employee_id' => $e->id, 'given_on' => $date ?? now()->toDateString(), 'amount' => $amount, 'installment' => min($installment, $amount),
                'remaining' => $amount, 'account_id' => $accountId, 'note' => $note, 'created_by' => $by?->id,
            ]);
            if (AutoPoster::on()) {
                $coa = app(ChartOfAccounts::class);
                try {
                    app(Ledger::class)->post($a->given_on, [
                        ['account' => $coa->get('staff_advance'), 'debit' => $amount, 'memo' => $e->name],
                        ['account' => $accountId ? \App\Models\Account::find($accountId) : $coa->get('cash'), 'credit' => $amount],
                    ], ['type' => 'auto', 'source' => $a, 'event' => 'hr.advance', 'narration' => 'Salary advance — '.$e->name]);
                } catch (\Throwable $ex) {
                    report($ex);
                }
            }

            return $a;
        });
    }
}
