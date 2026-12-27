<?php

namespace App\Services\Quotation;

use App\Filament\Resources\QuotationResource;
use App\Jobs\SendQuotationSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Order\PriceCalculator;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Services\Wholesale\Wholesale;
use App\Support\Brand;
use App\Support\Modules;
use App\Support\Permissions;
use App\Support\Phone;
use App\Sync\Node;
use Filament\Notifications\Actions\Action as NotifAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Quotation / Estimate (plan.md §১৪.ট-৪)। দাম সার্ভারে (ডিলারের নম্বর হলে ডিলার দাম), স্টক দেখে আটকায় না।
 * Convert = New sale বা New order-এর ফর্ম আগে থেকে পূরণ — তখনকার দাম, স্টক, পেমেন্ট আগের নিয়মে।
 */
class Quotations
{
    public const MODULE = 'quotations';
    public const VALID_DAYS = 'quotation.valid_days';
    public const TERMS = 'quotation.terms';
    public const PREFIX = 'QT-';

    public function __construct(private SettingsRepository $settings, private PriceCalculator $calc) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! Node::isLocal();
    }

    public function validDays(): int
    {
        $v = $this->settings->get(self::VALID_DAYS);

        return is_numeric($v) ? max(1, min(365, (int) $v)) : 7;
    }

    /**
     * @param  array<int, array{product_id:int, variant_id:?int, qty:float}>  $items
     * @return array{lines: array, subtotal: float, discount: float, vat: float, vat_inclusive: bool, total: float, errors: array<string, string>}
     */
    public function quote(array $items, float $discount, ?string $phone, ?User $by): array
    {
        $discount = round(max(0, $discount), 2);
        $phone = Phone::normalize((string) $phone);
        $q = $this->calc->quote($items, null, null, $phone, maxQty: PosService::maxQty(), extraDiscount: $discount,
            wholesale: Wholesale::dealerByPhone($phone) !== null);
        $errors = [];
        foreach ($q['errors'] as $k => $e) {
            // দাম আছে মানে শুধু স্টক কম — quotation-এ সেটা বাধা নয়
            if (preg_match('/^items\.(\d+)$/', (string) $k, $m) && isset($q['lines'][(int) $m[1]]['unit_price'])) {
                continue;
            }
            $errors[$k] = $e;
        }
        if ($discount > 0 && ! Permissions::allows($by, 'quotations', 'discount')) {
            $max = (float) $this->settings->get(PosService::MAX_DISCOUNT, 10);
            if ($discount > round($q['subtotal'] * $max / 100, 2)) {
                $errors['discount'] = 'Discount is more than '.rtrim(rtrim(number_format($max, 2), '0'), '.').'% — ask a manager.';
            }
        }
        if ($discount > $q['subtotal']) {
            $errors['discount'] = 'Discount is more than the subtotal.';
        }

        return ['lines' => $q['lines'], 'subtotal' => $q['subtotal'], 'discount' => $q['discount'], 'vat' => $q['vat'], 'vat_inclusive' => $q['vat_inclusive'],
            'total' => $q['total'], 'errors' => $errors];
    }

    /** @param  array{phone:string, name:string, email?:?string, address?:?string, items:array, discount?:float, valid_until?:?string, terms?:?string, note?:?string}  $d */
    public function save(?Quotation $q, array $d, User $by): Quotation
    {
        if ($q && ! $q->isOpen()) {
            throw new RuntimeException('This quotation is already converted.');
        }
        $phone = Phone::normalize((string) $d['phone']);
        if (! $phone) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        if (! ($d['items'] ?? [])) {
            throw new RuntimeException('Add at least one product.');
        }
        $r = $this->quote($d['items'], (float) ($d['discount'] ?? 0), $phone, $by);
        if ($r['errors']) {
            throw new RuntimeException(implode(' ', array_unique($r['errors'])));
        }
        $data = [
            'customer_id' => Customer::where('phone', $phone)->value('id'), // নতুন কাস্টমার তৈরি হয় বিক্রির সময়
            'name' => trim((string) $d['name']), 'phone' => $phone, 'email' => $d['email'] ?? null, 'address' => $d['address'] ?? null,
            'items' => array_map(fn ($l) => ['product_id' => $l['product_id'], 'variant_id' => $l['variant_id'], 'name' => $l['name'], 'variant_label' => $l['variant_label'],
                'sku' => $l['sku'], 'unit' => $l['unit'], 'unit_price' => (float) $l['unit_price'], 'qty' => (float) $l['qty'], 'line_total' => (float) $l['line_total']], $r['lines']),
            'subtotal' => $r['subtotal'], 'discount' => $r['discount'], 'vat' => $r['vat'], 'vat_inclusive' => $r['vat_inclusive'], 'total' => $r['total'],
            'valid_until' => $d['valid_until'] ?? today()->addDays($this->validDays())->toDateString(),
            'terms' => $d['terms'] ?? null, 'note' => $d['note'] ?? null,
        ];
        if ($q) {
            // কাস্টমার আগের লেখাটা মেনেছিলেন — বদলালে আবার জানাতে হবে
            $q->update($data + ['status' => Quotation::DRAFT, 'answered_at' => null]);

            return $q;
        }

        return DB::transaction(function () use ($data, $by) {
            $last = Quotation::query()->lockForUpdate()->orderByDesc('id')->value('quote_no');
            $n = $last ? (int) substr((string) $last, strlen(self::PREFIX)) + 1 : 1;

            return Quotation::create($data + ['quote_no' => self::PREFIX.str_pad((string) $n, 5, '0', STR_PAD_LEFT), 'token' => Str::random(32),
                'status' => Quotation::DRAFT, 'created_by' => $by->id]);
        });
    }

    public function smsText(Quotation $q): string
    {
        return Brand::name().': quotation '.$q->quote_no.', total Tk '.number_format($q->total, $q->total == floor($q->total) ? 0 : 2)
            .($q->valid_until ? ', valid till '.$q->valid_until->format('j M') : '').'. See and accept: '.$q->publicUrl();
    }

    /** SMS (queue) অথবা শুধু "পাঠানো হয়েছে" চিহ্ন (হাতে দিলে / WhatsApp-এ লিংক দিলে) */
    public function send(Quotation $q, bool $sms): void
    {
        if (! $q->isOpen()) {
            throw new RuntimeException('This quotation is already converted.');
        }
        if ($q->state() === Quotation::EXPIRED) {
            throw new RuntimeException('This quotation has expired. Edit the date first.');
        }
        $q->update(['sent_at' => now()] + (in_array($q->status, [Quotation::DRAFT, Quotation::REJECTED], true) ? ['status' => Quotation::SENT, 'answered_at' => null] : []));
        if ($sms) {
            SendQuotationSms::dispatch($q->id, $this->smsText($q));
        }
    }

    /** কাস্টমারের উত্তর (পাবলিক পাতা) বা স্টাফ ফোনে শুনে */
    public function answer(Quotation $q, bool $accept, ?User $by = null): void
    {
        if (! $q->isOpen()) {
            throw new RuntimeException('This quotation is already converted.');
        }
        if (! $by && $q->state() !== Quotation::SENT) {
            throw new RuntimeException('This quotation can no longer be answered here.');
        }
        $q->update(['status' => $accept ? Quotation::ACCEPTED : Quotation::REJECTED, 'answered_at' => now()]);
        if ($by) {
            return;
        }
        $users = User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()->filter(fn (User $u) => Permissions::allows($u, 'quotations', 'view'));
        if ($users->isNotEmpty()) {
            rescue(fn () => Notification::make()->title($q->quote_no.($accept ? ' accepted' : ' rejected'))->body($q->name.' · '.$q->phone)
                ->icon('heroicon-o-document-text')->iconColor($accept ? 'success' : 'danger')
                ->actions([NotifAction::make('view')->label('Open')->url(QuotationResource::getUrl())->markAsRead()])->sendToDatabase($users), report: true);
        }
    }

    /** Convert-এর ফর্মে ভরার জন্য: এখনো বিক্রি হয় এমন পণ্য, আর quotation-এর দামের সাথে এখনকার তফাত */
    public static function forConvert(int $id): ?Quotation
    {
        if (! $id || ! static::on() || ! Permissions::can('quotations', 'edit')) {
            return null;
        }
        $q = Quotation::find($id);

        return $q && $q->isOpen() ? $q : null;
    }

    public function priceNotice(Quotation $q, ?User $by): ?string
    {
        $now = $this->quote(array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => $i['variant_id'] ?? null, 'qty' => (float) $i['qty']], $q->items), $q->discount, $q->phone, $by);
        $bad = array_filter($now['errors'], fn ($k) => str_starts_with((string) $k, 'items.'), ARRAY_FILTER_USE_KEY);
        if ($bad) {
            return implode(' ', $bad);
        }

        return abs($now['total'] - $q->total) > 0.01
            ? 'Prices changed: the quotation was Tk '.number_format($q->total, 2).', today it is Tk '.number_format($now['total'], 2).'.' : null;
    }

    /** বিক্রি/অর্ডার হয়ে গেলে জোড়া দেয়া (একবারই) */
    public function converted(int $id, Order $order): void
    {
        Quotation::whereKey($id)->where('status', '!=', Quotation::CONVERTED)
            ->update(['status' => Quotation::CONVERTED, 'order_id' => $order->id, 'customer_id' => $order->customer_id, 'updated_at' => now()]);
    }
}
