<?php

namespace App\Filament\Pages\Pos;

use App\Models\Category;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\PosHold;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\StockService;
use App\Services\Order\CheckoutException;
use App\Services\Pharmacy\Pharmacy;
use App\Services\Pos\PosService;
use App\Support\Phone;
use App\Support\Qty;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Support\Collection;

/** POS — দোকানের কাউন্টারে বিক্রি (plan.md §১৪.খ) */
class PointOfSale extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calculator';
    protected static ?string $title = 'POS';
    protected static ?string $slug = 'pos';
    protected static string $view = 'filament.pages.pos';
    protected static bool $shouldRegisterNavigation = false;

    // শিফট খোলা
    public ?int $terminalId = null;

    public $openingCash = 0;

    // কার্ট: [{product_id, variant_id, qty}]
    public array $cart = [];

    public string $search = '';

    public ?int $category = null;

    public ?int $pickProduct = null; // ভ্যারিয়েন্ট বাছাইয়ের জন্য

    /** ওজনের বক্স (plan.md §১৪.ঙ-ক): কোন পণ্য মাপা হচ্ছে আর কত */
    public ?string $weighKey = null;

    public $weight = null;

    public string $phone = '';

    public string $customerName = '';

    public $discount = null;

    public string $coupon = '';

    public string $note = '';

    // পেমেন্ট
    public bool $paying = false;

    public array $payments = [];

    public ?int $lastOrderId = null;

    // শেষ স্ক্যান/যোগ করা লাইন (হাইলাইট)
    public ?string $lastKey = null;

    // ---------- ফার্মেসি (মডিউল pharmacy) ----------

    /** প্রেসক্রিপশন: doctor, patient, age, note */
    public array $rx = [];

    public $rxPhoto = null;

    /** কোন ওষুধের বদলে একই জেনেরিকের অন্যগুলো দেখাচ্ছে */
    public ?int $altFor = null;

    public static function canAccess(): bool
    {
        return PosService::on() && \App\Support\Permissions::canOpen(static::class);
    }

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function mount(): void
    {
        $this->terminalId = PosTerminal::where('is_active', true)->orderBy('id')->value('id');
        if (Pharmacy::on() && ($p = Phone::normalize((string) request()->query('regular')))) { // Regular patients → "Sell again"
            $this->phone = $p;
            $this->updatedPhone();
            $this->addRegular();
        }
    }

    private function pos(): PosService
    {
        return app(PosService::class);
    }

    public function session(): ?PosSession
    {
        return $this->pos()->currentSession(auth()->user());
    }

    // ---------- শিফট ----------

    public function openShift(): void
    {
        $this->validate(['terminalId' => 'required|integer|exists:pos_terminals,id', 'openingCash' => 'required|numeric|min:0|max:100000000']);
        try {
            $this->pos()->openSession(PosTerminal::findOrFail($this->terminalId), auth()->user(), (float) $this->openingCash);
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function terminals(): array
    {
        return PosTerminal::with('warehouse')->where('is_active', true)->orderBy('name')->get()
            ->mapWithKeys(fn (PosTerminal $t) => [$t->id => $t->name.' — '.$t->warehouse?->name])->all();
    }

    // ---------- প্রোডাক্ট ----------

    public function categories(): Collection
    {
        return Category::active()->whereNull('parent_id')->orderBy('sort')->get(['id', 'name']);
    }

    public function products(): Collection
    {
        $s = $this->session();
        $term = trim($this->search);
        $products = Product::visible()->with(['mainImage', 'variants'])
            ->when($term !== '', fn ($q) => \App\Support\ProductSearch::apply($q, $term, variants: true))
            ->when($this->category, function ($q) {
                $ids = Category::where('id', $this->category)->orWhere('parent_id', $this->category)->pluck('id');
                $q->whereIn('category_id', $ids);
            })
            ->orderBy('name->en')->limit(36)->get();
        if (! $s) {
            return $products;
        }
        $wh = $s->terminal->warehouse_id;
        $stock = \App\Models\WarehouseStock::where('warehouse_id', $wh)->whereIn('product_id', $products->pluck('id'))
            ->get()->groupBy('product_id')->map(fn ($g) => Qty::of($g->sum('qty')));

        // Multi-branch: অন্য শাখায় কত আছে (শুধু দেখা)
        $other = \App\Support\Branches::otherStock($products->pluck('id')->all(), (int) $s->terminal->branch_id);

        $places = app(\App\Services\Inventory\Locations::class)->forProducts($products->pluck('id')->all(), $wh); // কোন তাকে (মডিউল locations)
        if (Pharmacy::on()) {
            $med = Pharmacy::of($products->pluck('id'));
            $next = app(Pharmacy::class)->nextBatches($med->keys(), $wh);
            $products->each(fn (Product $p) => $p->setRelation('medicine', $med->get($p->id))->setAttribute('batch', $next->get($p->id)));
        }

        return $products->each(fn (Product $p) => $p->setAttribute('shop_stock', Qty::of($stock[$p->id] ?? 0))->setAttribute('other_stock', $other[$p->id] ?? null)
            ->setAttribute('place', \App\Services\Inventory\Locations::text(\App\Services\Inventory\Locations::pick($places, $p->id))));
    }

    /**
     * স্ক্যান (plan.md §১৪.ঘ): বারকোড স্ক্যানার কোড লিখে Enter চাপে।
     * - হুবহু মিললে কার্টে; একই কোড আবার স্ক্যান করলে QTY +১।
     * - `5*CODE` → একসাথে ৫টা।
     * - বিলের বারকোড (রসিদ) → ম্যানেজার হলে অর্ডার খোলে।
     * - কোড না মিললে নাম/SKU দিয়ে খোঁজে; একটাই ফল হলে সেটা যোগ হয়।
     * স্ক্রিন `pos-scan` ইভেন্ট পায় (ok/fail) — বিপ শব্দের জন্য।
     */
    public function scan(?string $code = null): void
    {
        $code = trim((string) ($code ?? $this->search));
        if ($code === '') {
            return;
        }
        $qty = null; // null = ১টা (পিস) বা ওজনের বক্স (ওজনের পণ্য)
        if (preg_match('/^(\d{1,3}(?:\.\d{1,3})?)\s*[*xX×]\s*(.+)$/u', $code, $m)) {
            $qty = max(0.001, min(PosService::maxQty(), (float) $m[1])); // ওজনের পণ্যে 1.5*CODE = ১.৫ কেজি
            $code = trim($m[2]);
        }

        // সিরিয়াল নম্বর (মডিউল serials): বাক্সের সিরিয়াল স্ক্যান → ঠিক সেই পিসটা বিলে
        if (($s = $this->session()) && ($serial = \App\Services\Serial\Serials::inStock($code, (int) $s->terminal->warehouse_id))) {
            $this->search = '';
            $this->addSerial($serial);

            return;
        }

        // মেম্বার কার্ড (মডিউল membership) → কাস্টমার বসে
        if ($member = \App\Services\Membership\Membership::byCard($code)) {
            $this->search = '';
            $this->phone = $member->phone;
            $this->customerName = (string) $member->name;
            $this->dispatch('pos-scan', ok: true);
            Notification::make()->title($member->name.($member->tier ? ' · '.$member->tier->name.' '.$member->tier->percent() : ''))->success()->send();

            return;
        }

        if ($hit = $this->pos()->findByCode($code)) {
            $this->search = '';
            [$productId, $variantId] = $hit;
            $qty = $hit[2] ?? $qty; // ওজন-লেবেলের বারকোডে ওজন থাকে
            if ($variantId === null && Product::whereKey($productId)->value('has_variants')) {
                $this->pickProduct = $productId; // কোন সাইজ/কালার — বাছতে হবে

                $this->dispatch('pos-scan', ok: true);

                return;
            }
            $this->addOrWeigh($productId, $variantId, $qty);
            $this->dispatch('pos-scan', ok: true);

            return;
        }

        // রসিদের বারকোড (বিল নম্বর)
        if ($order = \App\Models\Order::where('order_no', $code)->first()) {
            $this->search = '';
            if (\App\Filament\Resources\OrderResource::canAccess()) {
                $this->redirect(\App\Filament\Resources\OrderResource::getUrl('view', ['record' => $order]));

                return;
            }
            Notification::make()->title('That is a receipt ('.$order->order_no.'). Ask a manager for returns.')->warning()->send();
            $this->dispatch('pos-scan', ok: false);

            return;
        }

        $this->search = $code;
        $list = $this->products();
        if ($list->count() === 1) {
            $this->search = '';
            $this->add($list->first()->id, $qty ?? (Pharmacy::of([$list->first()->id])->isEmpty() ? 1 : null));
            $this->dispatch('pos-scan', ok: true);
        } elseif ($list->isEmpty()) {
            $this->search = '';
            Notification::make()->title('No product found for “'.$code.'”')->danger()->send();
            $this->dispatch('pos-scan', ok: false);
        }
    }

    public function add(int $productId, $qty = null): void
    {
        $p = Product::visible()->find($productId);
        if (! $p) {
            return;
        }
        if ($p->has_variants) {
            $this->pickProduct = $p->id;

            return;
        }
        $this->addOrWeigh($p->id, null, $qty);
    }

    /** ওজনের পণ্যে পরিমাণ না থাকলে ওজনের বক্স খোলে; নইলে সরাসরি কার্টে */
    private function addOrWeigh(int $productId, ?int $variantId, $qty = null): void
    {
        $p = Product::find($productId);
        if (Qty::weighed($p) && $qty === null) {
            $this->weighKey = $productId.'-'.($variantId ?? 0);
            $this->weight = null;
            $this->dispatch('pos-weigh');

            return;
        }
        $this->addLine($productId, $variantId, $qty ?? (($m = Pharmacy::of([$productId])->first()) ? app(Pharmacy::class)->addQty($m) : 1));
    }

    /** ওজনের বক্সে "Add" — ওজন যাচাই করে কার্টে */
    public function confirmWeight(): void
    {
        if (! $this->weighKey) {
            return;
        }
        [$pid, $vid] = array_map('intval', explode('-', $this->weighKey));
        $w = Qty::of(str_replace(',', '.', (string) $this->weight));
        if ($w <= 0 || $w > PosService::maxQty()) {
            $this->addError('weight', 'Enter the weight from the scale, e.g. 1.250');

            return;
        }
        $this->weighKey = null;
        $this->weight = null;
        $this->addLine($pid, $vid ?: null, $w);
        $this->dispatch('pos-focus');
    }

    public function cancelWeight(): void
    {
        $this->weighKey = null;
        $this->weight = null;
        $this->dispatch('pos-focus');
    }

    public function weighProduct(): ?Product
    {
        return $this->weighKey ? Product::find((int) explode('-', $this->weighKey)[0]) : null;
    }

    public function pickVariant(int $variantId): void
    {
        $v = ProductVariant::where('product_id', $this->pickProduct)->find($variantId);
        if ($v) {
            $this->addOrWeigh($v->product_id, $v->id);
        }
        $this->pickProduct = null;
    }

    public function variantChoices(): Collection
    {
        if (! $this->pickProduct) {
            return collect();
        }
        $s = $this->session();
        $stock = app(StockService::class);

        $places = $s ? app(\App\Services\Inventory\Locations::class)->forProducts([$this->pickProduct], $s->terminal->warehouse_id) : collect();

        return ProductVariant::where('product_id', $this->pickProduct)->orderBy('sort')->get()
            ->each(fn (ProductVariant $v) => $v->setAttribute('place', \App\Services\Inventory\Locations::text(\App\Services\Inventory\Locations::pick($places, $v->product_id, $v->id)))->setAttribute('shop_stock', $s ? $stock->qtyIn($s->terminal->warehouse_id, $v->product_id, $v->id) : null));
    }

    /** সিরিয়ালের পিস কার্টে (একই পিস দুবার নয়; qty = সিরিয়ালের সংখ্যা) */
    private function addSerial(\App\Models\ProductSerial $serial): void
    {
        foreach ($this->cart as $l) {
            if (in_array($serial->serial, $l['serials'] ?? [], true)) {
                Notification::make()->title('Serial '.$serial->serial.' is already in the cart')->warning()->send();
                $this->dispatch('pos-scan', ok: false);

                return;
            }
        }
        $key = $serial->product_id.'-'.($serial->product_variant_id ?? 0);
        $line = $this->cart[$key] ?? ['product_id' => $serial->product_id, 'variant_id' => $serial->product_variant_id, 'qty' => 0, 'serials' => []];
        $line['serials'][] = $serial->serial;
        $line['qty'] = count($line['serials']);
        unset($this->cart[$key]);
        $this->cart = [$key => $line] + $this->cart;
        $this->lastKey = $key;
        $this->paying = false;
        $this->dispatch('pos-scan', ok: true);
    }

    public function removeSerial(string $key, string $serial): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }
        $this->cart[$key]['serials'] = array_values(array_diff($this->cart[$key]['serials'] ?? [], [$serial]));
        $this->cart[$key]['qty'] = count($this->cart[$key]['serials']);
        if (! $this->cart[$key]['qty']) {
            unset($this->cart[$key]);
        }
        $this->paying = false;
    }

    private function addLine(int $productId, ?int $variantId, $qty = 1): void
    {
        if (\App\Services\Serial\Serials::tracked($productId)) {
            Notification::make()->title('This product has serial numbers — scan the serial number on the box.')->warning()->send();
            $this->dispatch('pos-scan', ok: false);

            return;
        }
        $key = $productId.'-'.($variantId ?? 0);
        $line = $this->cart[$key] ?? ['product_id' => $productId, 'variant_id' => $variantId, 'qty' => 0];
        $p = Product::find($productId);
        $add = Qty::weighed($p) ? max(0.001, Qty::of($qty)) : max(1, Qty::forProduct($p, $qty));
        $line['qty'] = min(PosService::maxQty(), Qty::of($line['qty'] + $add));
        // শেষ যোগ হওয়া লাইন তালিকার উপরে
        unset($this->cart[$key]);
        $this->cart = [$key => $line] + $this->cart;
        $this->lastKey = $key;
        $this->paying = false;

        // দোকানের স্টকের বেশি হলে সাথে সাথে সতর্ক
        if ($s = $this->session()) {
            $have = app(StockService::class)->sellableIn($s->terminal->warehouse_id, $productId, $variantId);
            if ($line['qty'] > $have + 0.0005) {
                Notification::make()->title('Only '.Qty::label($have, $p?->unitLabel()).' in stock at this shop')->warning()->send();
                $this->altFor = Pharmacy::on() && app(Pharmacy::class)->alternatives($productId, $s->terminal->warehouse_id, 1)->isNotEmpty() ? $productId : null;
            }
        }
    }

    // ---------- ওষুধ ----------

    /** লাইনে আরেক পাতা বা বক্স */
    public function addPack(string $key, string $unit): void
    {
        $l = $this->cart[$key] ?? null;
        $m = $l ? Pharmacy::of([$l['product_id']])->first() : null;
        if ($m && isset($m->units()[$unit])) {
            // এক পাতার ভাঙা পিসে "strip" চাপলে পুরো পাতা যোগ হয়
            $this->setQty($key, (float) $l['qty'] + $m->units()[$unit]);
        }
    }

    public function alternatives(): Collection
    {
        $s = $this->altFor ? $this->session() : null;
        if (! $s) {
            return collect();
        }
        $list = app(Pharmacy::class)->alternatives($this->altFor, $s->terminal->warehouse_id);
        $places = app(\App\Services\Inventory\Locations::class)->forProducts($list->pluck('id')->all(), $s->terminal->warehouse_id);

        return $list->each(fn (Product $p) => $p->setAttribute('place', \App\Services\Inventory\Locations::text(\App\Services\Inventory\Locations::pick($places, $p->id))));
    }

    /** অন্য কোম্পানিরটা নেয়া: স্টকে না থাকা লাইনটা বাদ */
    public function takeAlternative(int $productId): void
    {
        $from = $this->altFor;
        $s = $this->session();
        $new = $s && $from ? app(Pharmacy::class)->alternatives($from, $s->terminal->warehouse_id)->firstWhere('id', $productId) : null;
        if (! $new) {
            return;
        }
        $old = $this->cart[$from.'-0'] ?? null;
        if ($old && $old['qty'] > app(StockService::class)->sellableIn($s->terminal->warehouse_id, $from)) {
            unset($this->cart[$from.'-0']);
        } else {
            $old = null;
        }
        $this->altFor = null;
        $this->addLine($productId, null, $old ? min((float) $old['qty'], $new->shop_stock) : (($m = Pharmacy::of([$productId])->first()) ? app(Pharmacy::class)->addQty($m) : 1));
    }

    /** আগের বিলের একই জিনিস আবার (নিয়মিত রোগী) */
    public function repeatLast(): void
    {
        $c = Pharmacy::on() ? $this->customer() : null;
        $o = $c ? \App\Models\Order::with('items')->where('customer_id', $c->id)->whereIn('source', \App\Models\Order::COUNTER_SOURCES)->where('status', \App\Models\Order::DELIVERED)->whereNull('service_kind')->latest('id')->first() : null;
        $this->addMany($o ? $o->items->where('is_gift', false)->map(fn ($i) => [$i->product_id, $i->product_variant_id, (float) $i->qty])->all() : [], 'No earlier bill for this customer');
    }

    /** নিয়মিত ওষুধ, ৩০ দিনের (পুরো পাতায় গোল করে) */
    public function addRegular(): void
    {
        $c = Pharmacy::on() ? $this->customer() : null;
        $list = $c ? \App\Models\Refill::where('customer_id', $c->id)->get() : collect();
        $med = Pharmacy::of($list->pluck('product_id'));
        $this->addMany($list->map(function ($r) use ($med) {
            $strip = $med->get($r->product_id)?->strip_size ?? 1;

            return [$r->product_id, null, ceil($r->per_day * 30 / $strip) * $strip];
        })->all(), 'No regular medicine is written for this customer');
    }

    private function addMany(array $rows, string $none): void
    {
        $n = 0;
        foreach ($rows as [$pid, $vid, $qty]) {
            if ($pid && ! isset($this->cart[$pid.'-'.($vid ?? 0)]) && Product::visible()->whereKey($pid)->exists()) {
                $this->addLine((int) $pid, $vid ? (int) $vid : null, $qty);
                $n++;
            }
        }
        $this->altFor = null;
        $n ? null : Notification::make()->title($rows ? 'These are already in the cart' : $none)->warning()->send();
    }

    /** কার্টে প্রেসক্রিপশন লাগে এমন ওষুধ */
    public function rxNames(array $lines): array
    {
        return Pharmacy::on() ? app(Pharmacy::class)->rxNames($lines) : [];
    }

    public function setQty(string $key, $qty): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }
        if (isset($this->cart[$key]['serials'])) { // সিরিয়ালের লাইন: স্ক্যান করে যোগ, ✕ দিয়ে বাদ
            Notification::make()->title('Scan another serial number to add one more, or remove a serial below the item.')->warning()->send();

            return;
        }
        $p = Product::find((int) $this->cart[$key]['product_id']);
        $qty = Qty::forProduct($p, str_replace(',', '.', (string) $qty));
        if ($qty <= 0) {
            unset($this->cart[$key]);
        } else {
            $this->cart[$key]['qty'] = min(PosService::maxQty(), $qty);
        }
        $this->paying = false;
    }

    public function remove(string $key): void
    {
        unset($this->cart[$key]);
        $this->paying = false;
    }

    public function clearCart(): void
    {
        $this->reset(['cart', 'phone', 'customerName', 'discount', 'coupon', 'note', 'paying', 'payments', 'pickProduct', 'lastKey', 'weighKey', 'weight', 'rx', 'rxPhoto', 'altFor']);
    }

    // ---------- হিসাব ----------

    public function quote(): array
    {
        $s = $this->session();
        if (! $s || ! $this->cart) {
            return ['lines' => [], 'subtotal' => 0, 'discount' => 0, 'vat' => 0, 'vat_inclusive' => false, 'total' => 0, 'errors' => [], 'coupon' => null];
        }

        return $this->pos()->quote($s, array_values($this->cart), (float) $this->discount ?: 0, $this->coupon ?: null,
            Phone::normalize($this->phone) ?: null, by: auth()->user());
    }

    public function customer(): ?Customer
    {
        $p = Phone::normalize($this->phone);

        return $p ? Customer::where('phone', $p)->first() : null;
    }

    public function updatedPhone(): void
    {
        if (($c = $this->customer()) && $this->customerName === '') {
            $this->customerName = (string) $c->name;
        }
    }

    /** এই কাস্টমারকে মেম্বার করা (কার্ড পরে Members থেকে প্রিন্ট) */
    public function makeMember(): void
    {
        abort_unless(\App\Services\Membership\Membership::on() && \App\Support\Permissions::can('members', 'create'), 403);
        try {
            $c = \App\Filament\Support\CustomerPick::save(['phone' => $this->phone, 'name' => $this->customerName]);
            app(\App\Services\Membership\Membership::class)->join($c);
            Notification::make()->title($c->name.' is a member now. Card '.$c->member_no)->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    // ---------- পেমেন্ট ----------

    public function startPay(): void
    {
        $q = $this->quote();
        if (! $q['lines']) {
            return;
        }
        if ($q['errors']) {
            Notification::make()->title(reset($q['errors']))->danger()->send();

            return;
        }
        $this->payments = [['method' => 'cash', 'amount' => (float) $q['total'], 'tendered' => null, 'reference' => '']];
        if ($this->rxNames($q['lines']) && blank($this->rx['patient'] ?? null)) {
            $this->rx['patient'] = $this->customerName;
        }
        $this->paying = true;
    }

    public function addPaymentRow(): void
    {
        $left = max(0, round((float) $this->quote()['total'] - collect($this->payments)->sum(fn ($p) => (float) ($p['amount'] ?? 0)), 2));
        $this->payments[] = ['method' => 'card', 'amount' => $left, 'tendered' => null, 'reference' => ''];
    }

    public function removePaymentRow(int $i): void
    {
        unset($this->payments[$i]);
        $this->payments = array_values($this->payments);
    }

    public function complete(): void
    {
        $s = $this->session();
        if (! $s) {
            return;
        }
        $photo = null;
        if (Pharmacy::on() && $this->rxPhoto) {
            $this->validate(['rxPhoto' => 'image|mimes:jpg,jpeg,png,webp|max:8192']);
            $photo = $this->rxPhoto->store('prescriptions/'.now()->format('Y-m'), 'local'); // private
        }
        try {
            $order = $this->pos()->checkout($s, [
                'rx' => $this->rx + ['photo' => $photo],
                'items' => array_values($this->cart),
                'discount' => (float) $this->discount ?: 0,
                'coupon' => $this->coupon ?: null,
                'phone' => trim($this->phone) ?: null,
                'name' => trim($this->customerName) ?: null,
                'note' => trim($this->note) ?: null,
                'payments' => $this->payments,
            ], auth()->user());
        } catch (CheckoutException|\RuntimeException $e) {
            $photo ? \Illuminate\Support\Facades\Storage::disk('local')->delete($photo) : null;
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        $this->lastOrderId = $order->id;
        $this->clearCart();
        Notification::make()->title('Sale '.$order->order_no.' done')->success()->send();
        $settings = app(\App\Services\Settings\SettingsRepository::class);
        if ((string) $settings->get(PosService::AUTO_PRINT, '1') !== '0') {
            // সেটিং অনুযায়ী থার্মাল রসিদ বা A4 ইনভয়েস
            (string) $settings->get(PosService::PRINT_TYPE, 'receipt') === 'a4' ? $this->printInvoice() : $this->printReceipt();
        }
    }

    /** একই বিক্রি A4 ইনভয়েসে (সাধারণ প্রিন্টার) */
    public function printInvoice(?int $orderId = null): void
    {
        $id = $orderId ?? $this->lastOrderId;
        if ($id) {
            $this->dispatch('pos-print', url: route('admin.pos.invoice', ['order' => $id, 'auto' => 1]));
        }
    }

    /** রসিদ প্রিন্ট: স্ক্রিনের লুকানো ফ্রেমে খোলে আর প্রিন্টারে পাঠায় (pos-print ইভেন্ট) */
    public function printReceipt(?int $orderId = null): void
    {
        $id = $orderId ?? $this->lastOrderId;
        if ($id) {
            $this->dispatch('pos-print', url: route('admin.pos.receipt', ['order' => $id, 'auto' => 1]));
        }
    }

    public function scanSound(): bool
    {
        return (string) app(\App\Services\Settings\SettingsRepository::class)->get(PosService::SOUND, '1') !== '0';
    }

    // ---------- Hold / Recall ----------

    public function hold(): void
    {
        $s = $this->session();
        if (! $s || ! $this->cart) {
            return;
        }
        PosHold::create(['pos_terminal_id' => $s->pos_terminal_id, 'user_id' => auth()->id(),
            'label' => trim($this->customerName ?: $this->phone) ?: 'Cart '.now()->format('h:i A'),
            'cart' => ['items' => $this->cart, 'phone' => $this->phone, 'name' => $this->customerName, 'discount' => $this->discount, 'coupon' => $this->coupon, 'note' => $this->note, 'rx' => $this->rx]]);
        $this->clearCart();
        Notification::make()->title('Cart held')->success()->send();
    }

    public function holds(): Collection
    {
        $s = $this->session();

        return $s ? PosHold::where('pos_terminal_id', $s->pos_terminal_id)->latest('id')->get() : collect();
    }

    public function recall(int $id): void
    {
        $s = $this->session();
        $h = $s ? PosHold::where('pos_terminal_id', $s->pos_terminal_id)->find($id) : null;
        if (! $h) {
            return;
        }
        if ($this->cart) {
            $this->hold();
        }
        $c = $h->cart;
        $this->cart = $c['items'] ?? [];
        $this->phone = (string) ($c['phone'] ?? '');
        $this->customerName = (string) ($c['name'] ?? '');
        $this->discount = $c['discount'] ?? null;
        $this->coupon = (string) ($c['coupon'] ?? '');
        $this->note = (string) ($c['note'] ?? '');
        $this->rx = (array) ($c['rx'] ?? []);
        $h->delete();
    }

    // ---------- শিফটের কাজ (মোডাল) ----------

    public function cashAction(): Action
    {
        return Action::make('cash')->label('Cash in / out')->icon('heroicon-o-banknotes')->color('gray')
            ->form([
                Forms\Components\Radio::make('type')->options(['in' => 'Put cash in the drawer', 'out' => 'Take cash out'])->default('out')->required()
                    ->live()->afterStateUpdated(fn (Forms\Set $set) => $set('purpose', null)),
                Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->prefix('৳')->required(),
                // কারণ জানলে হিসাবে ওঠে (মালিকের অনুরোধ 2026-12-04)
                Forms\Components\Radio::make('purpose')->label('What is it for?')->required()->live()
                    ->options(fn (Forms\Get $get) => array_map(fn ($p) => $p[0], \App\Models\PosCashMovement::PURPOSES[$get('type') ?: 'out'])),
                Forms\Components\Select::make('expense_category_id')->label('Expense category')
                    ->options(fn () => \App\Models\ExpenseCategory::orderBy('name')->pluck('name', 'id'))->searchable()
                    ->visible(fn (Forms\Get $get) => $get('type') === 'out' && $get('purpose') === 'expense')
                    ->required(fn (Forms\Get $get) => $get('type') === 'out' && $get('purpose') === 'expense'),
                Forms\Components\TextInput::make('reason')->label('Note')->maxLength(191)->placeholder('e.g. Electricity bill, Change from bank'),
            ])
            ->action(function (array $data) {
                try {
                    $this->pos()->cashMovement($this->session(), $data['type'], (float) $data['amount'], $data['reason'] ?? null, auth()->user(),
                        $data['purpose'] ?? null, isset($data['expense_category_id']) ? (int) $data['expense_category_id'] : null);
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public function dueAction(): Action
    {
        return Action::make('due')->label('Due collection')->icon('heroicon-o-receipt-refund')->color('gray')
            ->form([
                Forms\Components\TextInput::make('phone')->tel()->required()->live(onBlur: true)
                    ->helperText(function (Forms\Get $get) {
                        $c = ($p = Phone::normalize((string) $get('phone'))) ? Customer::where('phone', $p)->first() : null;

                        return $c ? $c->name.' — due ৳'.number_format(PosService::customerDue($c), 2) : 'Customer\'s phone';
                    }),
                Forms\Components\TextInput::make('amount')->numeric()->minValue(0.01)->prefix('৳')->required(),
                Forms\Components\Select::make('method')->options(collect(OrderPayment::METHODS)->except('wallet')->all())->default('cash')->required(),
                Forms\Components\TextInput::make('reference')->maxLength(100)->placeholder('TrxID / card last 4'),
            ])
            ->action(function (array $data) {
                $c = ($p = Phone::normalize((string) $data['phone'])) ? Customer::where('phone', $p)->first() : null;
                if (! $c) {
                    Notification::make()->title('Customer not found')->danger()->send();

                    return;
                }
                try {
                    $got = $this->pos()->collectDue($c, (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user(), $this->session());
                    Notification::make()->title('৳'.number_format($got, 2).' collected from '.$c->name)->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    /** গিফট কার্ড (মডিউল gift_cards): কোডের টাকা কাস্টমারের Wallet-এ → পেমেন্টে "Wallet" বাছলেই হয় */
    public function giftCardAction(): Action
    {
        return Action::make('giftCard')->label('Gift card')->icon('heroicon-o-gift')->color('gray')
            ->visible(fn () => \App\Services\GiftCard\GiftCards::on())
            ->modalDescription('The card amount goes to the customer\'s wallet. Then choose "Wallet" when taking payment.')
            ->form([
                Forms\Components\TextInput::make('code')->label('Gift card code')->required()->maxLength(30)->placeholder('XXXX-XXXX-XXXX'),
                Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->default(fn () => $this->phone)->maxLength(15),
                Forms\Components\TextInput::make('name')->label('Customer name (if new)')->maxLength(120),
            ])
            ->action(function (array $data) {
                $p = Phone::normalize((string) $data['phone']);
                if (! $p || ! preg_match('/^01\d{9}$/', $p)) {
                    Notification::make()->title('Enter a valid mobile number')->danger()->send();

                    return;
                }
                try {
                    $c = Customer::firstOrCreate(['phone' => $p], ['name' => trim((string) ($data['name'] ?? '')) ?: 'Customer']);
                    $got = app(\App\Services\GiftCard\GiftCards::class)->redeem((string) $data['code'], $c, auth()->user());
                    $this->phone = $p;
                    Notification::make()->title('৳'.number_format($got, 2).' added to '.$c->name.'\'s wallet — pay with Wallet')->success()->send();
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function closeAction(): Action
    {
        return Action::make('close')->label('Close shift')->icon('heroicon-o-lock-closed')->color('danger')
            ->modalDescription(function () {
                $s = $this->session();
                $x = $s ? $this->pos()->summary($s) : null;

                return $x ? 'Cash expected in the drawer: ৳'.number_format($x['expected'], 2).' (opening ৳'.number_format($x['opening'], 2).' + cash sales ৳'.number_format($x['cash_sales'], 2).' + in ৳'.number_format($x['cash_in'], 2).' − out ৳'.number_format($x['cash_out'], 2).($x['cash_refunds'] > 0 ? ' − refunds ৳'.number_format($x['cash_refunds'], 2) : '').')' : null;
            })
            ->form([
                Forms\Components\TextInput::make('counted')->label('Cash counted in the drawer')->numeric()->minValue(0)->prefix('৳')->required(),
                Forms\Components\TextInput::make('note')->maxLength(255),
            ])
            ->action(function (array $data) {
                $s = $this->session();
                if (! $s) {
                    return;
                }
                $s = $this->pos()->closeSession($s, (float) $data['counted'], $data['note'] ?? null);
                $this->clearCart();
                Notification::make()->title('Shift closed. Difference: ৳'.number_format((float) $s->difference, 2))->success()->send();
                $this->js('window.open('.json_encode(route('admin.pos.shift', $s)).', "_blank", "width=420,height=700")');
            });
    }
}
