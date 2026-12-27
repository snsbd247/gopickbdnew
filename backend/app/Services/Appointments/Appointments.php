<?php

namespace App\Services\Appointments;

use App\Jobs\SendShopSms;
use App\Models\Appointment;
use App\Models\AppointmentService;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\Due\DueBook;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Phone;
use App\Support\StaffBell;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * অ্যাপয়েন্টমেন্ট (মডিউল appointments, plan.md §১৪.ঠ ৯)।
 *
 * সার্ভিসে স্টাফ দেয়া থাকলে একজন স্টাফ এক সময়ে একটা কাজ; স্টাফ না থাকলে "একসাথে কয়জন" সেটিং।
 * একই সময় দুজন যেন না পায়: বুকিংয়ের সময় সার্ভিসের সব row lock হয়, তারপর আবার দেখা হয়।
 */
class Appointments
{
    public const MODULE = 'appointments';
    public const HOURS = 'appointments.hours';
    public const CLOSED = 'appointments.closed_days';
    public const STEP = 'appointments.slot_minutes';
    public const PLACES = 'appointments.places';
    public const DAYS = 'appointments.days_ahead';
    public const NOTICE = 'appointments.notice_hours';
    public const ONLINE = 'appointments.online';
    public const AUTO = 'appointments.auto_confirm';
    public const OTP = 'appointments.otp';
    public const SMS = 'appointments.sms_booked';
    public const REMIND = 'appointments.remind_hours'; // 0 = বন্ধ
    public const TEXT = 'appointments.page_text';

    public const DEFAULTS = [self::STEP => 30, self::PLACES => 1, self::DAYS => 30, self::NOTICE => 2, self::ONLINE => '1', self::AUTO => '1', self::OTP => '1', self::SMS => '1', self::REMIND => 0, self::TEXT => ''];

    public const MAX_OPEN_PER_PHONE = 3;

    public function __construct(private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE);
    }

    public function get(string $key): string
    {
        return (string) $this->settings->get($key, self::DEFAULTS[$key] ?? '');
    }

    public function onlineOn(): bool
    {
        return self::on() && $this->get(self::ONLINE) === '1';
    }

    /** @return array<int, ?array{open:string, close:string, from:?string, to:?string}> 0 = রবিবার */
    public function hours(): array
    {
        $v = json_decode((string) $this->settings->get(self::HOURS, ''), true);
        $out = [];
        foreach (range(0, 6) as $d) {
            $out[$d] = is_array($v) ? (isset($v[$d]['open'], $v[$d]['close']) ? $v[$d] + ['from' => null, 'to' => null] : null) : ($d === 5 ? null : ['open' => '10:00', 'close' => '20:00', 'from' => null, 'to' => null]);
        }

        return $out;
    }

    /** @return array<int, array{from:string, to:string, user_id:?int, note:?string}> */
    public function closedDays(): array
    {
        return array_values(array_filter((array) json_decode((string) $this->settings->get(self::CLOSED, ''), true), fn ($r) => ! empty($r['from'])));
    }

    /** ওই দিন কারা নেই: [দোকান বন্ধ?, user id-গুলো] */
    private function away(CarbonImmutable $day): array
    {
        $on = $day->toDateString();
        $rows = collect($this->closedDays())->filter(fn ($r) => $r['from'] <= $on && (($r['to'] ?? null) ?: $r['from']) >= $on);
        $users = $rows->pluck('user_id')->filter()->map(fn ($i) => (int) $i);
        if (Modules::enabled('hrm')) { // HRM-এ মঞ্জুর ছুটি
            $users = $users->concat(Employee::withoutGlobalScopes()->whereNotNull('user_id')
                ->whereIn('id', LeaveRequest::withoutGlobalScopes()->where('status', 'approved')->whereDate('from_date', '<=', $on)->whereDate('to_date', '>=', $on)->select('employee_id'))->pluck('user_id'));
        }

        return [$rows->contains(fn ($r) => empty($r['user_id'])), $users->unique()->values()];
    }

    /**
     * ওই দিনের খালি সময়: 'H:i' => যে স্টাফরা খালি (স্টাফ ছাড়া সার্ভিসে খালি তালিকা)।
     *
     * @return array<string, int[]>
     */
    public function slots(AppointmentService $s, CarbonImmutable $day, ?int $staffId = null, bool $online = false, ?int $exceptId = null): array
    {
        $day = $day->startOfDay();
        $h = $this->hours()[$day->dayOfWeek];
        [$closed, $away] = $this->away($day);
        if (! $h || $closed) {
            return [];
        }
        $at = fn (string $t) => $day->setTimeFromTimeString($t);
        $close = $at($h['close']);
        $break = filled($h['from']) && filled($h['to']) ? [$at($h['from']), $at($h['to'])] : null;
        $min = $online ? CarbonImmutable::now()->addMinutes((int) ((float) $this->get(self::NOTICE) * 60)) : null;
        $staff = $s->staff()->where('is_active', true)->pluck('users.id')->map(fn ($i) => (int) $i);
        $hasStaff = $staff->isNotEmpty();
        $staff = $staff->diff($away)->when($staffId, fn ($c) => $c->filter(fn ($i) => $i === $staffId))->values();
        if ($hasStaff && $staff->isEmpty()) {
            return [];
        }
        $busy = Appointment::whereIn('status', Appointment::HOLDS)->where('starts_at', '<', $day->addDay())->where('ends_at', '>', $day)
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->get(['staff_id', 'starts_at', 'ends_at']);
        $places = max(1, (int) $this->get(self::PLACES));
        $step = max(5, (int) $this->get(self::STEP));
        $out = [];
        for ($t = $at($h['open']); $t->addMinutes($s->minutes)->lte($close); $t = $t->addMinutes($step)) {
            $end = $t->addMinutes($s->minutes);
            if (($min && $t->lt($min)) || ($break && $t->lt($break[1]) && $end->gt($break[0]))) {
                continue;
            }
            $over = $busy->filter(fn ($b) => $b->starts_at->lt($end) && $b->ends_at->gt($t));
            if ($hasStaff) {
                $free = $staff->diff($over->pluck('staff_id'))->values()->all();
                if ($free) {
                    $out[$t->format('H:i')] = $free;
                }
            } elseif ($over->whereNull('staff_id')->count() < $places) {
                $out[$t->format('H:i')] = [];
            }
        }

        return $out;
    }

    /** সামনের কোন দিনগুলোতে সময় খালি (বুকিং পাতা) @return Collection<int, CarbonImmutable> */
    public function days(AppointmentService $s, int $limit = 14): Collection
    {
        $out = collect();
        for ($i = 0; $i <= max(1, min(120, (int) $this->get(self::DAYS))) && $out->count() < $limit; $i++) {
            $d = CarbonImmutable::today()->addDays($i);
            if ($this->slots($s, $d, null, true)) {
                $out->push($d);
            }
        }

        return $out;
    }

    /**
     * নতুন বুকিং, অথবা পুরনোটার সময় বদল।
     *
     * @param  array{service_id:mixed, date:string, time:string, name:string, phone:string, staff_id?:mixed, plate?:?string, note?:?string, staff_note?:?string, any_time?:bool, sms?:bool}  $d
     */
    public function save(?Appointment $a, array $d, ?User $by): Appointment
    {
        $online = $by === null;
        $phone = Phone::normalize((string) $d['phone']) ?: throw new RuntimeException('Enter a valid mobile number.');
        if (trim((string) $d['name']) === '') {
            throw new RuntimeException('Enter the name.');
        }
        if ($a && ! $a->isOpen()) {
            throw new RuntimeException('This appointment is closed.');
        }
        $c = Customer::where('phone', $phone)->first();
        if ($online && $c?->is_blocked) {
            throw new RuntimeException('Please call us to book.');
        }
        $a = DB::transaction(function () use ($a, $d, $by, $online, $phone, $c) {
            AppointmentService::query()->lockForUpdate()->pluck('id'); // এক সময়ে একটাই বুকিং বসে
            $s = AppointmentService::where('is_active', true)->when($online, fn ($q) => $q->where('is_online', true))->find((int) $d['service_id']) ?? throw new RuntimeException('Choose the service.');
            $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $d['date'].' '.$d['time']) ?: throw new RuntimeException('Choose the time.');
            $staffId = filled($d['staff_id'] ?? null) ? (int) $d['staff_id'] : null;
            if ($online && ($start->gt(CarbonImmutable::today()->addDays((int) $this->get(self::DAYS) + 1)) || Appointment::open()->where('phone', $phone)->where('starts_at', '>', now())->count() >= self::MAX_OPEN_PER_PHONE)) {
                throw new RuntimeException('You already have '.self::MAX_OPEN_PER_PHONE.' bookings. Please call us for more.');
            }
            if ($online || empty($d['any_time'])) {
                $free = $this->slots($s, $start, $staffId, $online, $a?->id);
                if (! array_key_exists($start->format('H:i'), $free)) {
                    throw new RuntimeException('That time is not free any more. Please choose another time.');
                }
                $staffId ??= $this->leastBusy($free[$start->format('H:i')], $start);
            }
            $c ??= Customer::create(['phone' => $phone, 'name' => trim($d['name'])]);
            $data = ['appointment_service_id' => $s->id, 'service_name' => $s->name, 'staff_id' => $staffId, 'customer_id' => $c->id, 'name' => mb_substr(trim($d['name']), 0, 120), 'phone' => $phone,
                'plate' => filled($d['plate'] ?? null) ? mb_substr(trim($d['plate']), 0, 40) : null, 'starts_at' => $start, 'ends_at' => $start->addMinutes($s->minutes), 'note' => filled($d['note'] ?? null) ? mb_substr(trim($d['note']), 0, 500) : null];
            if (! $online) {
                $data['staff_note'] = filled($d['staff_note'] ?? null) ? mb_substr(trim($d['staff_note']), 0, 500) : null;
            }
            if ($a) {
                $moved = ! $a->starts_at->eq($start);
                $a->update($data + ($moved ? ['reminded_at' => null] : []));

                return $a;
            }

            return Appointment::create($data + ['status' => $online && $this->get(self::AUTO) !== '1' ? 'booked' : 'confirmed', 'source' => $online ? 'online' : 'staff', 'created_by' => $by?->id]);
        });
        if ($online ? $this->get(self::SMS) === '1' : ! empty($d['sms'])) {
            $this->sms($a, $a->status === 'booked' ? 'we got your booking for '.$a->service_name.' on '.$a->when().'. We will confirm it soon' : $a->service_name.' is booked for '.$a->when());
        }
        if ($online) {
            StaffBell::ring('appointments', 'New booking: '.$a->service_name, $a->name.' · '.$a->when(), \App\Filament\Resources\AppointmentResource::getUrl(panel: 'admin'), 'heroicon-o-calendar-days');
        }

        return $a;
    }

    /** "যে কেউ" হলে ওই দিন যার কাজ সবচেয়ে কম */
    private function leastBusy(array $ids, CarbonImmutable $day): ?int
    {
        if (count($ids) < 2) {
            return $ids[0] ?? null;
        }
        $n = Appointment::whereIn('staff_id', $ids)->whereIn('status', Appointment::HOLDS)->whereDate('starts_at', $day)->selectRaw('staff_id, count(*) n')->groupBy('staff_id')->pluck('n', 'staff_id');

        return collect($ids)->sortBy(fn ($i) => [$n[$i] ?? 0, $i])->first();
    }

    public function sms(Appointment $a, string $text): void
    {
        SendShopSms::dispatch($a->phone, Brand::name().': '.$text.'. '.$a->publicUrl(), 'appointment');
    }

    public function setStatus(Appointment $a, string $to, bool $sms = false): void
    {
        $from = ['confirmed' => ['booked'], 'arrived' => ['booked', 'confirmed'], 'done' => ['booked', 'confirmed', 'arrived'], 'no_show' => ['booked', 'confirmed'], 'cancelled' => ['booked', 'confirmed', 'arrived']][$to] ?? [];
        // শর্তসহ বদল: একসাথে দুজন চাপলেও একবার
        if (! Appointment::whereKey($a->id)->whereIn('status', $from)->update(['status' => $to, 'updated_at' => now()])) {
            throw new RuntimeException('This appointment was already changed. Refresh the page.');
        }
        $a->refresh();
        if ($sms) {
            $this->sms($a, $to === 'cancelled' ? 'your booking for '.$a->service_name.' on '.$a->when().' is cancelled' : $a->service_name.' is confirmed for '.$a->when());
        }
    }

    /** কাস্টমার নিজে বাতিল (সময়ের আগে) */
    public function cancelByCustomer(Appointment $a): void
    {
        if (! $a->isOpen() || $a->starts_at->isPast()) {
            throw new RuntimeException('This booking cannot be cancelled here. Please call us.');
        }
        $this->setStatus($a, 'cancelled');
        StaffBell::ring('appointments', 'Booking cancelled by the customer', $a->name.' · '.$a->service_name.' · '.$a->when(), \App\Filament\Resources\AppointmentResource::getUrl(panel: 'admin'), 'heroicon-o-calendar-days', 'danger');
    }

    /** appointments:remind (১৫ মিনিট পর পর) @return int কয়টা গেল */
    public function remind(): int
    {
        $h = (int) $this->get(self::REMIND);
        if (! self::on() || $h <= 0 || ! DueBook::canSend() || now()->hour < 8 || now()->hour >= 21) { // রাতে SMS নয়
            return 0;
        }
        $n = 0;
        foreach (Appointment::where('status', 'confirmed')->whereNull('reminded_at')->whereBetween('starts_at', [now()->addMinutes(20), now()->addHours($h)])->where('created_at', '<', now()->subHours(2))->orderBy('starts_at')->limit(200)->get() as $a) {
            if (Appointment::whereKey($a->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                $this->sms($a, 'reminder: '.$a->service_name.' on '.$a->when());
                $n++;
            }
        }

        return $n;
    }
}
