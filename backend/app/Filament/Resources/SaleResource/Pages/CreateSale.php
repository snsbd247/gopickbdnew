<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Filament\Resources\SaleResource;
use App\Filament\Support\ProductPicker;
use App\Models\OrderPayment;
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

    private ?array $quoteCache = null;

    public static function canAccess(array $parameters = []): bool
    {
        return SaleResource::canCreate();
    }

    public function mount(): void
    {
        $this->form->fill([
            'warehouse_id' => StoreSales::defaultWarehouse(auth()->user()),
            'items' => [],
            'discount' => 0,
            'payments' => [['method' => 'cash', 'amount' => null, 'reference' => null]],
        ]);
    }

    public function form(Form $form): Form
    {
        $warehouses = StoreSales::warehouses(auth()->user());

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Customer')->columns(4)->schema([
                Forms\Components\TextInput::make('phone')->label('Customer phone')->tel()->required()->autofocus()->maxLength(20)
                    ->placeholder('01XXXXXXXXX')->live(onBlur: true)->columnSpan(1)
                    ->afterStateUpdated(fn (?string $state, Set $set) => $this->fillCustomer($state, $set)),
                Forms\Components\Placeholder::make('customer_state')->hiddenLabel()->columnSpan(3)
                    ->content(fn (Get $get) => $this->customerBadge($get('phone'))),
                Forms\Components\TextInput::make('name')->required()->maxLength(120)->columnSpan(2),
                Forms\Components\TextInput::make('email')->email()->maxLength(191)->columnSpan(2),
                Forms\Components\Textarea::make('address')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),

            Forms\Components\Section::make('Products')->schema([
                Forms\Components\Grid::make(3)->schema([
                    Forms\Components\TextInput::make('scan')->label('Scan barcode / SKU')->placeholder('Scan and press Enter')
                        ->prefixIcon('heroicon-o-qr-code')->live(onBlur: true)->extraInputAttributes(['x-on:keydown.enter.prevent' => '$el.blur()'])
                        ->afterStateUpdated(fn (?string $state, Get $get, Set $set) => $this->scan($state, $get, $set))
                        ->columnSpan(2),
                    Forms\Components\Select::make('warehouse_id')->label('Sell from')->options($warehouses)->required()->live()
                        ->visible(count($warehouses) > 1),
                ]),
                Forms\Components\Repeater::make('items')->hiddenLabel()->columns(12)->addActionLabel('Add product')->live()
                    ->defaultItems(0)->reorderable(false)
                    ->schema([
                        Forms\Components\Select::make('item')->label('Product')->required()->searchable()->live()->columnSpan(6)
                            ->getSearchResultsUsing(fn (string $search) => ProductPicker::search($search))
                            ->getOptionLabelUsing(fn ($value) => ProductPicker::label((string) $value)),
                        Forms\Components\TextInput::make('qty')->label('Qty')->numeric()->minValue(0.001)->default(1)->required()->live(onBlur: true)->columnSpan(2),
                        Forms\Components\Placeholder::make('line')->label('Amount')->columnSpan(4)
                            ->content(fn (Get $get) => $this->lineText($get('item'), $get('qty'))),
                        Forms\Components\TagsInput::make('serials')->label('Serial numbers (scan each piece)')->columnSpanFull()
                            ->visible(fn (Get $get) => $get('item') && Serials::tracked(ProductPicker::parse($get('item'))[0]))
                            ->splitKeys(['Enter', 'Tab', ',', ' '])->reorderable(false),
                    ]),
            ]),

            Forms\Components\Section::make('Payment')->columns(3)->schema([
                Forms\Components\TextInput::make('discount')->label('Discount (৳)')->numeric()->minValue(0)->prefix('৳')->live(onBlur: true),
                Forms\Components\Placeholder::make('summary')->hiddenLabel()->columnSpan(2)
                    ->content(fn (Get $get) => $this->summary($get)),
                Forms\Components\Repeater::make('payments')->label('Received')->columns(3)->columnSpanFull()->addActionLabel('Split payment')
                    ->reorderable(false)->live()
                    ->schema([
                        Forms\Components\Select::make('method')->options(array_diff_key(OrderPayment::METHODS, ['wallet' => 1]))->required()->default('cash'),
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
        $bits = [number_format($c['orders']).' orders', '৳'.number_format($c['total_spent']).' bought'];
        if ($c['due'] > 0) {
            $bits[] = '<b style="color:#B3261E">Due ৳'.number_format($c['due']).'</b>';
        }

        return new HtmlString('<span class="nr-pill st-delivered">Existing customer</span> '
            .($c['dealer'] ? '<span class="nr-pill nr-pill-violet">Dealer price</span> ' : '')
            .($c['blocked'] ? '<span class="nr-pill st-cancelled">Blocked</span> ' : '')
            .'<span style="color:#6b6470">'.implode(' · ', $bits).'</span>');
    }

    // ---------- পণ্য আর হিসাব ----------

    private function scan(?string $code, Get $get, Set $set): void
    {
        $code = trim((string) $code);
        if ($code === '') {
            return;
        }
        $set('scan', null);
        $hit = app(PosService::class)->findByCode($code);
        if (! $hit || ($hit[1] === null && \App\Models\Product::whereKey($hit[0])->value('has_variants'))) {
            Notification::make()->title($hit ? 'Choose the size / colour from the list' : 'No product with this code')->warning()->send();
            if (! $hit) {
                return;
            }
        }
        $key = $hit[0].($hit[1] ? '-'.$hit[1] : '');
        $items = $get('items') ?? [];
        foreach ($items as $k => $row) {
            if (($row['item'] ?? null) === $key && ! Serials::tracked($hit[0])) {
                $items[$k]['qty'] = (float) ($row['qty'] ?? 0) + (isset($hit[2]) ? (float) $hit[2] : 1);
                $set('items', $items);

                return;
            }
        }
        $items[(string) \Illuminate\Support\Str::uuid()] = ['item' => $key, 'qty' => isset($hit[2]) ? (float) $hit[2] : 1, 'serials' => Serials::tracked($hit[0]) ? [$code] : []];
        $set('items', $items);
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

    private function quote(): ?array
    {
        if ($this->quoteCache !== null) {
            return $this->quoteCache;
        }
        $d = $this->data ?? [];
        $items = $this->itemsInput($d['items'] ?? []);
        if (! $items || empty($d['warehouse_id'])) {
            return null;
        }

        return $this->quoteCache = rescue(fn () => app(StoreSales::class)->quote((int) $d['warehouse_id'], $items, (float) ($d['discount'] ?? 0), $d['phone'] ?? null, auth()->user()), null);
    }

    private function lineText(?string $item, $qty): string
    {
        if (! $item || ! ($q = $this->quote())) {
            return '—';
        }
        [$pid, $vid] = ProductPicker::parse($item);
        foreach ($q['lines'] as $k => $l) {
            if ((int) $l['product_id'] === $pid && (int) ($l['variant_id'] ?? 0) === (int) $vid) {
                $err = $q['errors']["items.$k"] ?? null;

                return $err ?: '৳'.number_format((float) $l['unit_price'], 2).' × '.\App\Support\Qty::label($l['qty'], $l['unit'] ?? null).' = ৳'.number_format((float) $l['line_total'], 2)
                    .(isset($l['shop_stock']) ? '  (stock '.\App\Support\Qty::label($l['shop_stock'], $l['unit'] ?? null).')' : '');
            }
        }

        return '—';
    }

    private function summary(Get $get): HtmlString
    {
        $q = $this->quote();
        if (! $q) {
            return new HtmlString('<span style="color:#6b6470">Add products to see the total.</span>');
        }
        $paid = $this->paidFrom((array) $get('payments'), (float) $q['total']);
        $due = max(0, round((float) $q['total'] - $paid, 2));
        $row = fn ($k, $v, $s = '') => '<div style="display:flex;justify-content:space-between;gap:24px;'.$s.'"><span>'.$k.'</span><span>'.$v.'</span></div>';
        $html = '<div style="max-width:340px;margin-left:auto">'
            .$row('Subtotal', '৳'.number_format((float) $q['subtotal'], 2))
            .((float) $q['discount'] > 0 ? $row('Discount', '−৳'.number_format((float) $q['discount'], 2)) : '')
            .((float) ($q['vat'] ?? 0) > 0 ? $row('VAT', '৳'.number_format((float) $q['vat'], 2)) : '')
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
        $this->save(print: true);
    }

    public function save(bool $print = false): void
    {
        $d = $this->form->getState();
        $q = $this->quote();
        try {
            $order = app(StoreSales::class)->create([
                'phone' => $d['phone'] ?? null,
                'name' => $d['name'] ?? null,
                'address' => $d['address'] ?? null,
                'email' => $d['email'] ?? null,
                'warehouse_id' => (int) ($d['warehouse_id'] ?? StoreSales::defaultWarehouse(auth()->user())),
                'items' => $this->itemsInput($d['items'] ?? []),
                'discount' => (float) ($d['discount'] ?? 0),
                'payments' => $this->paymentsInput($d['payments'] ?? [], (float) ($q['total'] ?? 0)),
                'note' => $d['note'] ?? null,
            ], auth()->user());
        } catch (CheckoutException $e) {
            Notification::make()->title('Could not save')->body($e->getMessage())->danger()->persistent()->send();

            return;
        } catch (Throwable $e) {
            report($e);
            Notification::make()->title('Could not save')->body($e->getMessage())->danger()->persistent()->send();

            return;
        }

        Notification::make()->title('Invoice '.$order->order_no.' saved')->success()->send();
        if ($print) {
            $this->js('window.open('.json_encode(route('admin.sales.invoice', $order)).', "_blank")');
        }
        $this->redirect(SaleResource::getUrl('view', ['record' => $order]));
    }
}
