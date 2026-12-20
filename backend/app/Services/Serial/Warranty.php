<?php

namespace App\Services\Serial;

use App\Jobs\SendWarrantySms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductSerial;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * ওয়ারেন্টি ক্লেইম (মডিউল serials, v1.33.0):
 * Received → Checking → (Sent to supplier → Back) → Ready (Repaired / Replaced / Rejected) → Given back।
 * - বদল (Replace): স্টক থেকে নতুন পিস যায়, ওয়ারেন্টি পুরনোটার বাকি দিন থেকে চলে; পুরনো পিস "Replaced"।
 * - ওয়ারেন্টির বাইরে মেরামত: চার্জ নেয়া যায়, টাকা পেলে হিসাবে Other income।
 * - কাস্টমারকে SMS (চালু থাকলে): ক্লেইম গ্রহণ আর মাল রেডি — queue job।
 */
class Warranty
{
    public const SMS_ON = 'warranty.sms_on';

    public const SMS_RECEIVED = 'warranty.sms_received';

    public const SMS_READY = 'warranty.sms_ready';

    public const PUBLIC_CHECK = 'warranty.public_check';

    public const DEFAULT_RECEIVED = 'Your warranty claim {claim} for {product} is received. We will let you know when it is ready. - {shop}';

    public const DEFAULT_READY = 'Your {product} (claim {claim}) is ready. Please collect it. - {shop}';

    public function __construct(private Serials $serials, private SettingsRepository $settings) {}

    /**
     * নতুন ক্লেইম: সিরিয়াল দিয়ে (বা সিরিয়াল ছাড়া পণ্যে অর্ডারের লাইন দিয়ে)।
     *
     * @param  array{problem:string, name?:?string, phone?:?string, photos?:array, note?:?string}  $data
     */
    public function open(?ProductSerial $serial, ?OrderItem $item, array $data, ?User $by = null): WarrantyClaim
    {
        if (! $serial && ! $item) {
            throw new RuntimeException('Choose the product (serial number or invoice line).');
        }
        if ($serial && $serial->claims()->whereIn('status', WarrantyClaim::OPEN)->exists()) {
            throw new RuntimeException('This piece already has an open claim.');
        }
        if ($serial && $serial->status !== ProductSerial::SOLD) {
            throw new RuntimeException('Serial '.$serial->serial.' is '.(ProductSerial::STATUSES[$serial->status] ?? $serial->status).' — only a sold piece can be claimed.');
        }
        $order = $serial?->order ?? ($item ? Order::withoutGlobalScope('branch')->find($item->order_id) : null);
        $item ??= $serial?->orderItem;
        $until = $serial ? $serial->warranty_until : ($item && $order ? Serials::itemWarrantyUntil($item, $order) : null);
        $inWarranty = $until !== null && $until->copy()->endOfDay()->isFuture();
        $phone = \App\Support\Phone::normalize((string) ($data['phone'] ?? '')) ?: ($order?->phone ?? '');

        $claim = DB::transaction(function () use ($serial, $item, $order, $data, $by, $inWarranty, $phone) {
            $c = WarrantyClaim::create([
                'claim_no' => WarrantyClaim::nextNumber(), 'product_serial_id' => $serial?->id, 'order_id' => $order?->id, 'order_item_id' => $item?->id,
                'product_id' => $serial?->product_id ?? $item?->product_id, 'customer_id' => $serial?->customer_id ?? $order?->customer_id,
                'name' => trim((string) ($data['name'] ?? '')) ?: ($order?->name ?? 'Customer'), 'phone' => $phone,
                'problem' => trim((string) $data['problem']), 'photos' => array_values($data['photos'] ?? []) ?: null,
                'status' => WarrantyClaim::RECEIVED, 'in_warranty' => $inWarranty, 'staff_note' => $data['note'] ?? null, 'created_by' => $by?->id,
            ]);
            if ($serial) {
                $serial->update(['status' => ProductSerial::CLAIM]);
                $this->serials->log($serial, 'claim', $c->claim_no.': '.mb_substr($c->problem, 0, 150), $c, $by?->id);
            }

            return $c;
        });
        $this->sms($claim, 'received');

        return $claim;
    }

    public function checking(WarrantyClaim $c, ?User $by = null): WarrantyClaim
    {
        $this->expect($c, [WarrantyClaim::RECEIVED]);
        $c->update(['status' => WarrantyClaim::CHECKING]);
        $this->note($c, 'Checking', $by);

        return $c;
    }

    public function toSupplier(WarrantyClaim $c, ?int $supplierId, ?User $by = null): WarrantyClaim
    {
        $this->expect($c, [WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING]);
        $supplierId ??= $c->serial?->supplier_id;
        DB::transaction(function () use ($c, $supplierId, $by) {
            $c->update(['status' => WarrantyClaim::AT_SUPPLIER, 'supplier_id' => $supplierId, 'sent_to_supplier_at' => now()]);
            if ($s = $c->serial) {
                $s->update(['status' => ProductSerial::AT_SUPPLIER]);
                $this->serials->log($s, 'to_supplier', $c->claim_no.($c->supplier ? ' → '.$c->supplier->name : ''), $c, $by?->id);
            }
        });

        return $c;
    }

    public function backFromSupplier(WarrantyClaim $c, ?User $by = null): WarrantyClaim
    {
        $this->expect($c, [WarrantyClaim::AT_SUPPLIER]);
        DB::transaction(function () use ($c, $by) {
            $c->update(['status' => WarrantyClaim::CHECKING, 'back_from_supplier_at' => now()]);
            if ($s = $c->serial) {
                $s->update(['status' => ProductSerial::CLAIM]);
                $this->serials->log($s, 'from_supplier', $c->claim_no, $c, $by?->id);
            }
        });

        return $c;
    }

    /** মেরামত হয়েছে / বাতিল (কাভার করে না) → Ready; চার্জ থাকলে লেখা */
    public function resolve(WarrantyClaim $c, string $resolution, float $charge = 0, ?string $note = null, ?User $by = null): WarrantyClaim
    {
        if (! in_array($resolution, ['repaired', 'rejected'], true)) {
            throw new RuntimeException('Unknown result.');
        }
        $this->expect($c, [WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING, WarrantyClaim::AT_SUPPLIER]);
        $c->update(['status' => WarrantyClaim::READY, 'resolution' => $resolution, 'ready_at' => now(),
            'charge' => round(max(0, $charge), 2), 'back_from_supplier_at' => $c->status === WarrantyClaim::AT_SUPPLIER ? now() : $c->back_from_supplier_at]);
        if ($s = $c->serial) {
            $s->update(['status' => ProductSerial::CLAIM]);
        }
        $this->note($c, WarrantyClaim::RESOLUTIONS[$resolution].($note ? ' — '.$note : ''), $by);
        $this->sms($c, 'ready');

        return $c;
    }

    /**
     * নতুন পিস দিয়ে বদল। সিরিয়ালের পণ্যে নতুন সিরিয়াল (স্টকে থাকা) লাগে; ওয়ারেন্টি পুরনোটার শেষ তারিখ পর্যন্ত।
     * সিরিয়াল ছাড়া পণ্যে ডিফল্ট গুদাম থেকে ১টা কমে।
     */
    public function replace(WarrantyClaim $c, ?string $newSerial, ?User $by = null): WarrantyClaim
    {
        $this->expect($c, [WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING, WarrantyClaim::AT_SUPPLIER]);
        $stock = app(\App\Services\Inventory\StockService::class);

        return DB::transaction(function () use ($c, $newSerial, $by, $stock) {
            $old = $c->serial;
            if ($old) {
                $new = Serials::q()->where('product_id', $old->product_id)->where('serial', trim((string) $newSerial))->lockForUpdate()->first();
                if (! $new || $new->status !== ProductSerial::IN_STOCK) {
                    throw new RuntimeException('Scan a new piece of the same product that is in stock.');
                }
                $stock->move($new->product_id, $new->product_variant_id, $new->warehouse_id ?: $stock->defaultWarehouse()->id, -1, 'warranty', $c,
                    $new->unit_cost !== null ? (float) $new->unit_cost : null, $c->claim_no.' — replacement for '.$old->serial);
                $new->update(['status' => ProductSerial::SOLD, 'order_id' => $old->order_id, 'order_item_id' => $old->order_item_id, 'customer_id' => $old->customer_id,
                    'sold_at' => now(), 'warranty_months' => $old->warranty_months, 'warranty_starts' => $old->warranty_starts, 'warranty_until' => $old->warranty_until]);
                $this->serials->log($new, 'replacement', $c->claim_no.' — instead of '.$old->serial, $c, $by?->id);
                // পুরনো পিস দোকানের কাছে (সাপ্লায়ারকে পাঠানো/নষ্ট — Serial numbers পাতা থেকে)
                $old->update(['status' => ProductSerial::REPLACED, 'order_item_id' => null, 'customer_id' => null]);
                $this->serials->log($old, 'replaced', $c->claim_no.' — new piece '.$new->serial, $c, $by?->id);
                $c->update(['replacement_serial_id' => $new->id]);
            } elseif ($c->product_id) {
                $item = $c->orderItem;
                $stock->move($c->product_id, $item?->product_variant_id, $stock->defaultWarehouse()->id, -1, 'warranty', $c, null, $c->claim_no.' — replacement');
            }
            $c->update(['status' => WarrantyClaim::READY, 'resolution' => 'replaced', 'ready_at' => now()]);
            $this->note($c, 'Replaced'.($c->replacement ? ' with '.$c->replacement->serial : ''), $by);
            DB::afterCommit(fn () => $this->sms($c->fresh(), 'ready'));

            return $c;
        });
    }

    /** কাস্টমারকে ফেরত দেয়া (চার্জ থাকলে টাকা নেয়া) → ক্লেইম বন্ধ */
    public function deliver(WarrantyClaim $c, ?string $method = null, ?User $by = null): WarrantyClaim
    {
        $this->expect($c, [WarrantyClaim::READY]);
        if ((float) $c->charge > 0 && ! array_key_exists((string) $method, \App\Models\OrderPayment::METHODS)) {
            throw new RuntimeException('Choose how the customer paid the charge.');
        }

        return DB::transaction(function () use ($c, $method, $by) {
            $c->update(['status' => WarrantyClaim::DELIVERED, 'closed_at' => now(),
                'charge_paid' => (float) $c->charge > 0, 'charge_method' => (float) $c->charge > 0 ? $method : null]);
            if (($s = $c->serial) && $s->status === ProductSerial::CLAIM) {
                $s->update(['status' => ProductSerial::SOLD]); // মেরামত/বাতিল — পিস আবার কাস্টমারের
                $this->serials->log($s, 'claim_status', $c->claim_no.' given back ('.(WarrantyClaim::RESOLUTIONS[$c->resolution] ?? '-').')', $c, $by?->id);
            }
            $this->note($c, 'Given back to customer'.((float) $c->charge > 0 ? ' — charge ৳'.number_format((float) $c->charge).' paid' : ''), $by);
            if ((float) $c->charge > 0) {
                DB::afterCommit(fn () => app(\App\Services\Accounting\AutoPoster::class)->warrantyCharge($c->fresh()));
            }

            return $c;
        });
    }

    public function cancel(WarrantyClaim $c, ?string $reason = null, ?User $by = null): WarrantyClaim
    {
        $this->expect($c, [WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING]);
        DB::transaction(function () use ($c, $reason, $by) {
            $c->update(['status' => WarrantyClaim::CANCELLED, 'closed_at' => now()]);
            if (($s = $c->serial) && $s->status === ProductSerial::CLAIM) {
                $s->update(['status' => ProductSerial::SOLD]);
                $this->serials->log($s, 'claim_status', $c->claim_no.' cancelled', $c, $by?->id);
            }
            $this->note($c, 'Cancelled'.($reason ? ' — '.$reason : ''), $by);
        });

        return $c;
    }

    private function expect(WarrantyClaim $c, array $statuses): void
    {
        if (! in_array($c->fresh()->status, $statuses, true)) {
            throw new RuntimeException('This claim is '.strtolower(WarrantyClaim::STATUSES[$c->fresh()->status] ?? $c->status).' now.');
        }
    }

    private function note(WarrantyClaim $c, string $line, ?User $by): void
    {
        $line = now()->format('d M, h:i A').' · '.($by?->name ?? 'Staff').': '.$line;
        $c->forceFill(['staff_note' => trim(($c->staff_note ? $c->staff_note."\n" : '').$line)])->save();
    }

    /** কাস্টমারকে SMS (সেটিংসে চালু থাকলে; queue — বাইরের API) */
    public function sms(WarrantyClaim $c, string $kind): void
    {
        if ((string) $this->settings->get(self::SMS_ON, '1') !== '1' || ! preg_match('/^01\d{9}$/', (string) $c->phone)) {
            return;
        }
        if ($c->customer_id && ($cu = Customer::find($c->customer_id)) && \App\Models\DemoRecord::has($cu)) {
            return; // ডেমো কাস্টমারের নম্বরে কখনো SMS নয়
        }
        $tpl = (string) ($kind === 'ready' ? $this->settings->get(self::SMS_READY, self::DEFAULT_READY) : $this->settings->get(self::SMS_RECEIVED, self::DEFAULT_RECEIVED));
        $text = strtr($tpl ?: ($kind === 'ready' ? self::DEFAULT_READY : self::DEFAULT_RECEIVED), [
            '{claim}' => $c->claim_no, '{product}' => mb_substr((string) ($c->product?->name ?? 'product'), 0, 40),
            '{name}' => $c->name, '{shop}' => \App\Support\Brand::name(),
        ]);
        SendWarrantySms::dispatch($c->id, $text, $kind)->afterCommit();
    }
}
