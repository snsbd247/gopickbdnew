<?php

namespace App\Services\Garage;

use App\Jobs\SendRepairSms;
use App\Models\Customer;
use App\Models\GarageApproval;
use App\Models\GarageCard;
use App\Models\GaragePackage;
use App\Models\GaragePart;
use App\Models\GarageService;
use App\Models\GarageWork;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\RepairJob;
use App\Models\RepairPart;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\Repair\Repairs;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Permissions;
use App\Support\Phone;
use App\Support\Qty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * গাড়ির গ্যারেজ (মডিউল garage, plan.md §১৪.ঠ ৫, ৬, ১২)। স্টক, অগ্রিম, বিল আর হিসাব Repairs সার্ভিসের।
 *
 * ধারা: জব কার্ড → গাড়ি বুঝে নেয়া → পরীক্ষা → এস্টিমেট ও অনুমতি → কাজ → শেষ চেক → বিল → গেট পাস।
 * অনুমতি (সেটিং garage.need_approval): অনুমোদিত তালিকার বাইরে কাজ বা পার্টস, অথবা দাম বাড়লে আবার অনুমতি লাগে; কমলে লাগে না।
 * অনুমতি ছাড়া কাজ শুরু, স্টক থেকে পার্টস নেয়া আর Ready করা যায় না।
 */
class Garage
{
    public const MODULE = 'garage';
    public const NEED_APPROVAL = 'garage.need_approval';
    public const ITEMS = 'garage.received_items';
    public const CHECKLIST = 'garage.final_checklist';
    public const BAYS = 'garage.bays';
    public const COMMISSION = 'garage.commission_percent';
    public const NEXT_KM = 'garage.next_service_km';
    public const NEXT_DAYS = 'garage.next_service_days';
    public const REMIND = 'garage.reminders_on';
    public const REMIND_DAYS = 'garage.remind_days_before';

    public const DEFAULT_ITEMS = ['Spare wheel', 'Jack and tools', 'Floor mats', 'Documents', 'Music system', 'Helmet'];
    public const DEFAULT_CHECKLIST = ['All listed work is done', 'Oil and fluid levels checked', 'Brakes tested', 'Test drive done', 'No tools left inside', 'Vehicle cleaned'];

    public function __construct(private SettingsRepository $settings, private Repairs $repairs) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && Repairs::on();
    }

    // ---------- সেটিং ----------

    /** @return string[] */
    public function list(string $key, array $default = []): array
    {
        $v = json_decode((string) $this->settings->get($key, ''), true);

        return is_array($v) ? array_values(array_filter(array_map(fn ($s) => trim((string) $s), $v), fn ($s) => $s !== '')) : $default;
    }

    public function needApproval(): bool
    {
        return (string) $this->settings->get(self::NEED_APPROVAL, '1') === '1';
    }

    public function checklist(): array
    {
        return $this->list(self::CHECKLIST, self::DEFAULT_CHECKLIST);
    }

    // ---------- জব কার্ড ----------

    /**
     * নতুন কার্ড: লাগে শুধু নম্বর প্লেট, মোবাইল আর সমস্যা। পুরনো গাড়ি হলে বাকি তথ্য গাড়ির খাতা থেকে।
     *
     * @param  array{plate:string, phone:string, problem:string, name?:?string, kind?:?string, brand?:?string, model?:?string, year?:mixed, km_in?:mixed, comeback_of?:?int}  $d
     */
    public function open(array $d, User $by): RepairJob
    {
        $phone = Phone::normalize((string) ($d['phone'] ?? ''));
        if (! $phone) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        if (Vehicle::key($d['plate'] ?? '') === '') {
            throw new RuntimeException('Enter the number plate.');
        }
        if (blank($d['problem'] ?? null)) {
            throw new RuntimeException('Write what the customer wants done.');
        }

        return DB::transaction(function () use ($d, $by, $phone) {
            $v = Vehicle::byPlate($d['plate']) ?? new Vehicle(['plate' => $d['plate']]);
            $v->fill(collect($d)->only(['kind', 'brand', 'model', 'year', 'color', 'engine_no', 'chassis_no'])->filter(fn ($x) => filled($x))->all());
            $v->kind ??= 'car';
            $name = trim((string) ($d['name'] ?? '')) ?: Customer::where('phone', $phone)->value('name') ?: 'Owner of '.mb_strtoupper(trim($d['plate']));
            if (! empty($d['comeback_of']) && ! ($v->exists && GarageCard::where('repair_job_id', $d['comeback_of'])->where('vehicle_id', $v->id)->exists())) {
                throw new RuntimeException('The earlier job card is for another vehicle.');
            }
            $v->save();
            $job = $this->repairs->save(null, ['phone' => $phone, 'name' => $name, 'problem' => $d['problem'], 'device_type' => Vehicle::KINDS[$v->kind] ?? 'Vehicle', 'brand' => $v->brand, 'model' => $v->model]
                + collect($d)->only(['address', 'promised_on', 'technician_id', 'warehouse_id', 'note', 'advance', 'advance_method'])->all(), $by);
            $contract = \App\Services\Contracts\Contracts::forVehicle($v); // কোম্পানির গাড়ি: চালক আনলেও মালিক আর বিল কোম্পানির
            $contract ?: $v->update(['customer_id' => $job->customer_id]);
            $job->card()->create(['vehicle_id' => $v->id, 'contract_id' => $contract?->id, 'comeback_of' => $d['comeback_of'] ?? null]);
            if (filled($d['km_in'] ?? null)) {
                $this->checkIn($job, ['km_in' => $d['km_in']] + $d, $by);
            }

            return $job->load('card.vehicle');
        });
    }

    /** একই গাড়ির অন্য খোলা কার্ড (শুধু সতর্ক করতে) */
    public static function openCards(?Vehicle $v, ?int $exceptJobId = null)
    {
        return $v?->exists ? RepairJob::whereNotIn('status', RepairJob::CLOSED)->whereHas('card', fn ($q) => $q->where('vehicle_id', $v->id))
            ->when($exceptJobId, fn ($q) => $q->whereKeyNot($exceptJobId))->orderByDesc('id')->get() : collect();
    }

    private function card(RepairJob $job): GarageCard
    {
        return $job->card ?? throw new RuntimeException('This is not a vehicle job card.');
    }

    /** খোলা কার্ড lock করে */
    private function lock(RepairJob $job): RepairJob
    {
        $job = RepairJob::lockForUpdate()->findOrFail($job->id);
        $this->card($job);
        if (! $job->isOpen()) {
            throw new RuntimeException("Job card {$job->job_no} is closed.");
        }

        return $job;
    }

    /** গাড়ি বুঝে নেয়া: কিলোমিটার, তেল, সাথের জিনিস */
    public function checkIn(RepairJob $job, array $d, User $by): void
    {
        DB::transaction(function () use ($job, $d, $by) {
            $job = $this->lock($job);
            $card = $this->card($job);
            $v = $card->vehicle;
            $km = filled($d['km_in'] ?? null) ? (int) $d['km_in'] : null;
            if ($km !== null && $km > 3000000) {
                throw new RuntimeException('Check the kilometres.');
            }
            $card->update(['km_in' => $km, 'fuel' => filled($d['fuel'] ?? null) ? max(0, min(8, (int) $d['fuel'])) : null, 'items' => array_values($d['items'] ?? []),
                'bay' => ($d['bay'] ?? null) ?: $card->bay, 'checked_in_at' => $card->checked_in_at ?? now(), 'checked_in_by' => $card->checked_in_by ?? $by->id]);
            if ($km !== null) {
                $this->saveKm($v, $km);
            }
        });
    }

    /** নতুন কিলোমিটার: দিনে গড় কত চলে সেটাও হিসাব হয় (আগের ভিজিট থেকে) */
    private function saveKm(Vehicle $v, int $km): void
    {
        $rows = GarageCard::where('vehicle_id', $v->id)->whereNotNull('km_in')->whereNotNull('checked_in_at')->orderBy('checked_in_at')->get(['km_in', 'checked_in_at']);
        $v->last_km = $km;
        $v->last_km_on = today();
        $first = $rows->first();
        $days = $first ? $first->checked_in_at->startOfDay()->diffInDays(today()) : 0;
        if ($days >= 7 && $km > $first->km_in) {
            $v->km_per_day = round(($km - $first->km_in) / $days, 2);
        }
        $this->saveServiceDue($v);
    }

    public function saveServiceDue(Vehicle $v): void
    {
        $dates = array_filter([$v->next_service_on, $this->kmDate($v)]);
        $v->service_due_on = $dates ? min($dates) : null;
        $v->save();
    }

    /** যে তারিখে গাড়ি পরের সার্ভিসের কিলোমিটারে পৌঁছাবে (গড় জানা থাকলে) */
    private function kmDate(Vehicle $v): ?Carbon
    {
        if (! $v->next_service_km || ! $v->last_km || ! $v->last_km_on) {
            return null;
        }
        $left = $v->next_service_km - $v->last_km;
        if ($left <= 0) {
            return Carbon::parse($v->last_km_on);
        }

        return $v->km_per_day > 0 ? Carbon::parse($v->last_km_on)->addDays((int) min(3650, ceil($left / $v->km_per_day))) : null;
    }

    public function saveInspection(RepairJob $job, ?string $text, User $by): void
    {
        DB::transaction(function () use ($job, $text, $by) {
            $job = $this->lock($job);
            $this->card($job)->update(['inspection' => $text ? mb_substr(trim($text), 0, 4000) : null]);
            if ($job->status === 'received') {
                $this->repairs->setStatus($job, 'diagnosing', 'Inspection written', $by);
            }
        });
    }

    // ---------- কাজ আর পার্টস (এস্টিমেট) ----------

    /** @param  array{garage_service_id?:?int, name?:?string, price?:mixed, mechanic_id?:?int, note?:?string}  $d */
    public function saveWork(RepairJob $job, ?GarageWork $work, array $d, User $by): GarageWork
    {
        return DB::transaction(function () use ($job, $work, $d, $by) {
            $job = $this->lock($job);
            $svc = ! empty($d['garage_service_id']) ? GarageService::find((int) $d['garage_service_id']) : null;
            $name = trim((string) ($d['name'] ?? '')) ?: (string) $svc?->name;
            if ($name === '') {
                throw new RuntimeException('Choose the work or write its name.');
            }
            $data = ['garage_service_id' => $svc?->id, 'name' => mb_substr($name, 0, 160), 'price' => round(max(0, (float) (filled($d['price'] ?? null) ? $d['price'] : $svc?->price ?? 0)), 2),
                'mechanic_id' => ($d['mechanic_id'] ?? null) ?: null, 'note' => ($d['note'] ?? null) ?: null];
            if ($work) {
                abort_unless($work->repair_job_id === $job->id, 404);
                $work->update($data);
            } else {
                $work = $job->works()->create($data + ['status' => 'todo', 'created_by' => $by->id]);
            }
            $this->syncCharge($job);

            return $work;
        });
    }

    public function removeWork(RepairJob $job, int $workId, User $by): void
    {
        DB::transaction(function () use ($job, $workId, $by) {
            $job = $this->lock($job);
            $w = $job->works()->findOrFail($workId);
            if ($w->purchase_id) {
                throw new RuntimeException('This work was done outside and the supplier bill is booked. Set the price to 0 instead.');
            }
            $w->delete();
            $job->events()->create(['note' => 'Work removed: '.$w->name, 'user_id' => $by->id]);
            $this->syncCharge($job);
        });
    }

    /** কার্ডের service_charge = কাজগুলোর যোগফল */
    private function syncCharge(RepairJob $job): void
    {
        $job->update(['service_charge' => round((float) $job->works()->sum('price'), 2)]);
    }

    /** এস্টিমেটে পার্টস (স্টক এখনো কমে না) */
    public function planPart(RepairJob $job, int $productId, ?int $variantId, float $qty, mixed $price, User $by): GaragePart
    {
        return DB::transaction(function () use ($job, $productId, $variantId, $qty, $price, $by) {
            $job = $this->lock($job);
            $p = Product::with('variants')->findOrFail($productId);
            $v = $variantId ? $p->variants->firstWhere('id', $variantId) : null;
            $name = $p->getTranslation('name', 'en');
            if ($p->has_variants && $p->variants->isNotEmpty() && ! $v) {
                throw new RuntimeException("{$name}: choose the variant.");
            }
            if (! Qty::validFor($p, Qty::of($qty)) || Qty::of($qty) <= 0) {
                throw new RuntimeException("{$name}: enter a correct quantity.");
            }

            return $job->garageParts()->create(['product_id' => $p->id, 'product_variant_id' => $v?->id, 'name' => mb_substr($name.($v ? ' — '.$v->label() : ''), 0, 255), 'qty' => Qty::of($qty), 'unit' => $p->unit,
                'unit_price' => round(is_numeric($price) ? max(0, (float) $price) : (float) ($v?->sale_price ?: $v?->price ?: $p->sale_price ?: $p->price), 2), 'created_by' => $by->id]);
        });
    }

    public function removePart(RepairJob $job, int $partId, User $by): void
    {
        DB::transaction(function () use ($job, $partId, $by) {
            $job = $this->lock($job);
            $g = $job->garageParts()->findOrFail($partId);
            if ($g->repair_part_id) {
                $this->repairs->removePart($job, $g->repair_part_id, $by);
            }
            $g->delete();
        });
    }

    /** স্টক থেকে পার্টস নেয়া (অনুমতির পর)। $ids খালি = বাকি সব। @return int কয়টা নেয়া হলো */
    public function issue(RepairJob $job, ?array $ids, User $by): int
    {
        return DB::transaction(function () use ($job, $ids, $by) {
            $job = $this->lock($job);
            $this->assertApproved($job, 'take the parts');
            $n = 0;
            foreach ($job->garageParts()->whereNull('repair_part_id')->when($ids, fn ($q) => $q->whereKey($ids))->get() as $g) {
                $part = $this->repairs->addPart($job, ['product_id' => $g->product_id, 'variant_id' => $g->product_variant_id, 'qty' => $g->qty, 'unit_price' => $g->unit_price], $by);
                $g->update(['repair_part_id' => $part->id]);
                $n++;
            }

            return $n;
        });
    }

    /** নেয়া পার্টস স্টকে ফেরত, এস্টিমেটে থেকে যায় */
    public function putBack(RepairJob $job, int $partId, User $by): void
    {
        DB::transaction(function () use ($job, $partId, $by) {
            $job = $this->lock($job);
            $g = $job->garageParts()->whereNotNull('repair_part_id')->findOrFail($partId);
            $this->repairs->removePart($job, $g->repair_part_id, $by);
            $g->update(['repair_part_id' => null]);
        });
    }

    public function applyPackage(RepairJob $job, GaragePackage $pkg, ?int $mechanicId, User $by): void
    {
        DB::transaction(function () use ($job, $pkg, $mechanicId, $by) {
            foreach ($pkg->works ?? [] as $w) {
                $this->saveWork($job, null, ['garage_service_id' => $w['garage_service_id'] ?? null, 'name' => $w['name'] ?? null, 'price' => $w['price'] ?? 0, 'mechanic_id' => $mechanicId], $by);
            }
            foreach ($pkg->parts ?? [] as $p) {
                [$pid, $vid] = \App\Filament\Support\ProductPicker::parse($p['item'] ?? null);
                $this->planPart($job, $pid, $vid, (float) ($p['qty'] ?? 1), $p['unit_price'] ?? null, $by);
            }
            $job->events()->create(['note' => 'Package added: '.$pkg->name, 'user_id' => $by->id]);
        });
    }

    // ---------- এস্টিমেট ও অনুমতি ----------

    /** এখনকার কাজ + পার্টস। @return array<string, array{type:string, name:string, qty:?string, amount:float}> */
    public function lines(RepairJob $job): array
    {
        $out = [];
        foreach ($job->works()->orderBy('id')->get() as $w) {
            $out['w'.$w->id] = ['type' => 'work', 'name' => $w->name, 'qty' => null, 'amount' => round($w->price, 2)];
        }
        $add = function (string $key, string $name, float $qty, ?string $unit, float $amount) use (&$out) {
            $q = ($out[$key]['n'] ?? 0) + $qty;
            $out[$key] = ['type' => 'part', 'name' => $name, 'n' => $q, 'qty' => Qty::label($q, $unit), 'amount' => round(($out[$key]['amount'] ?? 0) + $amount, 2)];
        };
        foreach ($job->garageParts()->whereNull('repair_part_id')->orderBy('id')->get() as $p) {
            $add('p'.$p->product_id.'-'.($p->product_variant_id ?? 0), $p->name, $p->qty, $p->unit, $p->total());
        }
        foreach (RepairPart::where('repair_job_id', $job->id)->orderBy('id')->get() as $p) {
            $add('p'.$p->product_id.'-'.($p->product_variant_id ?? 0), $p->name, $p->qty, $p->unit, $p->total());
        }

        return array_map(function ($l) {
            unset($l['n']);

            return $l;
        }, $out);
    }

    public static function sum(array $lines): float
    {
        return round(array_sum(array_column($lines, 'amount')), 2);
    }

    /** অনুমোদিত তালিকার মধ্যে আছে কিনা: নতুন লাইন বা বেশি দাম = না */
    private static function covers(array $approved, array $now): bool
    {
        foreach ($now as $key => $l) {
            if (! isset($approved[$key]) || $l['amount'] > (float) $approved[$key]['amount'] + 0.009) {
                return false;
            }
        }

        return true;
    }

    /** empty (কিছু নেই) | off (সেটিং বন্ধ) | approved | waiting | rejected | needed */
    public function approvalState(RepairJob $job): string
    {
        $now = $this->lines($job);
        if (! $now) {
            return 'empty';
        }
        if (! $this->needApproval()) {
            return 'off';
        }
        $ok = $job->approvals()->where('status', 'approved')->first();
        if ($ok && self::covers($ok->lines, $now)) {
            return 'approved';
        }
        $last = $job->approvals()->first();
        if ($last && $last->status !== 'approved' && self::covers($last->lines, $now) && in_array($last->status, ['waiting', 'rejected'], true)) {
            return $last->status;
        }

        return 'needed';
    }

    private function assertApproved(RepairJob $job, string $what): void
    {
        if (! in_array($s = $this->approvalState($job), ['approved', 'off', 'empty'], true)) {
            throw new RuntimeException(($s === 'waiting' ? 'The customer has not answered the estimate yet.' : ($s === 'rejected' ? 'The customer rejected this estimate.' : 'The customer has not approved this estimate (new work, new parts or a higher price).'))." Get the approval first, then {$what}.");
        }
    }

    /** এস্টিমেট পাঠানো: কাস্টমার /job/{token} থেকে Approve বা Reject করবে */
    public function sendEstimate(RepairJob $job, bool $sms, User $by): GarageApproval
    {
        $a = DB::transaction(function () use ($job, $by) {
            $job = $this->lock($job);
            $a = $this->newApproval($job, 'link', $by);
            if ($job->status !== 'approval') {
                $this->repairs->setStatus($job, 'approval', 'Estimate sent: Tk '.number_format($a->total, 2), $by);
            }

            return $a;
        });
        if ($sms) {
            $job->refresh();
            SendRepairSms::dispatch($job->id, $this->estimateSms($job, $a));
        }

        return $a;
    }

    public function estimateSms(RepairJob $job, GarageApproval $a): string
    {
        return Brand::name().': '.$this->plate($job).', the estimate is Tk '.number_format($a->total, $a->total == floor($a->total) ? 0 : 2).'. See it and approve: '.$job->publicUrl();
    }

    private function plate(RepairJob $job): string
    {
        return (string) $this->card($job)->vehicle->plate;
    }

    private function newApproval(RepairJob $job, string $via, User $by): GarageApproval
    {
        $lines = $this->lines($job);
        if (! $lines) {
            throw new RuntimeException('Add the work or parts first.');
        }
        $job->approvals()->where('status', 'waiting')->update(['status' => 'replaced']);

        return $job->approvals()->create(['lines' => $lines, 'total' => self::sum($lines), 'status' => 'waiting', 'via' => $via, 'created_by' => $by->id]);
    }

    /** কাস্টমার ফোনে বা সামনে রাজি হয়েছে — স্টাফ লেখে (কে, কখন) */
    public function recordApproval(RepairJob $job, string $via, string $who, ?string $note, User $by): GarageApproval
    {
        if (! in_array($via, ['phone', 'counter'], true) || trim($who) === '') {
            throw new RuntimeException('Write who agreed.');
        }

        return DB::transaction(function () use ($job, $via, $who, $note, $by) {
            $job = $this->lock($job);
            $a = $this->newApproval($job, $via, $by);
            $a->update(['status' => 'approved', 'answered_name' => mb_substr(trim($who), 0, 120), 'note' => $note ? mb_substr($note, 0, 500) : null, 'answered_at' => now()]);
            $this->afterAnswer($job, $a, $by);

            return $a;
        });
    }

    /** কাস্টমারের নিজের উত্তর (পাবলিক পাতা)। তালিকা এর মধ্যে বদলালে পুরনো পাতায় চাপা চলবে না। */
    public function answer(RepairJob $job, int $approvalId, bool $yes, ?string $note, ?string $ip): void
    {
        DB::transaction(function () use ($job, $approvalId, $yes, $note, $ip) {
            $job = $this->lock($job);
            $a = $job->approvals()->where('status', 'waiting')->lockForUpdate()->find($approvalId);
            if (! $a || ! self::covers($a->lines, $this->lines($job))) {
                throw new RuntimeException('The estimate has changed. Please read the new one.');
            }
            $a->update(['status' => $yes ? 'approved' : 'rejected', 'answered_name' => $job->name, 'note' => $note ? mb_substr($note, 0, 500) : null, 'answered_at' => now(), 'ip' => $ip]);
            $this->afterAnswer($job, $a, null);
        });
    }

    private function afterAnswer(RepairJob $job, GarageApproval $a, ?User $by): void
    {
        $yes = $a->status === 'approved';
        $text = ($yes ? 'Estimate approved' : 'Estimate rejected').': Tk '.number_format($a->total, 2).' ('.GarageApproval::VIA[$a->via].', '.$a->answered_name.')'.($a->note ? ' — '.$a->note : '');
        $to = $yes && $job->status === 'approval' ? 'repairing' : $job->status;
        $job->events()->create(['from_status' => $job->status, 'to_status' => $to, 'note' => mb_substr($text, 0, 500), 'user_id' => $by?->id]);
        $job->update(['status' => $to, 'estimate' => $yes ? $a->total : $job->estimate]);
    }

    // ---------- কাজের অবস্থা ----------

    /** মিস্ত্রি বা ম্যানেজার: শুরু / শেষ / আবার খোলা */
    public function setWork(GarageWork $work, string $to, User $by): void
    {
        if (! isset(GarageWork::STATES[$to])) {
            throw new RuntimeException('Choose a status.');
        }
        DB::transaction(function () use ($work, $to, $by) {
            $job = $this->lock($work->job()->firstOrFail());
            $work = $job->works()->lockForUpdate()->findOrFail($work->id);
            if ($work->status === $to) {
                return;
            }
            if ($to !== 'todo') {
                $this->assertApproved($job, 'start the work');
            }
            $work->update(match ($to) {
                'doing' => ['status' => 'doing', 'started_at' => $work->started_at ?? now(), 'done_at' => null],
                'done' => ['status' => 'done', 'started_at' => $work->started_at ?? now(), 'done_at' => now(), 'commission_percent' => $work->supplier_id ? 0 : $this->commissionFor($work)],
                default => ['status' => 'todo', 'started_at' => null, 'done_at' => null],
            });
            $job->events()->create(['note' => $work->name.': '.GarageWork::STATES[$to][0], 'user_id' => $by->id]);
            if ($to !== 'done' && $this->card($job)->final_checked_at) {
                $job->card->update(['final_checked_at' => null, 'final_checked_by' => null, 'final_check' => null]); // কাজ আবার খুললে শেষ চেকও আবার
            }
            if ($to !== 'todo' && in_array($job->status, ['received', 'diagnosing', 'approval', 'parts'], true) || ($to !== 'done' && $job->status === RepairJob::READY)) {
                $this->repairs->setStatus($job, 'repairing', null, $by);
            }
        });
    }

    public function commissionFor(GarageWork $w): float
    {
        return (float) ($w->service?->commission_percent ?? $this->settings->get(self::COMMISSION, 0));
    }

    /** শেষ চেক + Ready। তালিকার সব টিক না হলে, বা কাজ বাকি থাকলে Ready হয় না। */
    public function finalCheck(RepairJob $job, array $ticked, bool $sms, User $by): void
    {
        DB::transaction(function () use ($job, $ticked, $by) {
            $job = $this->lock($job);
            $this->assertReadyable($job);
            $list = $this->checklist();
            if ($left = array_diff($list, $ticked)) {
                throw new RuntimeException('Final check is not complete: '.implode(', ', $left).'.');
            }
            $this->card($job)->update(['final_check' => $list, 'final_checked_at' => now(), 'final_checked_by' => $by->id]);
            if ($job->status !== RepairJob::READY) {
                $this->repairs->setStatus($job, RepairJob::READY, 'Final check done', $by);
            }
        });
        if ($sms) {
            $job->refresh()->load('parts', 'payments');
            SendRepairSms::dispatch($job->id, $this->readySms($job));
        }
    }

    private function assertReadyable(RepairJob $job): void
    {
        $this->assertApproved($job, 'finish the job card');
        if ($n = $job->works()->where('status', '!=', 'done')->count()) {
            throw new RuntimeException($n === 1 ? 'One work is not finished yet.' : "{$n} works are not finished yet.");
        }
        if ($n = $job->garageParts()->whereNull('repair_part_id')->count()) {
            throw new RuntimeException($n === 1 ? 'One part in the estimate is not taken from stock. Take it or remove it.' : "{$n} parts in the estimate are not taken from stock. Take them or remove them.");
        }
    }

    public function readySms(RepairJob $job): string
    {
        $due = round(max(0, $this->repairs->bill($job)['total'] - $job->advance()), 2);

        return Brand::name().': '.$this->plate($job).' is ready. '.($due > 0 ? 'To pay: Tk '.number_format($due, $due == floor($due) ? 0 : 2).'. ' : '').'Please collect it. See: '.$job->publicUrl();
    }

    // ---------- বিল, গেট পাস ----------

    public static function canRelease(?User $u): bool
    {
        return Permissions::allows($u, 'garage', 'release');
    }

    /**
     * বিল (Repairs::deliver) + পরের সার্ভিস + পুরো টাকা দিলে সাথে সাথে গেট পাস।
     *
     * @param  array{discount?:mixed, paid?:mixed, method?:?string, reference?:?string, next_service_on?:?string, next_service_km?:mixed, release?:bool, gate_note?:?string}  $d
     */
    public function bill(RepairJob $job, array $d, User $by): RepairJob
    {
        return DB::transaction(function () use ($job, $d, $by) {
            $job = $this->lock($job);
            if ($job->status !== RepairJob::READY || ! $this->card($job)->final_checked_at) {
                throw new RuntimeException('Do the final check first (Ready).');
            }
            $this->assertReadyable($job);
            $this->syncCharge($job);
            $job = $this->repairs->deliver($job, ['service_charge' => $job->service_charge] + $d, $by);
            $v = $job->card->vehicle;
            $v->next_service_on = ($d['next_service_on'] ?? null) ?: null;
            $v->next_service_km = filled($d['next_service_km'] ?? null) ? (int) $d['next_service_km'] : null;
            $this->saveServiceDue($v);
            if ($this->due($job) <= 0 || $job->card->contract_id || (! empty($d['release']) && self::canRelease($by))) {
                $this->gatePass($job, $d['gate_note'] ?? null, $by);
            }

            return $job->refresh();
        });
    }

    public function due(RepairJob $job): float
    {
        return $job->order_id && $job->order ? (float) $job->order()->first()->posDue() : 0.0;
    }

    /** গাড়ি বের হওয়ার কাগজ: পুরো টাকা দিলে, অথবা "Release on due" অনুমতি যার আছে সে */
    public function gatePass(RepairJob $job, ?string $note, User $by): GarageCard
    {
        return DB::transaction(function () use ($job, $note, $by) {
            $job = RepairJob::lockForUpdate()->findOrFail($job->id);
            $card = $this->card($job);
            if ($job->isOpen()) {
                throw new RuntimeException('Make the bill first, then the gate pass.');
            }
            if ($card->gate_pass_no) {
                throw new RuntimeException('Gate pass '.$card->gate_pass_no.' was already given.');
            }
            $due = $this->due($job);
            if ($due > 0 && ! $card->contract_id && ! self::canRelease($by)) { // চুক্তির গাড়ির টাকা মাসিক বিলে
                throw new RuntimeException('Tk '.number_format($due, 2).' is due. Take the money, or ask someone who may release a vehicle on due.');
            }
            $last = GarageCard::whereNotNull('gate_pass_no')->lockForUpdate()->orderByRaw('length(gate_pass_no) desc, gate_pass_no desc')->value('gate_pass_no');
            $card->update(['gate_pass_no' => 'GP-'.str_pad((string) ($last ? (int) substr($last, 3) + 1 : 1), 6, '0', STR_PAD_LEFT), 'gate_out_at' => now(), 'gate_out_by' => $by->id, 'gate_note' => $note ? mb_substr($note, 0, 300) : null, 'bay' => null]);
            $job->events()->create(['note' => 'Gate pass '.$card->gate_pass_no.($due > 0 ? ', released with due Tk '.number_format($due, 2) : ''), 'user_id' => $by->id]);

            return $card;
        });
    }

    public function cancel(RepairJob $job, ?string $why, string $method, User $by): void
    {
        DB::transaction(function () use ($job, $why, $method, $by) {
            $job = $this->lock($job);
            if ($cost = (float) $job->works()->whereNotNull('purchase_id')->sum('outside_cost')) {
                app(\App\Services\Accounting\AutoPoster::class)->outsideWorkLost($job, $cost); // সাপ্লায়ারের দেনা থাকে, খরচ ক্ষতিতে
            }
            $job->approvals()->where('status', 'waiting')->update(['status' => 'replaced']);
            $this->repairs->cancel($job, $why, $method, $by);
            $job->garageParts()->update(['repair_part_id' => null]);
        });
    }

    // ---------- বাইরে করানো কাজ ----------

    /**
     * সাপ্লায়ারের দেনা = পণ্য ছাড়া একটা Received পারচেজ (Supplier ledger, টাকা দেয়া আগের মতো); কাস্টমারের দাম কাজের price।
     * হিসাব: এখন Dr Inventory / Cr Supplier payable; বিলের সময় Dr COGS / Cr Inventory (order item-এর unit_cost)।
     */
    public function sendOutside(RepairJob $job, GarageWork $work, int $supplierId, float $cost, ?string $invoice, User $by): void
    {
        if (! Modules::enabled('purchases')) {
            throw new RuntimeException('Outside work needs the Purchase & suppliers module.');
        }
        if ($cost <= 0) {
            throw new RuntimeException('Enter what the supplier charges.');
        }
        DB::transaction(function () use ($job, $work, $supplierId, $cost, $invoice, $by) {
            $job = $this->lock($job);
            $work = $job->works()->lockForUpdate()->findOrFail($work->id);
            if ($work->purchase_id) {
                throw new RuntimeException('The supplier bill of this work is already booked.');
            }
            $this->assertApproved($job, 'send the work outside');
            $s = Supplier::findOrFail($supplierId);
            $cost = round($cost, 2);
            $p = Purchase::create(['purchase_no' => Purchase::nextNumber(), 'supplier_id' => $s->id, 'warehouse_id' => $job->warehouse_id, 'purchase_date' => today()->toDateString(), 'status' => Purchase::ORDERED,
                'subtotal' => 0, 'other_cost' => $cost, 'total' => $cost, 'paid' => 0, 'supplier_invoice' => $invoice ?: null, 'note' => mb_substr('Outside work, '.$job->job_no.' ('.$this->plate($job).'): '.$work->name, 0, 500), 'created_by' => $by->id]);
            $p->update(['status' => Purchase::RECEIVED, 'received_at' => now(), 'received_by' => $by->id]);
            $work->update(['supplier_id' => $s->id, 'outside_cost' => $cost, 'purchase_id' => $p->id, 'mechanic_id' => null, 'status' => 'doing', 'started_at' => $work->started_at ?? now()]);
            $job->events()->create(['note' => 'Sent outside: '.$work->name.' — '.$s->name, 'user_id' => $by->id]);
        });
    }

    // ---------- মিস্ত্রি ----------

    /** মিস্ত্রির নিজের কাজ (খোলা কার্ড) */
    public static function worksOf(int $userId)
    {
        return GarageWork::where('mechanic_id', $userId)->whereHas('job', fn ($q) => $q->whereNotIn('status', RepairJob::CLOSED));
    }

    /** মিস্ত্রির মাসের কমিশন: শেষ হওয়া কাজের মজুরির %, বাতিল কার্ড বাদে। @return array<int, array{works:int, labour:float, amount:float}> user id => */
    public static function commissions(array $userIds, string $month): array
    {
        if (! $userIds || ! self::on()) {
            return [];
        }
        $from = Carbon::parse($month.'-01')->startOfMonth();

        return DB::table('garage_works as w')->join('repair_jobs as j', 'j.id', '=', 'w.repair_job_id')->whereIn('w.mechanic_id', $userIds)->where('w.status', 'done')->where('j.status', '!=', RepairJob::CANCELLED)
            ->whereBetween('w.done_at', [$from, $from->copy()->endOfMonth()])->groupBy('w.mechanic_id')
            ->selectRaw('w.mechanic_id u, count(*) n, sum(w.price) s, sum(round(w.price * coalesce(w.commission_percent, 0) / 100, 2)) a')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->u => ['works' => (int) $r->n, 'labour' => (float) $r->s, 'amount' => round((float) $r->a, 2)]])->all();
    }

    /** কোনো কমিশনের হার বসানো আছে কিনা */
    public static function commissionOn(): bool
    {
        return self::on() && ((float) app(SettingsRepository::class)->get(self::COMMISSION, 0) > 0 || GarageService::where('commission_percent', '>', 0)->exists());
    }
}
