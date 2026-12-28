<?php

namespace App\Services\Repair;

use App\Jobs\SendRepairSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\RepairJob;
use App\Models\RepairPart;
use App\Models\RepairPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\AutoPoster;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\CostResolver;
use App\Services\Accounting\Ledger;
use App\Services\Accounting\Vat;
use App\Services\Inventory\StockService;
use App\Services\Order\OrderNumberGenerator;
use App\Services\Pos\PosService;
use App\Services\Sales\StoreSales;
use App\Services\Serial\Serials;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Phone;
use App\Support\Qty;
use App\Sync\Node;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Repair / Service center (plan.md §১৪.ট-৭)।
 * - পার্টস যোগ করলেই স্টক কমে (movement "repair"); সরালে বা জব বাতিল হলে ফেরত।
 * - অগ্রিম: Dr ক্যাশ/বিকাশ, Cr Customer advances।
 * - Deliver = দোকানের বিক্রির (source store, INV-) একটা অর্ডার: পার্টস + সার্ভিস চার্জ। তাই বাকি, Due book, কাস্টমারের খাতা, রিপোর্ট আগের নিয়মে।
 *   অগ্রিম অর্ডারের পেমেন্টে "advance" নামে বসে (Dr Customer advances)। সার্ভিস চার্জ "Repair income" হিসাবে।
 */
class Repairs
{
    public const MODULE = 'repairs';
    public const TERMS = 'repairs.terms';
    public const READY_SMS = 'repairs.ready_sms';
    public const PREFIX = 'JC-';

    public function __construct(private SettingsRepository $settings, private StockService $stock) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    public function readySmsDefault(): bool
    {
        return (string) $this->settings->get(self::READY_SMS, '1') === '1';
    }

    /** এই দোকানের বিক্রি করা পিস? */
    public static function piece(?string $serial): ?ProductSerial
    {
        $serial = trim((string) $serial);

        return $serial !== '' && Serials::on() ? Serials::q()->with('product')->where('serial', $serial)->first() : null;
    }

    public function save(?RepairJob $job, array $d, User $by): RepairJob
    {
        if ($job && ! $job->isOpen()) {
            throw new RuntimeException("Job {$job->job_no} is closed.");
        }
        $phone = Phone::normalize((string) ($d['phone'] ?? ''));
        if (! $phone) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        $piece = self::piece($d['serial'] ?? null);
        $data = collect($d)->only(['name', 'address', 'device_type', 'brand', 'model', 'serial', 'problem', 'accessories', 'estimate', 'technician_id', 'warehouse_id', 'promised_on', 'note', 'in_warranty'])->all()
            + ['in_warranty' => false];
        $data = ['phone' => $phone, 'customer_id' => Customer::firstOrCreate(['phone' => $phone], ['name' => trim((string) $d['name']), 'address' => $d['address'] ?? null])->id, 'product_serial_id' => $piece?->id,
            'warehouse_id' => ($d['warehouse_id'] ?? null) ?: $job?->warehouse_id ?: StoreSales::defaultWarehouse($by) ?? $this->stock->currentWarehouse()->id] + $data;
        if ($job) {
            if ($job->warehouse_id !== (int) $data['warehouse_id'] && $job->parts()->exists()) {
                throw new RuntimeException('Remove the parts first, then change the warehouse.');
            }
            $job->update($data);

            return $job;
        }

        return DB::transaction(function () use ($data, $d, $by) {
            $last = RepairJob::query()->lockForUpdate()->orderByDesc('id')->value('job_no');
            $n = $last ? (int) substr((string) $last, strlen(self::PREFIX)) + 1 : 1;
            $job = RepairJob::create($data + ['job_no' => self::PREFIX.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'token' => Str::random(12), 'status' => 'received', 'created_by' => $by->id]);
            $job->events()->create(['to_status' => 'received', 'user_id' => $by->id]);
            if ((float) ($d['advance'] ?? 0) > 0) {
                $this->takeAdvance($job, (float) $d['advance'], (string) ($d['advance_method'] ?? 'cash'), $d['advance_reference'] ?? null, $by);
            }

            return $job;
        });
    }

    /** খোলা জব lock করে */
    private function lock(RepairJob $job): RepairJob
    {
        $job = RepairJob::lockForUpdate()->findOrFail($job->id);
        if (! $job->isOpen()) {
            throw new RuntimeException("Job {$job->job_no} is already ".strtolower(RepairJob::STATES[$job->status][0]).'.');
        }

        return $job;
    }

    public function setStatus(RepairJob $job, string $to, ?string $note, User $by, bool $sms = false): void
    {
        if (! isset(RepairJob::STATES[$to]) || in_array($to, RepairJob::CLOSED, true)) {
            throw new RuntimeException('Choose a status.');
        }
        DB::transaction(function () use ($job, $to, $note, $by) {
            $job = $this->lock($job);
            if ($job->status === $to && ! filled($note)) {
                return;
            }
            $job->events()->create(['from_status' => $job->status, 'to_status' => $to, 'note' => $note ? mb_substr($note, 0, 500) : null, 'user_id' => $by->id]);
            $job->update(['status' => $to] + ($to === RepairJob::READY ? ['ready_at' => now()] : []));
        });
        if ($sms) {
            $job->refresh()->load('parts', 'payments');
            SendRepairSms::dispatch($job->id, $this->smsText($job));
        }
    }

    public function smsText(RepairJob $job): string
    {
        $m = fn (float $v) => 'Tk '.number_format($v, $v == floor($v) ? 0 : 2);
        $due = round(max(0, $this->bill($job)['total'] - $job->advance()), 2);
        $what = match ($job->status) {
            RepairJob::READY => 'your '.$job->device().' is ready. '.($due > 0 ? 'To pay: '.$m($due).'. ' : '').'Please collect it.',
            'approval' => 'your '.$job->device().' needs your approval'.($job->estimate ? ', cost about '.$m($job->estimate) : '').'. Please call us.',
            default => 'your '.$job->device().': '.strtolower(RepairJob::STATES[$job->status][0]).'.',
        };

        return Brand::name().': '.$job->job_no.', '.$what.' See: '.$job->publicUrl();
    }

    /** @param  array{product_id:int, variant_id:?int, qty:float, unit_price?:float|string|null}  $d */
    public function addPart(RepairJob $job, array $d, User $by): RepairPart
    {
        return DB::transaction(function () use ($job, $d, $by) {
            $job = $this->lock($job);
            $p = Product::with('variants')->findOrFail((int) $d['product_id']);
            $v = ! empty($d['variant_id']) ? $p->variants->firstWhere('id', (int) $d['variant_id']) : null;
            $name = $p->getTranslation('name', 'en');
            if ($p->has_variants && $p->variants->isNotEmpty() && ! $v) {
                throw new RuntimeException("{$name}: choose the variant.");
            }
            if (Serials::tracked($p->id)) {
                throw new RuntimeException("{$name} has serial numbers. Sell it from Sales or POS, so the serial and its warranty are saved.");
            }
            $qty = Qty::of($d['qty']);
            if (! Qty::validFor($p, $qty)) {
                throw new RuntimeException("{$name}: enter a correct quantity.");
            }
            $have = $this->stock->qtyIn($job->warehouse_id, $p->id, $v?->id);
            if ($have + 0.0005 < $qty) {
                throw new RuntimeException("{$name}: only ".Qty::fmt(max(0, $have)).' in stock at '.(Warehouse::withoutGlobalScope('branch')->whereKey($job->warehouse_id)->value('name') ?? 'this shop').'.');
            }
            $price = is_numeric($d['unit_price'] ?? null) ? max(0, (float) $d['unit_price']) : (float) ($v?->sale_price ?: $v?->price ?: $p->sale_price ?: $p->price);
            $part = $job->parts()->create(['product_id' => $p->id, 'product_variant_id' => $v?->id, 'name' => mb_substr($name.($v ? ' — '.$v->label() : ''), 0, 255), 'qty' => $qty, 'unit' => $p->unit,
                'unit_price' => round($price, 2), 'unit_cost' => CostResolver::unitCost($p->id, $v?->id), 'created_by' => $by->id]);
            $this->stock->move($p->id, $v?->id, $job->warehouse_id, -$qty, 'repair', $job, $part->unit_cost, 'Repair '.$job->job_no);
            $job->events()->create(['note' => 'Part used: '.$part->name.' × '.Qty::fmt($qty), 'user_id' => $by->id]);

            return $part;
        });
    }

    public function removePart(RepairJob $job, int $partId, User $by): void
    {
        DB::transaction(function () use ($job, $partId, $by) {
            $job = $this->lock($job);
            $part = $job->parts()->findOrFail($partId);
            $this->putBack($job, $part);
            $part->delete();
            $job->events()->create(['note' => 'Part removed: '.$part->name.' × '.Qty::fmt($part->qty), 'user_id' => $by->id]);
        });
    }

    private function putBack(RepairJob $job, RepairPart $part): void
    {
        $this->stock->move($part->product_id, $part->product_variant_id, $job->warehouse_id ?: $this->stock->defaultWarehouse()->id, $part->qty, 'repair', $job, $part->unit_cost, 'Repair '.$job->job_no);
    }

    public function takeAdvance(RepairJob $job, float $amount, string $method, ?string $reference, User $by): RepairPayment
    {
        return DB::transaction(function () use ($job, $amount, $method, $reference, $by) {
            $job = $this->lock($job);
            $amount = round($amount, 2);
            if ($amount <= 0 || ! isset(RepairPayment::METHODS[$method])) {
                throw new RuntimeException('Enter the amount and the payment method.');
            }

            return $this->pay($job, $amount, $method, $reference, $by);
        });
    }

    private function pay(RepairJob $job, float $amount, string $method, ?string $reference, User $by): RepairPayment
    {
        $p = $job->payments()->create(['method' => $method, 'amount' => $amount, 'reference' => $reference ? mb_substr($reference, 0, 100) : null, 'received_by' => $by->id]);
        if (AutoPoster::on()) {
            $coa = app(ChartOfAccounts::class);
            $branch = Warehouse::withoutGlobalScope('branch')->whereKey($job->warehouse_id)->value('branch_id');
            $cash = ['account' => $coa->forMethod($method, $branch), 'memo' => $reference];
            $adv = ['account' => $coa->get('customer_advance'), 'customer_id' => $job->customer_id, 'memo' => $job->job_no];
            app(Ledger::class)->post(now(), $amount > 0 ? [$cash + ['debit' => $amount], $adv + ['credit' => $amount]] : [$adv + ['debit' => -$amount], $cash + ['credit' => -$amount]],
                ['type' => 'auto', 'source' => $p, 'event' => 'repair.advance', 'narration' => ($amount > 0 ? 'Repair advance ' : 'Repair advance returned ').$job->job_no.' — '.$job->name]);
        }
        $job->events()->create(['note' => ($amount > 0 ? 'Advance taken: Tk ' : 'Advance returned: Tk ').number_format(abs($amount), 2).' ('.RepairPayment::METHODS[$method].')', 'user_id' => $by->id]);

        return $p;
    }

    /** @return array{parts:float, service:float, discount:float, vat:float, vat_inclusive:bool, total:float} */
    public function bill(RepairJob $job, ?float $service = null, float $discount = 0): array
    {
        $parts = $job->partsTotal();
        $service = round(max(0, $service ?? $job->service_charge), 2);
        $discount = round(max(0, $discount), 2);
        if ($discount > $parts + $service + 0.001) {
            throw new RuntimeException('Discount is more than the bill.');
        }
        [$vat, $incl] = app(Vat::class)->on($parts + $service - $discount);

        return ['parts' => $parts, 'service' => $service, 'discount' => $discount, 'vat' => $vat, 'vat_inclusive' => $incl, 'total' => round($parts + $service - $discount + ($incl ? 0 : $vat), 2)];
    }

    /**
     * কাস্টমারকে দেয়া + বিল। টাকা কম দিলে বাকি থাকে; অগ্রিম বিলের চেয়ে বেশি হলে বাড়তিটা ফেরত।
     *
     * @param  array{service_charge?:float|string|null, discount?:float|string|null, paid?:float|string|null, method?:?string, reference?:?string}  $d
     */
    public function deliver(RepairJob $job, array $d, User $by): RepairJob
    {
        return OrderNumberGenerator::retryOnDuplicate(fn () => DB::transaction(function () use ($job, $d, $by) {
            $job = $this->lock($job)->load('parts', 'payments');
            $b = $this->bill($job, (float) ($d['service_charge'] ?? $job->service_charge), (float) ($d['discount'] ?? 0));
            $method = (string) ($d['method'] ?? 'cash');
            if (! isset(RepairPayment::METHODS[$method])) {
                throw new RuntimeException('Choose the payment method.');
            }
            $advance = $job->advance();
            if ($advance > $b['total']) {
                $this->pay($job, -round($advance - $b['total'], 2), $method, null, $by);
                $advance = $b['total'];
            }
            $paid = round((float) ($d['paid'] ?? 0), 2);
            $left = round($b['total'] - $advance, 2);
            if ($paid < 0 || $paid > $left + 0.001) {
                throw new RuntimeException('Payment is more than the bill (Tk '.number_format($left, 2).').');
            }
            $due = round($left - $paid, 2);
            if ($due > 0 && ! (bool) $this->settings->get(PosService::ALLOW_DUE, true)) {
                throw new RuntimeException('Due sales are turned off. Take full payment.');
            }
            $order = $b['total'] > 0 || $b['discount'] > 0 || $job->parts->isNotEmpty() ? $this->makeOrder($job, $b, $advance, $paid, $due, $method, $d['reference'] ?? null, $by) : null;
            $job->events()->create(['from_status' => $job->status, 'to_status' => RepairJob::DELIVERED, 'user_id' => $by->id,
                'note' => $order ? 'Bill '.$order->order_no.': Tk '.number_format($b['total'], 2).($due > 0 ? ', due Tk '.number_format($due, 2) : '') : 'No bill']);
            $job->update(['status' => RepairJob::DELIVERED, 'closed_at' => now(), 'service_charge' => $b['service'], 'customer_id' => $order?->customer_id ?? $job->customer_id]);

            return $job->refresh();
        }));
    }

    private function makeOrder(RepairJob $job, array $b, float $advance, float $paid, float $due, string $method, ?string $ref, User $by): Order
    {
        $firm = $job->card?->contract?->customer; // কোম্পানির চুক্তির গাড়ি (মডিউল contracts): বিল কোম্পানির নামে
        $c = $firm ?? Customer::firstOrCreate(['phone' => $job->phone], ['name' => $job->name, 'address' => $job->address]);
        $wh = Warehouse::withoutGlobalScope('branch')->findOrFail($job->warehouse_id ?: $this->stock->defaultWarehouse()->id);
        $o = Order::create([
            'order_no' => StoreSales::nextInvoiceNo($wh->branch_id), 'branch_id' => $wh->branch_id, 'customer_id' => $c->id, 'source' => Order::SOURCE_STORE, 'warehouse_id' => $wh->id,
            'created_by' => $by->id, 'assigned_to' => $by->id, 'name' => $firm->name ?? $job->name, 'phone' => $firm->phone ?? $job->phone, 'address' => ($firm ? $firm->address : $job->address) ?: 'In-store — '.$wh->name,
            'subtotal' => round($b['parts'] + $b['service'], 2), 'delivery_charge' => 0, 'discount' => $b['discount'], 'vat_amount' => $b['vat'], 'total' => $b['total'], 'advance_paid' => 0, 'cod_amount' => 0,
            'payment_method' => 'pos', 'payment_status' => $due <= 0 ? 'paid' : ($advance + $paid > 0 ? 'partial' : 'unpaid'), 'status' => Order::PENDING,
            'customer_note' => mb_substr('Repair '.$job->job_no.' — '.(($plate = $job->card?->vehicle?->plate) ? $plate.', ' : '').$job->device().($firm ? ', brought by '.$job->name : ''), 0, 500), 'locale' => app()->getLocale(),
        ]);
        foreach ($job->parts as $p) {
            $o->items()->create(['product_id' => $p->product_id, 'product_variant_id' => $p->product_variant_id, 'product_name' => $p->name, 'unit_price' => $p->unit_price, 'unit_cost' => $p->unit_cost,
                'qty' => $p->qty, 'unit' => $p->unit, 'line_total' => $p->total()]);
            $this->putBack($job, $p); // "repair" হিসেবে কাটা স্টক ফিরিয়ে নিচে বিক্রি হিসেবে কাটা — রিপোর্ট আর ফেরত আগের নিয়মে চলে
        }
        $works = $job->works; // গাড়ির কার্ড: প্রতিটা কাজ আলাদা লাইন; বাইরে করালে তার খরচ unit_cost-এ
        if ($works->isNotEmpty() && abs(round($works->sum('price'), 2) - $b['service']) < 0.01) {
            foreach ($works as $w) {
                $o->items()->create(['product_name' => $w->name, 'unit_price' => $w->price, 'unit_cost' => (float) $w->outside_cost, 'qty' => 1, 'line_total' => $w->price]);
            }
        } elseif ($b['service'] > 0) {
            $o->items()->create(['product_name' => 'Service charge — '.$job->device(), 'unit_price' => $b['service'], 'unit_cost' => 0, 'qty' => 1, 'line_total' => $b['service']]);
        }
        $this->stock->sellOrder($o->load('items'));
        $job->update(['order_id' => $o->id]); // হিসাবের এন্ট্রি (Delivered) এটা দেখে সার্ভিস চার্জ Repair income-এ বসায়
        $o->forceFill(['status' => Order::DELIVERED, 'confirmed_at' => now(), 'delivered_at' => now()])->save();
        $c->forceFill(['total_orders' => $c->total_orders + 1, 'delivered_orders' => $c->delivered_orders + 1, 'total_spent' => (float) $c->total_spent + $b['total']])->save();
        $o->histories()->create(['from_status' => null, 'to_status' => Order::DELIVERED, 'note' => 'Repair '.$job->job_no, 'changed_by' => $by->id, 'source' => 'admin']);
        if ($advance > 0) {
            OrderPayment::create(['order_id' => $o->id, 'method' => 'advance', 'amount' => $advance, 'reference' => $job->job_no, 'received_by' => $by->id]);
        }
        if ($paid > 0) {
            OrderPayment::create(['order_id' => $o->id, 'method' => $method, 'amount' => $paid, 'reference' => $ref ? mb_substr($ref, 0, 100) : null, 'received_by' => $by->id]);
        }

        return $o;
    }

    /** বাতিল: পার্টস স্টকে ফেরত, অগ্রিম ফেরত */
    public function cancel(RepairJob $job, ?string $why, string $refundMethod, User $by): void
    {
        DB::transaction(function () use ($job, $why, $refundMethod, $by) {
            $job = $this->lock($job)->load('parts', 'payments');
            foreach ($job->parts as $p) {
                $this->putBack($job, $p);
                $p->delete();
            }
            if (($adv = $job->advance()) > 0) {
                if (! isset(RepairPayment::METHODS[$refundMethod])) {
                    throw new RuntimeException('Choose how the advance is returned.');
                }
                $this->pay($job, -$adv, $refundMethod, null, $by);
            }
            $job->events()->create(['from_status' => $job->status, 'to_status' => RepairJob::CANCELLED, 'note' => $why ? mb_substr($why, 0, 500) : null, 'user_id' => $by->id]);
            $job->update(['status' => RepairJob::CANCELLED, 'closed_at' => now()]);
        });
    }
}
