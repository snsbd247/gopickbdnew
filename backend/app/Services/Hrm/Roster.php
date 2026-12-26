<?php

namespace App\Services\Hrm;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Sync\Node;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * শিফট রোস্টার (v1.47.0, plan.md §১৪.ট-১০): কর্মী × দিন → শিফট বা Off।
 * - রোস্টারে সারি থাকলে সেদিনের Late / Early out / ওভারটাইম শিফট ধরে, আর কাজের দিন/ছুটির দিনও রোস্টার ধরে।
 * - সারি না থাকলে (বা সেটিং বন্ধ থাকলে) আগের সাধারণ অফিস সময় আর সাপ্তাহিক ছুটি।
 * - রাতের শিফট: পরদিন ভোরের পাঞ্চ আগের দিনের হাজিরায় যায় (window())।
 * রিকোয়েস্টে একবার (scoped) — মাস ধরে cache।
 */
class Roster
{
    public const SETTING = 'general.roster_on';

    /** রাতের শিফট শেষের এত ঘণ্টা পর পর্যন্ত পাঞ্চ আগের দিনের */
    private const AFTER_HOURS = 4;

    /** @var array<string, array<string, Shift>> "emp|Y-m" => [Y-m-d => Shift] */
    private array $cache = [];

    /** @var array<int, Shift>|null */
    private ?array $shifts = null;

    private ?bool $on = null;

    public static function on(): bool
    {
        return app(self::class)->enabled();
    }

    public function enabled(): bool
    {
        return $this->on ??= Modules::enabled('hrm') && (bool) app(SettingsRepository::class)->get(self::SETTING);
    }

    public function flush(): void
    {
        $this->cache = [];
        $this->shifts = null;
        $this->on = null;
    }

    /** সেদিনের শিফট; Off হলে ->off; রোস্টারে না থাকলে null (সাধারণ সময়) */
    public function shiftFor(int $employeeId, \DateTimeInterface|string $date): ?Shift
    {
        if (! $this->enabled()) {
            return null;
        }
        $d = $date instanceof \DateTimeInterface ? $date->format('Y-m-d') : substr($date, 0, 10);
        $key = $employeeId.'|'.substr($d, 0, 7);
        if (! isset($this->cache[$key])) {
            $start = Carbon::parse(substr($d, 0, 7).'-01');
            $this->load([$employeeId], $start->toDateString(), $start->copy()->endOfMonth()->toDateString());
        }

        return $this->cache[$key][$d] ?? null;
    }

    /** অনেকের একসাথে (রিপোর্ট, হাজিরা শিট) — পুরো মাস ধরে */
    public function load(array $employeeIds, string $from, string $to): void
    {
        if (! $this->enabled() || ! $employeeIds) {
            return;
        }
        $from = Carbon::parse($from)->startOfMonth();
        $to = Carbon::parse($to)->endOfMonth();
        $this->shifts ??= Shift::all()->keyBy('id')->all();
        for ($m = $from->copy(); $m->lte($to); $m->addMonth()) {
            foreach ($employeeIds as $id) {
                $this->cache[$id.'|'.$m->format('Y-m')] = [];
            }
        }
        foreach (DB::table('shift_rosters')->whereIn('employee_id', $employeeIds)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get() as $r) {
            $d = substr((string) $r->date, 0, 10);
            $this->cache[$r->employee_id.'|'.substr($d, 0, 7)][$d] = $r->shift_id ? ($this->shifts[$r->shift_id] ?? Shift::offDay()) : Shift::offDay();
        }
    }

    /**
     * সপ্তাহের গ্রিড: [employee_id => [Y-m-d => 'off'|shift id|'']]
     *
     * @param  int[]  $employeeIds
     */
    public function week(array $employeeIds, string $from, int $days = 7): array
    {
        $start = Carbon::parse($from);
        $dates = array_map(fn ($i) => $start->copy()->addDays($i)->toDateString(), range(0, $days - 1));
        $rows = DB::table('shift_rosters')->whereIn('employee_id', $employeeIds)->whereBetween('date', [$dates[0], end($dates)])->get();
        $out = [];
        foreach ($employeeIds as $id) {
            $out[$id] = array_fill_keys($dates, '');
        }
        foreach ($rows as $r) {
            $out[$r->employee_id][substr((string) $r->date, 0, 10)] = $r->shift_id ? (string) $r->shift_id : 'off';
        }

        return $out;
    }

    /** @param string $value shift id, 'off', বা '' (সাধারণ সময়) */
    public function set(Employee $e, string $date, string $value): void
    {
        $date = Carbon::parse($date)->toDateString();
        $row = ShiftRoster::where('employee_id', $e->id)->whereDate('date', $date)->first();
        if ($value === '') {
            $row?->delete();
        } else {
            $shiftId = null;
            if ($value !== 'off') {
                $shiftId = Shift::whereKey((int) $value)->value('id') ?? throw new RuntimeException('This shift no longer exists.');
            }
            $row ? $row->update(['shift_id' => $shiftId]) : ShiftRoster::create(['employee_id' => $e->id, 'date' => $date, 'shift_id' => $shiftId]);
        }
        $this->flush();
        $this->refreshDays($e->id, $date);
    }

    /**
     * আগের সপ্তাহ কপি: এই সপ্তাহে যে দিন ফাঁকা শুধু সেগুলো ($replace হলে সব)।
     *
     * @param  int[]  $employeeIds
     * @return int কয়টা দিন বসল
     */
    public function copyWeek(array $employeeIds, string $toStart, bool $replace = false): int
    {
        $start = Carbon::parse($toStart);
        $prev = $this->week($employeeIds, $start->copy()->subDays(7)->toDateString());
        $now = $this->week($employeeIds, $start->toDateString());
        $active = Shift::where('is_active', true)->pluck('id')->map(fn ($v) => (string) $v)->all();
        $n = 0;
        foreach (Employee::whereIn('id', $employeeIds)->get() as $e) {
            foreach ($prev[$e->id] as $d => $v) {
                $target = Carbon::parse($d)->addDays(7)->toDateString();
                if ($v === '' || $v === $now[$e->id][$target] || ($now[$e->id][$target] !== '' && ! $replace) || ($v !== 'off' && ! in_array($v, $active, true))) {
                    continue;
                }
                $this->set($e, $target, $v);
                $n++;
            }
        }

        return $n;
    }

    /** এই কর্মীর "এক দিন" কখন শুরু: সাধারণত ০০:০০; আগের দিন রাতের শিফট থাকলে সেটা শেষের কয়েক ঘণ্টা পরে */
    private function dayStart(int $employeeId, string $date): Carbon
    {
        $midnight = Carbon::parse($date)->startOfDay();
        $prevDate = $midnight->copy()->subDay()->toDateString();
        $prev = $this->shiftFor($employeeId, $prevDate);
        if (! $prev || ! $prev->overnight()) {
            // রাত ১২টা–ভোর ৪টায় শুরু হওয়া শিফট: একটু আগে (আগের রাতে) এলেও আজকের
            $today = $this->shiftFor($employeeId, $date);

            return $today && ! $today->off && $today->start() < '04:00' && (! $prev || $prev->off || $prev->endsAt($prevDate)->lte($today->startsAt($date)->subHours(2)))
                ? $today->startsAt($date)->subHours(2)->min($midnight) : $midnight;
        }
        $end = $prev->endsAt($prevDate);
        $limit = $end->copy()->addHours(self::AFTER_HOURS);
        $today = $this->shiftFor($employeeId, $date);
        if ($today && ! $today->off) {
            // পরের শিফট কাছাকাছি হলে মাঝামাঝি সময়ে ভাগ
            $next = $today->startsAt($date);
            if ($next->gt($end)) {
                $limit = $limit->min($end->copy()->addMinutes((int) ($end->diffInMinutes($next, true) / 2)));
            }
        }

        return $limit;
    }

    /** ওই দিনের হাজিরার সময়সীমা [শুরু, শেষ) */
    public function window(int $employeeId, string $date): array
    {
        return [$this->dayStart($employeeId, $date), $this->dayStart($employeeId, Carbon::parse($date)->addDay()->toDateString())];
    }

    /** এই মুহূর্ত কোন দিনের হাজিরায় যাবে (রাতের শিফটে ভোরে = আগের দিন) */
    public function workDate(int $employeeId, \DateTimeInterface|string $at): string
    {
        $at = Carbon::parse($at);
        $d = $at->toDateString();

        if (! $this->enabled()) {
            return $d;
        }
        if ($at->lt($this->dayStart($employeeId, $d))) {
            return $at->copy()->subDay()->toDateString();
        }
        $next = $at->copy()->addDay()->toDateString();

        return $at->gte($this->dayStart($employeeId, $next)) ? $next : $d;
    }

    /** রোস্টার বদলালে: সেদিনের হাজিরা (আর রাতের শিফটে আগে-পরের দিন) আবার হিসাব */
    public function refreshDays(int $employeeId, string $date): void
    {
        $d = Carbon::parse($date);
        if ($d->isFuture()) {
            return;
        }
        foreach ([$d->copy()->subDay()->toDateString(), $d->toDateString(), $d->copy()->addDay()->toDateString()] as $day) {
            try {
                app(Biometric::class)->rebuildDay($employeeId, $day);
                $a = Attendance::withoutGlobalScopes()->where('employee_id', $employeeId)->whereDate('date', $day)->where('source', 'self')->first();
                if ($a && in_array($a->status, ['present', 'late'], true)) {
                    $a->update(['status' => HrService::lateMinutes($a->check_in, $this->shiftFor($employeeId, $day)) > 0 ? 'late' : 'present']);
                }
            } catch (AuthorizationException) {
                // এই শাখার হাজিরা তার নিজের PC-তে চলে — মিনিটের হিসাব তবু শিফট ধরে দেখায়
            }
        }
    }

    public function canEdit(): bool
    {
        return ! Node::isLocal() && \App\Support\Permissions::can('roster', 'edit');
    }
}
