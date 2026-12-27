<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Filament\Resources\SaleResource;
use App\Filament\Support\ProductPicker;
use App\Models\OrderPayment;
use App\Models\Product;
use App\Services\Order\CheckoutException;
use App\Services\Pos\PosService;
use App\Services\Sales\StoreSales;
use App\Services\Serial\Serials;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * New sale (মডিউল store_sales, v1.35.0)। মালিকের চাওয়া:
 * প্রথমে কাস্টমারের ফোন → থাকলে নাম/ঠিকানা/ইমেইল নিজে থেকে বসে; না থাকলে লিখতে হয়, ইনভয়েস সেভ হলে কাস্টমার তৈরি।
 * দাম সার্ভারে (PosService::quoteAt); বিক্রি PosService::sell() — স্টক, সিরিয়াল, বাকি, হিসাব POS-এর মতোই।
 */
class CreateSale extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string $resource = SaleResource::class;
    protected static string $view = 'filament.sales.create-sale';
    protected static ?string $title = 'New sale';

    public ?array $data = [];

    /** কার্ট: rowId => ['item' => "পণ্য" বা "পণ্য-ভ্যারিয়েন্ট", 'qty' => float, 'serials' => string[]] */
    public array $cart = [];

    /** Quotation থেকে Convert (মডিউল quotations) */
    #[\Livewire\Attributes\Locked]
    public ?int $quotationId = null;

    private ?array $quoteCache = null;

    public static function canAccess(array $parameters = []): bool
    {
        return SaleResource::canCreate();
    }

    public function mount(): void
    {
        $this->form->fill([
            'warehouse_id' => StoreSales::defaultWarehouse(auth()->user()),
            'discount' => 0,
            'sale_type' => 'cash',
            'customer_group_id' => \App\Models\CustomerGroup::defaultId(),
            'cheque_date' => now()->toDateString(),
            'payments' => [['method' => 'cash', 'amount' => null, 'reference' => null]],
        ]);
        $this->fillFromQuotation();
    }

    private function fillFromQuotation(): void
    {
        $qt = \App\Services\Quotation\Quotations::forConvert(request()->integer('quotation'));
        if (! $qt) {
            return;
        }
        $this->quotationId = $qt->id;
        $this->data = array_merge($this->data ?? [], ['phone' => $qt->phone, 'name' => $qt->name, 'email' => $qt->email, 'address' => $qt->address,
            'discount' => $qt->discount, 'note' => 'Quotation '.$qt->quote_no]);
        foreach ($qt->items as $i) {
            $r = $this->put($i['product_id'].(! empty($i['variant_id']) ? '-'.$i['variant_id'] : ''), (float) $i['qty']);
            if (! $r['ok']) {
                Notification::make()->title($i['name'].': not available any more')->warning()->persistent()->send();
            }
        }
        if ($n = app(\App\Services\Quotation\Quotations::class)->priceNotice($qt, auth()->user())) {
            Notification::make()->title($qt->quote_no)->body($n)->warning()->persistent()->send();
        }
    }

    public function form(Form $form): Form
    {
        $warehouses = StoreSales::warehouses(auth()->user());

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Customer')->icon('heroicon-o-user')->extraAttributes(['class' => 'nr-sale-sec'])->columns(4)->schema([
                Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->autofocus()->maxLength(20)
                    ->placeholder('01XXXXXXXXX')->live(onBlur: true)->columnSpan(1)
                    ->afterStateUpdated(fn (?string $state, Set $set) => $this->fillCustomer($state, $set)),
                Forms\Components\Placeholder::make('customer_state')->hiddenLabel()->columnSpan(3)
                    ->content(fn (Get $get) => $this->customerBadge($get('phone'))),
                Forms\Components\TextInput::make('name')->required()->maxLength(120)->columnSpan(2),
                Forms\Components\TextInput::make('email')->email()->maxLength(191)->columnSpan(2),
                // কাস্টমার গ্রুপ (v1.37.0): নতুন কাস্টমারে বাছাই — দাম গ্রুপ অনুযায়ী
                Forms\Components\Select::make('customer_group_id')->label('Customer group')->native(false)->columnSpan(2)
                    ->options(fn () => \App\Models\CustomerGroup::orderBy('name')->pluck('name', 'id'))->placeholder('Normal price')
                    ->visible(fn (Get $get) => \App\Models\CustomerGroup::exists() && ! (app(StoreSales::class)->lookup($get('phone'))['found'] ?? false))
                    ->live()->afterStateUpdated(fn () => $this->quoteCache = null)
                    ->helperText('Prices follow the group. Change it later on the customer\'s profile.'),
                Forms\Components\Textarea::make('address')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),

            Forms\Components\Section::make('Products')->icon('heroicon-o-cube')->extraAttributes(['class' => 'nr-sale-sec'])->schema([
                Forms\Components\Select::make('warehouse_id')->label('Sell from')->options($warehouses)->required()->live()
                    ->afterStateUpdated(fn () => $this->quoteCache = null)
                    ->visible(count($warehouses) > 1),
                // একটাই ঘর: বারকোড/SKU/সিরিয়াল স্ক্যান বা নাম লিখে খোঁজা → নিচের কার্টে (মালিকের চাওয়া, v1.34.1)
                Forms\Components\View::make('filament.sales.cart'),
            ]),

            // প্রেসক্রিপশন (মডিউল pharmacy): কার্টে এমন ওষুধ থাকলেই
            Forms\Components\Section::make('Prescription')->icon('heroicon-o-clipboard-document-check')->extraAttributes(['class' => 'nr-sale-sec'])->columns(4)
                ->visible(fn () => $this->rxNames() !== [])->description(fn () => implode(', ', $this->rxNames()))->schema([
                    Forms\Components\TextInput::make('rx.doctor')->label('Doctor')->maxLength(160)->required(fn () => app(\App\Services\Pharmacy\Pharmacy::class)->needRx()),
                    Forms\Components\TextInput::make('rx.patient')->label('Patient')->maxLength(120)->required(fn () => app(\App\Services\Pharmacy\Pharmacy::class)->needRx()),
                    Forms\Components\TextInput::make('rx.age')->label('Age')->maxLength(20),
                    Forms\Components\FileUpload::make('rx.photo')->label('Photo')->image()->disk('local')->directory(fn () => 'prescriptions/'.now()->format('Y-m'))->visibility('private')->maxSize(8192),
                ]),

            Forms\Components\Section::make('Payment')->icon('heroicon-o-credit-card')->extraAttributes(['class' => 'nr-sale-sec'])->columns(3)->schema([
                Forms\Components\TextInput::make('discount')->label('Discount (৳)')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true),
                Forms\Components\Placeholder::make('summary')->hiddenLabel()->columnSpan(2)
                    ->content(fn (Get $get) => $this->summary($get)),
                // বিক্রির ধরন (v1.37.0)
                Forms\Components\ToggleButtons::make('sale_type')->label('Sale type')->options(\App\Models\Order::SALE_TYPES)->inline()
                    ->default('cash')->required()->live()->columnSpanFull()
                    ->icons(['cash' => 'heroicon-o-banknotes', 'credit' => 'heroicon-o-clock', 'cheque' => 'heroicon-o-document-check',
                        'card' => 'heroicon-o-credit-card', 'bank' => 'heroicon-o-building-library', 'mixed' => 'heroicon-o-squares-2x2']),
                Forms\Components\TextInput::make('paid_amount')->label('Amount received')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)
                    ->placeholder('Empty = full amount')->helperText('Less than the total = the rest is due')
                    ->visible(fn (Get $get) => in_array($get('sale_type'), ['cash', 'card', 'bank'], true)),
                Forms\Components\TextInput::make('tendered')->label('Cash given')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)
                    ->helperText(fn (Get $get) => $this->changeText($get))->visible(fn (Get $get) => $get('sale_type') === 'cash'),
                Forms\Components\TextInput::make('reference')->label(fn (Get $get) => $get('sale_type') === 'card' ? 'Card / approval no.' : 'Bank reference / TrxID')->maxLength(100)
                    ->visible(fn (Get $get) => in_array($get('sale_type'), ['card', 'bank'], true)),
                Forms\Components\Placeholder::make('credit_note')->hiddenLabel()->columnSpan(2)
                    ->content('The whole amount stays due on the customer. Collect later from Sales or the customer profile.')
                    ->visible(fn (Get $get) => $get('sale_type') === 'credit'),
                Forms\Components\TextInput::make('cheque_no')->label('Cheque no.')->maxLength(50)
                    ->visible(fn (Get $get) => $get('sale_type') === 'cheque')->required(fn (Get $get) => $get('sale_type') === 'cheque'),
                Forms\Components\TextInput::make('bank_name')->label('Bank')->maxLength(100)
                    ->visible(fn (Get $get) => $get('sale_type') === 'cheque')->required(fn (Get $get) => $get('sale_type') === 'cheque'),
                Forms\Components\DatePicker::make('cheque_date')->label('Cheque date')->native(false)
                    ->visible(fn (Get $get) => $get('sale_type') === 'cheque')->required(fn (Get $get) => $get('sale_type') === 'cheque')
                    ->helperText('The bill stays due until the cheque is cleared (Shop sales → Cheques).'),
                Forms\Components\Repeater::make('payments')->label('Received')->columns(3)->columnSpanFull()->addActionLabel('Split payment')
                    ->visible(fn (Get $get) => $get('sale_type') === 'mixed')
                    ->reorderable(false)->live()
                    ->schema([
                        Forms\Components\Select::make('method')->options(array_diff_key(OrderPayment::METHODS, ['wallet' => 1, 'cheque' => 1]))->required()->default('cash'),
                        Forms\Components\TextInput::make('amount')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true)
                            ->placeholder('Empty = full amount')->helperText('Less than the total = the rest is due'),
                        Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                    ]),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    // ---------- কাস্টমার ----------

    private function fillCustomer(?string $phone, Set $set): void
    {
        $c = app(StoreSales::class)->lookup($phone);
        if ($c && $c['found']) {
            $set('phone', $c['phone']);
            $set('name', $c['name']);
            $set('address', $c['address']);
            $set('email', $c['email']);
        }
    }

    private function customerBadge(?string $phone): HtmlString
    {
        if (! trim((string) $phone)) {
            return new HtmlString('<span style="color:#6b6470">Type the phone number first — an existing customer\'s details fill in by themselves.</span>');
        }
        $c = app(StoreSales::class)->lookup($phone);
        if (! $c) {
            return new HtmlString('<span style="color:#B3261E">This phone number does not look right.</span>');
        }
        if (! $c['found']) {
            return new HtmlString('<span class="nr-pill st-confirmed">New customer</span> <span style="color:#6b6470">Fill in the name (address and email if you have them). The customer is saved with the invoice.</span>');
        }
        $bits = [number_format($c['orders']).' orders',
            ...($c['group'] ?? null ? ['Group: <b>'.e($c['group']).'</b>'] : []), '৳'.number_format($c['total_spent']).' bought'];
        if ($c['due'] > 0) {
            $bits[] = '<b style="color:#B3261E">Due ৳'.number_format($c['due']).'</b>';
        }

        return new HtmlString('<span class="nr-pill st-delivered">Existing customer</span> '
            .($c['dealer'] ? '<span class="nr-pill nr-pill-violet">Dealer price</span> ' : '')
            .($c['blocked'] ? '<span class="nr-pill st-cancelled">Blocked</span> ' : '')
            .'<span style="color:#6b6470">'.implode(' · ', $bits).'</span>');
    }

    // ---------- পণ্য আর হিসাব ----------

    private function warehouseId(): ?int
    {
        return ! empty($this->data['warehouse_id']) ? (int) $this->data['warehouse_id'] : StoreSales::defaultWarehouse(auth()->user());
    }

    /** সার্চের ঘরে লেখা → মিলে যাওয়া পণ্য (নাম, ভ্যারিয়েন্ট, দাম, এই দোকানের স্টক) */
    #[\Livewire\Attributes\Renderless]
    public function searchProducts(string $term): array
    {
        $term = trim(mb_substr($term, 0, 100));
        if ($term === '') {
            return [];
        }
        $wh = $this->warehouseId();
        $stock = app(\App\Services\Inventory\StockService::class);
        $products = Product::query()->visible()->with('variants')
            ->where(fn ($w) => \App\Support\ProductSearch::apply($w, $term, variants: true))
            ->orderBy('name->en')->limit(20)->get();

        $places = $wh ? app(\App\Services\Inventory\Locations::class)->forProducts($products->pluck('id')->all(), $wh) : collect();
        $out = [];
        foreach ($products as $p) {
            $name = $p->getTranslation('name', 'en');
            $rows = $p->has_variants && $p->variants->isNotEmpty()
                ? $p->variants->map(fn ($v) => [$p->id.'-'.$v->id, $v->label(), $v->effectivePrice(), $v->sku ?: $p->sku, $v->id])
                : collect([[(string) $p->id, null, $p->effectivePrice(), $p->sku, null]]);
            foreach ($rows as [$key, $variant, $price, $sku, $vid]) {
                $have = $wh ? $stock->qtyIn($wh, $p->id, $vid) : null;
                $out[] = [
                    'key' => $key, 'name' => $name, 'variant' => $variant, 'sku' => $sku,
                    'price' => '৳'.number_format((float) $price, 2),
                    'stock' => $have !== null ? \App\Support\Qty::label($have, $p->unit ?? null) : null,
                    'out' => $have !== null && $have <= 0,
                    'place' => \App\Services\Inventory\Locations::text(\App\Services\Inventory\Locations::pick($places, $p->id, $vid)),
                    'serial' => (bool) $p->track_serial && Serials::on(),
                ];
            }
        }

        return array_slice($out, 0, 30);
    }

    /**
     * Enter চাপলে: স্টকের সিরিয়াল → বারকোড/SKU → নামে একটাই মিল থাকলে সেটা যোগ।
     *
     * @return array{ok: bool, msg?: string}
     */
    public function enterCode(string $code): array
    {
        $code = trim(mb_substr($code, 0, 100));
        if ($code === '') {
            return ['ok' => false];
        }
        if ($s = Serials::inStock($code, $this->warehouseId())) {
            return $this->put($s->product_id.($s->product_variant_id ? '-'.$s->product_variant_id : ''), 1, $code);
        }
        if ($hit = app(PosService::class)->findByCode($code)) {
            if ($hit[1] === null && Product::whereKey($hit[0])->value('has_variants')) {
                return ['ok' => false, 'msg' => 'Choose the size / colour from the list'];
            }

            return $this->put($hit[0].($hit[1] ? '-'.$hit[1] : ''), isset($hit[2]) ? (float) $hit[2] : 1);
        }
        $found = $this->searchProducts($code);
        if (count($found) === 1) {
            return $this->put($found[0]['key'], 1);
        }

        return ['ok' => false, 'msg' => $found ? 'Several products match — pick one from the list' : 'No product with this code or name'];
    }

    /** তালিকা থেকে বাছাই */
    public function addItem(string $key): array
    {
        return $this->put($key, 1);
    }

    /** কার্টে যোগ: একই পণ্য থাকলে পরিমাণ বাড়ে; সিরিয়াল দিলে সেই লাইনে যোগ হয় */
    private function put(string $key, float $qty, ?string $serial = null): array
    {
        [$pid, $vid] = ProductPicker::parse($key);
        $p = Product::query()->visible()->find($pid);
        if (! $p || ($p->has_variants && ! $vid) || ($vid && ! $p->variants()->whereKey($vid)->exists())) {
            return ['ok' => false, 'msg' => 'This product cannot be sold'];
        }
        $key = $pid.($vid ? '-'.$vid : '');
        $this->quoteCache = null;
        foreach ($this->cart as $id => $row) {
            if ($row['item'] !== $key) {
                continue;
            }
            if ($serial !== null) {
                if (in_array($serial, $row['serials'], true)) {
                    return ['ok' => false, 'msg' => "Serial {$serial} is already in this sale"];
                }
                $this->cart[$id]['serials'][] = $serial;
                $this->cart[$id]['qty'] = max((float) $row['qty'], count($this->cart[$id]['serials']));
            } else {
                $this->cart[$id]['qty'] = round((float) $row['qty'] + $qty, 3);
            }

            return ['ok' => true, 'row' => $id];
        }
        $id = 'r'.substr(md5(uniqid('', true)), 0, 10);
        $this->cart[$id] = ['item' => $key, 'qty' => $qty, 'serials' => $serial !== null ? [$serial] : []];

        return ['ok' => true, 'row' => $id];
    }

    public function changeQty(string $row, float $delta): void
    {
        if (isset($this->cart[$row])) {
            $this->setQty($row, (float) $this->cart[$row]['qty'] + $delta);
        }
    }

    public function setQty(string $row, $qty): void
    {
        if (! isset($this->cart[$row])) {
            return;
        }
        $qty = round((float) $qty, 3);
        if ($qty <= 0) {
            $this->removeItem($row);

            return;
        }
        $this->cart[$row]['qty'] = min($qty, 99999);
        $this->quoteCache = null;
    }

    public function removeItem(string $row): void
    {
        unset($this->cart[$row]);
        $this->quoteCache = null;
    }

    public function addSerial(string $row, string $code): array
    {
        $code = trim(mb_substr($code, 0, 100));
        if (! isset($this->cart[$row]) || $code === '') {
            return ['ok' => false];
        }
        foreach ($this->cart as $r) {
            if (in_array($code, $r['serials'], true)) {
                return ['ok' => false, 'msg' => "Serial {$code} is already in this sale"];
            }
        }
        $this->cart[$row]['serials'][] = $code;
        $this->cart[$row]['qty'] = max((float) $this->cart[$row]['qty'], count($this->cart[$row]['serials']));
        $this->quoteCache = null;

        return ['ok' => true];
    }

    public function removeSerial(string $row, int $i): void
    {
        if (isset($this->cart[$row]['serials'][$i])) {
            array_splice($this->cart[$row]['serials'], $i, 1);
            $this->quoteCache = null;
        }
    }

    /** কার্ট টেবিলের জন্য: সার্ভারের হিসাবের দাম, মোট, স্টক, ভুল */
    public function cartRows(): array
    {
        $q = $this->quote();
        $out = [];
        foreach ($this->cart as $id => $row) {
            [$pid, $vid] = ProductPicker::parse($row['item']);
            $line = null;
            $err = null;
            foreach ($q['lines'] ?? [] as $k => $l) {
                if ((int) $l['product_id'] === $pid && (int) ($l['variant_id'] ?? 0) === (int) $vid) {
                    $line = $l;
                    $err = $q['errors']["items.$k"] ?? null;
                    break;
                }
            }
            $tracked = Serials::tracked($pid);
            $qty = (float) $row['qty'];
            $out[] = [
                'id' => $id,
                'name' => $line['name'] ?? ProductPicker::label($row['item']),
                'unit_price' => $line ? '৳'.number_format((float) $line['unit_price'], 2) : '—',
                'total' => $line ? '৳'.number_format((float) $line['line_total'], 2) : '—',
                'qty' => $qty,
                'step' => fmod($qty, 1.0) != 0.0 ? 0.001 : 1,
                'stock' => isset($line['shop_stock']) ? \App\Support\Qty::label($line['shop_stock'], $line['unit'] ?? null) : null,
                'error' => $err,
                'tracked' => $tracked,
                'serials' => $row['serials'],
                'serial_hint' => $tracked && count($row['serials']) !== (int) round($qty) ? count($row['serials']).' of '.(int) round($qty).' serials scanned' : null,
            ];
        }

        return $out;
    }

    /** ফর্মের লাইন → PosService-এর items */
    private function itemsInput(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (empty($row['item'])) {
                continue;
            }
            [$pid, $vid] = ProductPicker::parse($row['item']);
            $out[] = ['product_id' => $pid, 'variant_id' => $vid, 'qty' => (float) ($row['qty'] ?? 1), 'serials' => array_values((array) ($row['serials'] ?? []))];
        }

        return $out;
    }

    /** কার্টে প্রেসক্রিপশন লাগে এমন ওষুধ */
    private function rxNames(): array
    {
        return \App\Services\Pharmacy\Pharmacy::on() ? app(\App\Services\Pharmacy\Pharmacy::class)->rxNames($this->quote()['lines'] ?? []) : [];
    }

    private function quote(): ?array
    {
        if ($this->quoteCache !== null) {
            return $this->quoteCache;
        }
        $d = $this->data ?? [];
        $items = $this->itemsInput($this->cart);
        if (! $items || ! ($wh = $this->warehouseId())) {
            return null;
        }

        return $this->quoteCache = rescue(fn () => app(StoreSales::class)->quote($wh, $items, (float) ($d['discount'] ?? 0), $d['phone'] ?? null, auth()->user(),
            ! empty($d['customer_group_id']) ? (int) $d['customer_group_id'] : null), null);
    }

    private function summary(Get $get): HtmlString
    {
        $q = $this->quote();
        if (! $q) {
            return new HtmlString('<span style="color:#6b6470">Add products to see the total.</span>');
        }
        $paid = array_sum(array_column($this->paymentsFor($get('sale_type'), $get('paid_amount'), (array) $get('payments'), (float) $q['total'], null, null), 'amount'));
        $due = max(0, round((float) $q['total'] - $paid, 2));
        $row = fn ($k, $v, $s = '') => '<div style="display:flex;justify-content:space-between;gap:24px;'.$s.'"><span>'.$k.'</span><span>'.$v.'</span></div>';
        $html = '<div style="max-width:340px;margin-left:auto">'
            .$row('Subtotal', '৳'.number_format((float) $q['subtotal'], 2))
            .(($q['member_discount'] ?? 0) > 0 ? $row(e($q['member_tier']).' member discount', '−৳'.number_format((float) $q['member_discount'], 2)) : '')
            .((float) $q['discount'] - ($q['member_discount'] ?? 0) > 0.004 ? $row('Discount', '−৳'.number_format((float) $q['discount'] - ($q['member_discount'] ?? 0), 2)) : '')
            .((float) ($q['vat'] ?? 0) > 0 ? $row('VAT', '৳'.number_format((float) $q['vat'], 2)) : '')
            .(($q['group'] ?? null) ? $row('Price', e($q['group']).' group') : '')
            .$row('<b>Total</b>', '<b>৳'.number_format((float) $q['total'], 2).'</b>', 'font-size:1.1rem;border-top:1px solid #ddd;padding-top:4px')
            .$row('Paid', '৳'.number_format($paid, 2))
            .($due > 0 ? $row('<b style="color:#B3261E">Due</b>', '<b style="color:#B3261E">৳'.number_format($due, 2).'</b>') : '')
            .'</div>';
        $errors = array_filter($q['errors'] ?? [], fn ($e, $k) => ! str_starts_with((string) $k, 'items.'), ARRAY_FILTER_USE_BOTH);
        if ($errors) {
            $html .= '<p style="color:#B3261E;margin-top:6px">'.e(implode(' ', $errors)).'</p>';
        }

        return new HtmlString($html);
    }

    /** বিক্রির ধরন → পেমেন্টের লাইন (v1.37.0) */
    private function paymentsFor(?string $type, $amount, array $rows, float $total, $tendered, ?string $reference): array
    {
        return match ($type ?: 'cash') {
            'credit', 'cheque' => [],
            'mixed' => $this->paymentsInput($rows, $total),
            default => ($amt = ($amount === null || $amount === '') ? $total : round((float) $amount, 2)) > 0
                ? [['method' => $type ?: 'cash', 'amount' => $amt, 'reference' => $reference ?: null,
                    'tendered' => ($type ?: 'cash') === 'cash' && $tendered !== null && $tendered !== '' ? (float) $tendered : null]] : [],
        };
    }

    private function changeText(Get $get): ?string
    {
        $q = $this->quote();
        $t = (float) $get('tendered');
        if (! $q || $t <= 0) {
            return null;
        }
        $amt = $get('paid_amount') === null || $get('paid_amount') === '' ? (float) $q['total'] : (float) $get('paid_amount');

        return $t >= $amt ? 'Change: ৳'.number_format($t - $amt, 2) : 'Less than the amount received';
    }

    /** পেমেন্টের ঘর: পরিমাণ খালি = বাকি পুরো টাকা (প্রথম খালি ঘরে) */
    private function paidFrom(array $rows, float $total): float
    {
        return array_sum(array_column($this->paymentsInput($rows, $total), 'amount'));
    }

    private function paymentsInput(array $rows, float $total): array
    {
        $out = [];
        $filled = round(array_sum(array_map(fn ($r) => (float) ($r['amount'] ?? 0), $rows)), 2);
        $blankUsed = false;
        foreach ($rows as $r) {
            if (empty($r['method'])) {
                continue;
            }
            $amt = $r['amount'];
            if (($amt === null || $amt === '') && ! $blankUsed) {
                $amt = max(0, round($total - $filled, 2));
                $blankUsed = true;
            }
            if ((float) $amt > 0) {
                $out[] = ['method' => $r['method'], 'amount' => round((float) $amt, 2), 'reference' => $r['reference'] ?? null];
            }
        }

        return $out;
    }

    // ---------- সেভ ----------

    public function saveAndPrint(): void
    {
        $this->save(print: 'a4');
    }

    public function saveAndReceipt(): void
    {
        $this->save(print: 'receipt');
    }

    public function save(?string $print = null): void
    {
        $d = $this->form->getState();
        if (! $this->cart) {
            Notification::make()->title('Add at least one product')->warning()->send();

            return;
        }
        $q = $this->quote();
        try {
            $order = app(StoreSales::class)->create([
                'phone' => $d['phone'] ?? null,
                'name' => $d['name'] ?? null,
                'address' => $d['address'] ?? null,
                'email' => $d['email'] ?? null,
                'warehouse_id' => (int) ($d['warehouse_id'] ?? StoreSales::defaultWarehouse(auth()->user())),
                'items' => $this->itemsInput($this->cart),
                'discount' => (float) ($d['discount'] ?? 0),
                'sale_type' => $d['sale_type'] ?? 'cash',
                'payments' => $this->paymentsFor($d['sale_type'] ?? 'cash', $d['paid_amount'] ?? null, $d['payments'] ?? [], (float) ($q['total'] ?? 0), $d['tendered'] ?? null, $d['reference'] ?? null),
                'reference' => $d['reference'] ?? null,
                'cheque' => ['cheque_no' => $d['cheque_no'] ?? null, 'bank_name' => $d['bank_name'] ?? null, 'cheque_date' => $d['cheque_date'] ?? null],
                'customer_group_id' => $d['customer_group_id'] ?? null,
                'note' => $d['note'] ?? null,
                'rx' => $d['rx'] ?? null,
            ], auth()->user());
        } catch (CheckoutException $e) {
            Notification::make()->title('Could not save')->body($e->getMessage())->danger()->persistent()->send();

            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Could not save')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }

        if ($this->quotationId) {
            app(\App\Services\Quotation\Quotations::class)->converted($this->quotationId, $order);
        }
        Notification::make()->title('Invoice '.$order->order_no.' saved')->success()->send();
        if ($print) {
            $this->js('window.open('.json_encode(route($print === 'receipt' ? 'admin.sales.receipt' : 'admin.sales.invoice', $order)).', "_blank")');
        }
        $this->redirect(SaleResource::getUrl('view', ['record' => $order]));
    }
}
