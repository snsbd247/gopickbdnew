<?php

namespace App\Services\Hrm;

use App\Models\Attendance;
use App\Models\AttendanceDevice;
use App\Models\AttendancePunch;
use App\Models\Employee;
use App\Support\Modules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * আঙুলের ছাপের হাজিরা মেশিন (মডিউল biometric, 2026-12-24)।
 * পাঞ্চ আসে মেশিন থেকে (ADMS / "Cloud Server" — App\Http\Controllers\IclockController) বা USB ফাইল (attlog.dat) থেকে।
 * কর্মী চেনা যায় Employee → "Machine user ID" দিয়ে। দিনের প্রথম পাঞ্চ = Check-in, শেষটা = Check-out;
 * Late in / Early out — HrService::lateMinutes / earlyMinutes (Settings → General → HR)।
 * হাতে লেখা হাজিরা, ছুটি আর হলিডে মেশিন কখনো বদলায় না।
 */
class Biometric
{
    public const UNKNOWN_KEY = 'biometric.unknown_devices';

    public static function on(): bool
    {
        return Modules::enabled('biometric') && Modules::enabled('hrm');
    }

    /**
     * মেশিনের ATTLOG লাইন: PIN \t YYYY-MM-DD HH:MM:SS \t state \t verify ...
     * (USB-এর attlog.dat-ও একই রকম, শুধু সামনে ফাঁকা জায়গা থাকতে পারে)
     *
     * @return array<int, array{pin: string, at: string, state: ?int, verify: ?int}>
     */
    public static function parse(string $text): array
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = preg_split('/\t+/', $line);
            if (count($parts) < 2) {
                // কিছু ফাইলে ট্যাবের বদলে ফাঁকা জায়গা: "1 2026-12-24 09:01:02 1 1"
                if (! preg_match('/^(\S+)\s+(\d{4}-\d{2}-\d{2}\s+\d{1,2}:\d{2}(?::\d{2})?)\s*(\d+)?\s*(\d+)?/', $line, $m)) {
                    continue;
                }
                $parts = [$m[1], $m[2], $m[3] ?? null, $m[4] ?? null];
            }
            $pin = trim((string) $parts[0]);
            try {
                $at = Carbon::createFromFormat('Y-m-d H:i:s', strlen(trim($parts[1])) === 16 ? trim($parts[1]).':00' : trim($parts[1]));
            } catch (\Throwable) {
                continue;
            }
            if ($pin === '' || strlen($pin) > 30 || ! $at || $at->year < 2000) {
                continue;
            }
            $num = fn ($v) => is_numeric($v ?? null) ? (int) $v : null;
            $out[] = ['pin' => $pin, 'at' => $at->format('Y-m-d H:i:s'), 'state' => $num($parts[2] ?? null), 'verify' => $num($parts[3] ?? null)];
        }

        return $out;
    }

    /**
     * পাঞ্চ জমা (একই মেশিন + ব্যক্তি + সময় দুবার এলে একবারই) আর ওই দিনগুলোর হাজিরা হিসাব।
     *
     * @return int নতুন কয়টা পাঞ্চ
     */
    public function store(AttendanceDevice $device, array $rows, string $source = 'adms'): int
    {
        if (! $rows) {
            return 0;
        }
        $pins = array_values(array_unique(array_column($rows, 'pin')));
        $employees = Employee::withoutGlobalScopes()->whereIn('device_user_id', $pins)->pluck('id', 'device_user_id');
        $now = now();
        $new = 0;
        foreach (array_chunk($rows, 500) as $chunk) {
            $new += AttendancePunch::insertOrIgnore(array_map(fn ($r) => [
                'attendance_device_id' => $device->id, 'device_user_id' => $r['pin'], 'punched_at' => $r['at'],
                'punch_state' => $r['state'], 'verify_type' => $r['verify'], 'employee_id' => $employees[$r['pin']] ?? null,
                'source' => $source, 'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
        }
        $days = [];
        foreach ($rows as $r) {
            if (isset($employees[$r['pin']])) {
                $id = (int) $employees[$r['pin']];
                $days[$id.'|'.app(Roster::class)->workDate($id, $r['at'])] = true;
            }
        }
        foreach (array_keys($days) as $k) {
            [$id, $date] = explode('|', $k);
            $this->rebuildDay((int) $id, $date);
        }

        return $new;
    }

    /**
     * পথ pull: মেশিনের public IP:port-এ ZK TCP দিয়ে সব হাজিরা পড়া → store (নতুনগুলোই জমা হয়)।
     * সফল হলে Online, না হলে কারণ last_error-এ।
     *
     * @return int নতুন কয়টা পাঞ্চ
     */
    public function pull(AttendanceDevice $d, ?ZkClient $zk = null): int
    {
        $zk ??= new ZkClient((string) $d->host, (int) ($d->port ?: 4370), (int) ($d->comm_key ?: 0));
        try {
            $zk->connect();
            try {
                $sn = $zk->serialNumber();
                if ($sn && strcasecmp($sn, $d->serial_no) !== 0) {
                    throw new \RuntimeException("This address answers as machine {$sn}, not {$d->serial_no}.");
                }
                $rows = $zk->attendance();
            } finally {
                $zk->disconnect();
            }
            // মেশিন প্রতিবার সব রেকর্ড দেয় — আগে যা এসেছে তার একদিন আগে থেকে নতুনগুলোই নেয়া (বারবার পুরো হিসাব নয়)
            $since = AttendancePunch::where('attendance_device_id', $d->id)->max('punched_at');
            if ($since) {
                $cut = Carbon::parse($since)->subDay()->format('Y-m-d H:i:s');
                $rows = array_values(array_filter($rows, fn ($r) => $r['at'] >= $cut));
            }
            $new = $this->store($d, $rows, 'pull');
            $d->forceFill(['last_seen_at' => now(), 'last_pull_at' => now(), 'last_error' => null])->save();

            return $new;
        } catch (\Throwable $e) {
            $d->forceFill(['last_pull_at' => now(), 'last_error' => mb_substr($e->getMessage(), 0, 250)])->save();
            throw $e;
        }
    }

    /** কর্মীর "Machine user ID" বসানো/বদলানোর পর: সেই নম্বরের আগের পাঞ্চ তার নামে, দিনগুলো আবার হিসাব */
    public function link(Employee $e): void
    {
        AttendancePunch::where('employee_id', $e->id)->when($e->device_user_id, fn ($q) => $q->where('device_user_id', '!=', $e->device_user_id))
            ->update(['employee_id' => null]);
        if (! $e->device_user_id) {
            return;
        }
        AttendancePunch::where('device_user_id', $e->device_user_id)->whereNull('employee_id')->update(['employee_id' => $e->id]);
        $dates = AttendancePunch::where('employee_id', $e->id)->pluck('punched_at')->map(fn ($at) => app(Roster::class)->workDate($e->id, $at))->unique();
        foreach ($dates as $d) {
            $this->rebuildDay($e->id, (string) $d);
        }
    }

    /** এক কর্মীর এক দিনের হাজিরা পাঞ্চ থেকে */
    public function rebuildDay(int $employeeId, string $date): ?Attendance
    {
        // সাধারণত ০০:০০–২৪:০০; রোস্টারে রাতের শিফট থাকলে পরদিন ভোর পর্যন্ত
        [$from, $to] = app(Roster::class)->window($employeeId, $date);
        $times = AttendancePunch::where('employee_id', $employeeId)->where('punched_at', '>=', $from)->where('punched_at', '<', $to)->orderBy('punched_at')->pluck('punched_at');
        if ($times->isEmpty()) {
            // দিনের পাঞ্চগুলো রাতের শিফটের জন্য আগের দিনে চলে গেলে এই দিনের মেশিনের সারি আর সত্যি নয়
            if (AttendancePunch::where('employee_id', $employeeId)->whereDate('punched_at', $date)->exists()) {
                Attendance::withoutGlobalScopes()->where('employee_id', $employeeId)->whereDate('date', $date)->where('source', 'device')->get()->each->delete();
            }

            return null;
        }
        $a = Attendance::withoutGlobalScopes()->where('employee_id', $employeeId)->whereDate('date', $date)->first();
        // হাতে লেখা/ইমপোর্ট/নিজে চেক-ইন, ছুটি, হলিডে — মেশিন বদলায় না
        if ($a && ($a->source !== 'device' || in_array($a->status, ['leave', 'holiday'], true))) {
            return $a;
        }
        $in = $times->first();
        $last = $times->last();
        $out = $last->diffInMinutes($in, true) >= 1 ? $last->format('H:i:s') : null;
        $late = HrService::lateMinutes($in->format('H:i'), HrService::shiftOf($employeeId, $date)) > 0;
        $data = ['status' => $late ? 'late' : 'present', 'check_in' => $in->format('H:i:s'), 'check_out' => $out, 'source' => 'device'];
        if ($a) {
            $a->update($data);

            return $a;
        }

        return Attendance::create(['employee_id' => $employeeId, 'date' => $date] + $data);
    }

    /**
     * এক দিনের সব পাঞ্চ (HH:MM, ক্রমে) — কর্মী ধরে। প্রথমটা In, শেষটা Out, মাঝেরগুলো বাইরে যাওয়া-আসা।
     *
     * @param  array<int, int>  $employeeIds
     * @return array<int, array<int, string>>
     */
    public static function dayPunches(array $employeeIds, string $date): array
    {
        return self::punchesBetween($employeeIds, $date, $date)->map(fn ($days) => $days->first() ?? [])->all();
    }

    /**
     * @param  array<int, int>  $employeeIds
     * @return \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<string, array<int, string>>> employee_id => [Y-m-d => [HH:MM...]]
     */
    public static function punchesBetween(array $employeeIds, string $from, string $to): \Illuminate\Support\Collection
    {
        if (! $employeeIds) {
            return collect();
        }

        // রাতের শিফটের ভোরের পাঞ্চ আগের দিনের নিচে (রোস্টার বন্ধ থাকলে সাধারণ দিন)
        $roster = app(Roster::class);
        $extra = $roster->enabled() ? 1 : 0;
        $roster->load($employeeIds, \Illuminate\Support\Carbon::parse($from)->subDays($extra)->toDateString(), \Illuminate\Support\Carbon::parse($to)->addDays($extra)->toDateString());

        return AttendancePunch::whereIn('employee_id', $employeeIds)
            ->whereBetween('punched_at', [\Illuminate\Support\Carbon::parse($from)->subDays($extra)->startOfDay(), \Illuminate\Support\Carbon::parse($to)->addDays($extra)->endOfDay()])
            ->orderBy('punched_at')->get(['employee_id', 'punched_at'])
            ->groupBy('employee_id')
            ->map(fn ($g) => $g->groupBy(fn ($p) => $roster->workDate((int) $p->employee_id, $p->punched_at))
                ->filter(fn ($d, $day) => $day >= substr($from, 0, 10) && $day <= substr($to, 0, 10))
                ->map(fn ($d) => $d->map(fn ($p) => $p->punched_at->format('H:i'))->unique()->values()->all()));
    }

    /**
     * অফিসের মাঝে বাইরে থাকা সময় (মিনিট): In → (Out, In)... → Out। পাঞ্চ জোড়ায় না মিললে (বিজোড়) null — কোনটা বের হওয়া বোঝা যায় না।
     *
     * @param  array<int, string>  $times  HH:MM, ক্রমে
     */
    public static function awayMinutes(array $times): ?int
    {
        // পরপর দুবার আঙুল দেয়া (২ মিনিটের ভেতরে) = একটাই পাঞ্চ
        $kept = [];
        foreach ($times as $t) {
            $m = (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
            if ($kept && $m < end($kept)) {
                $m += 1440; // মাঝরাত পেরিয়েছে (রাতের শিফট)
            }
            if (! $kept || $m - end($kept) > 2) {
                $kept[] = $m;
            }
        }
        $n = count($kept);
        if ($n === 1) {
            return 0;
        }
        if ($n % 2 || ! $n) {
            return null;
        }
        $away = 0;
        for ($i = 1; $i < $n - 1; $i += 2) {
            $away += $kept[$i + 1] - $kept[$i];
        }

        return $away;
    }

    /** তালিকায় নেই এমন মেশিন যোগাযোগ করলে মনে রাখা — অ্যাডমিন দেখে যোগ করতে পারে */
    public static function rememberUnknown(string $sn, ?string $ip): void
    {
        $list = Cache::get(self::UNKNOWN_KEY, []);
        $list[$sn] = ['ip' => $ip, 'at' => now()->toDateTimeString()];
        Cache::put(self::UNKNOWN_KEY, array_slice($list, -10, null, true), now()->addDays(7));
    }

    /** @return array<string, array{ip: ?string, at: string}> */
    public static function unknownDevices(): array
    {
        $known = AttendanceDevice::pluck('serial_no')->all();

        return array_diff_key(Cache::get(self::UNKNOWN_KEY, []), array_flip($known));
    }
}
