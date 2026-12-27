<?php

namespace App\Services\Garage;

use App\Jobs\SendGarageSms;
use App\Models\Vehicle;
use App\Models\VehicleReminder;
use App\Services\Due\DueBook;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * সার্ভিস আর কাগজের (ফিটনেস, ট্যাক্স টোকেন, ইন্স্যুরেন্স) রিমাইন্ডার।
 * অটো SMS ডিফল্টে বন্ধ (garage.reminders_on)। একই তারিখের জন্য একবারই যায়; তারিখ পার হওয়ার ৩০ দিন পর আর নয়।
 */
class Reminders
{
    public const MAX_PER_DAY = 200;
    public const LATE_DAYS = 30;

    /** kind => vehicles-এর তারিখের কলাম */
    public const KINDS = ['service' => 'service_due_on', 'fitness' => 'fitness_until', 'tax' => 'tax_until', 'insurance' => 'insurance_until'];

    public function __construct(private SettingsRepository $settings) {}

    public function daysBefore(): int
    {
        return max(0, min(60, (int) $this->settings->get(Garage::REMIND_DAYS, 7)));
    }

    public function autoOn(): bool
    {
        return Garage::on() && DueBook::canSend() && (string) $this->settings->get(Garage::REMIND) === '1';
    }

    /** যেসব গাড়ির কিছু একটা এগিয়ে এসেছে বা পার হয়েছে */
    public function scope(Builder $q, ?string $kind = null): Builder
    {
        $to = today()->addDays($this->daysBefore())->toDateString();
        $cols = $kind ? [self::KINDS[$kind]] : array_values(self::KINDS);

        return $q->where(function ($w) use ($cols, $to) {
            foreach ($cols as $c) {
                $w->orWhere($c, '<=', $to);
            }
        });
    }

    /** @return array<string, Carbon> কোনটা কবে (এগিয়ে আসা বা পার হওয়া) */
    public function dueKinds(Vehicle $v): array
    {
        $to = today()->addDays($this->daysBefore());

        return collect(self::KINDS)->map(fn ($c) => $v->{$c})->filter(fn ($d) => $d && $d->lte($to))->all();
    }

    public function message(Vehicle $v, string $kind, Carbon $due): string
    {
        $phone = $this->settings->get('general.phone');
        $day = $due->format('j M Y');
        $past = $due->lt(today());
        $what = $kind === 'service'
            ? ($past ? 'is due for service' : "is due for service around {$day}")
            : strtolower(Vehicle::PAPERS[$kind]).($past ? ' ended on ' : ' ends on ').$day;

        return Brand::name().': your vehicle '.$v->plate.($kind === 'service' ? ' ' : ', ').$what.'.'.($phone ? ' Call '.$phone.'.' : '');
    }

    public function send(Vehicle $v, string $kind): bool
    {
        $due = $v->{self::KINDS[$kind]};
        if (! $due || ! $v->customer || $v->customer->is_blocked) {
            return false;
        }
        // আগে নোট, পরে SMS — একই তারিখের জন্য দুবার যাবে না
        $row = VehicleReminder::firstOrCreate(['vehicle_id' => $v->id, 'kind' => $kind, 'due_on' => $due->toDateString()], ['sent_at' => now()]);
        if (! $row->wasRecentlyCreated) {
            return false;
        }
        SendGarageSms::dispatch($v->id, $this->message($v, $kind, $due));

        return true;
    }

    /** দৈনিক (garage:remind) @return int কয়টা queue-তে গেল */
    public function runAuto(): int
    {
        if (! $this->autoOn()) {
            return 0;
        }
        $n = 0;
        $q = $this->scope(Vehicle::query()->with('customer')->whereNotNull('customer_id')->where('no_reminders', false));
        foreach ($q->orderBy('id')->lazy(200) as $v) {
            foreach ($this->dueKinds($v) as $kind => $due) {
                if ($due->lt(today()->subDays(self::LATE_DAYS)) || ($kind === 'service' && Garage::openCards($v)->isNotEmpty())) {
                    continue; // অনেক পুরনো, অথবা গাড়ি এখনই গ্যারেজে
                }
                if ($this->send($v, $kind) && ++$n >= self::MAX_PER_DAY) {
                    return $n;
                }
            }
        }

        return $n;
    }
}
