<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\IncompleteOrder;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Order\CheckoutException;
use App\Services\Order\OrderService;
use App\Services\Order\PriceCalculator;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * ম্যানুয়াল অর্ডার: WhatsApp / Facebook / ফোন কলের অর্ডার স্টাফ এখান থেকে এন্ট্রি দেয়।
 * দাম, স্টক, ডেলিভারি চার্জ — সব OrderService/PriceCalculator দিয়ে (ওয়েবসাইটের মতোই)।
 */
class CreateOrder extends CreateRecord
{
    protected static string $resource = OrderResource::class;
    protected static ?string $title = 'New manual order';

    public ?int $incompleteId = null;

    /** Quotation থেকে Convert (মডিউল quotations) */
    #[\Livewire\Attributes\Locked]
    public ?int $quotationId = null;

    /** Social inbox থেকে (মডিউল social_inbox) */
    #[\Livewire\Attributes\Locked]
    public ?int $inboxId = null;

    public function mount(): void
    {
        parent::mount();

        // ইনকমপ্লিট অর্ডার থেকে এলে আগে থেকে পূরণ
        $inc = request()->integer('incomplete') ? IncompleteOrder::find(request()->integer('incomplete')) : null;
        if ($inc) {
            $this->incompleteId = $inc->id;
            $this->form->fill([
                'source' => Order::SOURCE_PHONE,
                'phone' => $inc->phone,
                'name' => $inc->name,
                'address' => $inc->address,
                'items' => collect($inc->cart ?? [])->map(fn ($i) => [
                    'product_id' => $i['product_id'], 'variant_id' => $i['variant_id'] ?? null, 'qty' => $i['qty'] ?? 1,
                ])->values()->all() ?: [['qty' => 1]],
            ]);
        }

        // Quotation থেকে এলে (মডিউল quotations): কাস্টমার, পণ্য, ছাড় আগে থেকে — দাম এখনকার
        if ($qt = \App\Services\Quotation\Quotations::forConvert(request()->integer('quotation'))) {
            $this->quotationId = $qt->id;
            $this->form->fill([
                'source' => Order::SOURCE_PHONE, 'phone' => $qt->phone, 'name' => $qt->name, 'address' => $qt->address,
                'admin_note' => 'Quotation '.$qt->quote_no,
                'items' => collect($qt->items)->map(fn ($i) => ['product_id' => $i['product_id'], 'variant_id' => $i['variant_id'] ?? null, 'qty' => $i['qty']])->values()->all(),
            ]);
            if ($n = app(\App\Services\Quotation\Quotations::class)->priceNotice($qt, auth()->user())) {
                Notification::make()->title($qt->quote_no)->body($n)->warning()->persistent()->send();
            }
        }

        // Social inbox থেকে এলে: চ্যানেল, নাম, ফোন; পুরনো কাস্টমার হলে ঠিকানাও (v1.48.0)
        if ($conv = \App\Services\Social\SocialInbox::forOrder(request()->integer('inbox'))) {
            $this->inboxId = $conv->id;
            $last = $conv->phone ? Order::where('phone', $conv->phone)->latest('id')->first() : null;
            $this->form->fill([
                'source' => $conv->channel === \App\Models\SocialConversation::WHATSAPP ? Order::SOURCE_WHATSAPP : Order::SOURCE_FACEBOOK,
                'phone' => $conv->phone, 'name' => $conv->customer?->name ?? $conv->name, 'address' => $last?->address, 'delivery_zone_id' => $last?->delivery_zone_id,
                'admin_note' => 'From '.\App\Models\SocialConversation::CHANNELS[$conv->channel].' inbox',
                'items' => [['qty' => 1]],
            ]);
        }

        // পুরনো অর্ডার থেকে "Reorder" (v1.18.0): কাস্টমার, ঠিকানা, পণ্য আগে থেকে — দাম এখনকার
        $old = request()->integer('reorder') ? Order::find(request()->integer('reorder')) : null;
        if ($old) {
            $r = app(\App\Services\Order\Reorder::class)->lines($old);
            $this->form->fill([
                'source' => Order::SOURCE_PHONE,
                'phone' => $old->phone, 'name' => $old->name, 'address' => $old->address,
                'district' => $old->district, 'upazila' => $old->upazila, 'area' => $old->area,
                'delivery_zone_id' => $old->delivery_zone_id,
                'admin_note' => 'Reorder of '.$old->order_no,
                'items' => collect($r['lines'])->map(fn ($l) => [
                    'product_id' => $l['product']->id, 'variant_id' => $l['variant']?->id, 'qty' => $l['qty'],
                ])->values()->all() ?: [['qty' => 1]],
            ]);
            if ($r['skipped']) {
                Notification::make()->title('Not available any more: '.implode(', ', $r['skipped']))->warning()->persistent()->send();
            }
        }
    }

    public function form(Form $form): Form
    {
        return $form->columns(3)->schema([
            Forms\Components\Group::make()->columnSpan(2)->schema([
                Forms\Components\Section::make('Order came from')->schema([
                    Forms\Components\ToggleButtons::make('source')->hiddenLabel()->inline()->required()
                        ->default(Order::SOURCE_PHONE)
                        ->options([
                            Order::SOURCE_PHONE => 'Phone call',
                            Order::SOURCE_WHATSAPP => 'WhatsApp',
                            Order::SOURCE_FACEBOOK => 'Facebook',
                            Order::SOURCE_ADMIN => 'Admin (direct)',
                        ])
                        ->icons([
                            Order::SOURCE_PHONE => 'heroicon-o-phone',
                            Order::SOURCE_WHATSAPP => 'heroicon-o-chat-bubble-oval-left',
                            Order::SOURCE_FACEBOOK => 'heroicon-o-hand-thumb-up',
                            Order::SOURCE_ADMIN => 'heroicon-o-building-storefront',
                        ]),
                ]),
                Forms\Components\Section::make('Customer')->columns(2)->schema([
                    Forms\Components\TextInput::make('phone')->label('Mobile number')->required()->tel()
                        ->live(onBlur: true)
                        ->afterStateUpdated(function (?string $state, Set $set, Get $get) {
                            $phone = Phone::normalize($state);
                            if (! $phone) {
                                return;
                            }
                            $set('phone', $phone);
                            $c = Customer::where('phone', $phone)->first();
                            $last = Order::where('phone', $phone)->latest('id')->first();
                            if ($c && ! $get('name')) {
                                $set('name', $c->name);
                            }
                            if ($last && ! $get('address')) {
                                $set('address', $last->address);
                                $set('delivery_zone_id', $last->delivery_zone_id);
                            }
                        })
                        ->helperText(fn (Get $get) => $this->customerHint($get('phone'))),
                    Forms\Components\TextInput::make('name')->required()->maxLength(120),
                    Forms\Components\Textarea::make('address')->required()->rows(2)->minLength(8)->columnSpanFull(),
                    Forms\Components\Grid::make(3)->columnSpanFull()->schema([
                        Forms\Components\Select::make('district')->searchable()->live()
                            ->options(fn (Get $get) => \App\Support\BdLocations::districts() + (filled($get('district')) ? [$get('district') => $get('district')] : []))
                            ->afterStateUpdated(fn (Set $set) => $set('upazila', null)),
                        Forms\Components\Select::make('upazila')->label('Upazila / Thana')->searchable()
                            ->options(fn (Get $get) => \App\Support\BdLocations::upazilas($get('district')) + (filled($get('upazila')) ? [$get('upazila') => $get('upazila')] : [])),
                        Forms\Components\TextInput::make('area')->maxLength(120),
                    ]),
                    Forms\Components\Select::make('delivery_zone_id')->label('Delivery area')->required()->live()
                        ->options(fn () => DeliveryZone::active()->get()->mapWithKeys(fn ($z) => [$z->id => $z->name.' — ৳'.number_format((float) $z->charge)])),
                ]),
                Forms\Components\Section::make('Products')->schema([
                    Forms\Components\Repeater::make('items')->hiddenLabel()->columns(6)->minItems(1)->defaultItems(1)
                        ->addActionLabel('Add product')->live()
                        ->schema([
                            Forms\Components\Select::make('product_id')->label('Product')->required()->columnSpan(3)
                                ->searchable()->live()
                                ->getSearchResultsUsing(fn (string $search) => \App\Support\ProductSearch::apply(Product::visible(), $search)
                                    ->limit(20)->get()->mapWithKeys(fn (Product $p) => [$p->id => $p->name.' — ৳'.number_format($p->effectivePrice())]))
                                ->getOptionLabelUsing(fn ($value) => ($p = Product::find($value)) ? $p->name.' — ৳'.number_format($p->effectivePrice()) : null)
                                ->afterStateUpdated(fn (Set $set) => $set('variant_id', null)),
                            Forms\Components\Select::make('variant_id')->label('Size / option')->columnSpan(2)->live()
                                ->options(fn (Get $get) => ProductVariant::where('product_id', $get('product_id'))->get()
                                    ->mapWithKeys(fn ($v) => [$v->id => collect($v->options)->filter()->implode(' / ').' (stock '.$v->stock.')']))
                                ->visible(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('has_variants'))
                                ->required(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('has_variants')),
                            Forms\Components\TextInput::make('qty')->numeric()->step('any')->required()->minValue(0.001)->maxValue(PriceCalculator::MAX_QTY_PER_LINE)->default(1)->live(onBlur: true),
                        ]),
                ]),
                Forms\Components\Section::make('Notes')->columns(2)->collapsed()->schema([
                    Forms\Components\TextInput::make('coupon')->maxLength(40),
                    Forms\Components\Textarea::make('note')->label('Customer note')->rows(2),
                    Forms\Components\Textarea::make('admin_note')->label('Admin note')->rows(2)->columnSpanFull(),
                ]),
            ]),
            Forms\Components\Section::make('Summary')->columnSpan(1)->schema([
                Forms\Components\Placeholder::make('summary')->hiddenLabel()
                    ->content(fn (Get $get) => $this->summaryHtml($get)),
            ]),
        ]);
    }

    /** Quotation-এ দেয়া ছাড় (ডাটাবেজ থেকে, ব্রাউজার থেকে নয়) */
    private function quotationDiscount(): float
    {
        return $this->quotationId ? (float) \App\Models\Quotation::whereKey($this->quotationId)->where('status', '!=', \App\Models\Quotation::CONVERTED)->value('discount') : 0.0;
    }

    private function customerHint(?string $phone): ?HtmlString
    {
        $phone = Phone::normalize($phone);
        $c = $phone ? Customer::where('phone', $phone)->first() : null;
        if (! $c) {
            return $phone ? new HtmlString('<span style="color:#14663A">New customer</span>') : null;
        }

        return new HtmlString(sprintf(
            'Old customer · orders %d · delivered %d · <b style="color:%s">returned %d</b>%s',
            $c->total_orders, $c->delivered_orders, $c->returned_orders > 0 ? '#B3261E' : 'inherit', $c->returned_orders,
            ($c->is_blocked ? ' · <b style="color:#B3261E">BLOCKED</b>' : '')
                .($c->last_risk_level ? ' · fraud: <b style="color:'.($c->last_risk_level === 'risky' ? '#B3261E' : ($c->last_risk_level === 'safe' ? '#14663A' : '#7A5A00')).'">'.e($c->last_risk_level).'</b>' : ''),
        ));
    }

    private function summaryHtml(Get $get): HtmlString
    {
        $items = collect($get('items') ?? [])->filter(fn ($i) => ! empty($i['product_id']))
            ->map(fn ($i) => ['product_id' => (int) $i['product_id'], 'variant_id' => ! empty($i['variant_id']) ? (int) $i['variant_id'] : null, 'qty' => max(0.001, \App\Support\Qty::of($i['qty'] ?? 1))])
            ->values()->all();
        if (! $items) {
            return new HtmlString('<span style="color:#888">Add products to see the total.</span>');
        }

        $q = app(PriceCalculator::class)->quote($items, $get('delivery_zone_id') ? (int) $get('delivery_zone_id') : null, $get('coupon') ?: null,
            warehouses: \App\Support\Branches::stockWarehouses((string) ($get('source') ?: Order::SOURCE_PHONE)),
            wholesale: \App\Services\Wholesale\Wholesale::forOrder((string) ($get('source') ?: Order::SOURCE_PHONE), $get('phone') ?: null, null), offers: $this->quotationId ? null : 'web', extraDiscount: $this->quotationDiscount());
        $row = fn ($l, $v, $b = false) => sprintf('<div style="display:flex;justify-content:space-between;%s"><span>%s</span><span>৳%s</span></div>', $b ? 'font-weight:700;font-size:1.1em;border-top:1px solid #ddd;padding-top:6px;margin-top:4px' : '', e($l), number_format($v, 0));
        $lines = collect($q['lines'])->map(fn ($l) => isset($l['line_total']) ? $row((! empty($l['gift']) ? '🎁 ' : '').($l['name'] ?? '').($l['variant_label'] ? ' ('.$l['variant_label'].')' : '').' × '.\App\Support\Qty::label($l['qty'], $l['unit'] ?? null), $l['line_total']) : '')->implode('');
        $lines .= collect($q['offers'] ?? [])->map(fn ($o) => '<div style="color:#14663A;font-size:.9em">Offer: '.e($o['name']).'</div>')->implode('');
        $errors = collect($q['errors'])->map(fn ($e) => '<div style="color:#B3261E;font-size:.9em">'.e($e).'</div>')->implode('');

        return new HtmlString('<div style="display:flex;flex-direction:column;gap:4px">'.(! empty($q['wholesale']) ? '<div style="color:#3538CD;font-weight:600">Dealer prices</div>' : '').$lines
            .$row('Subtotal', $q['subtotal']).($q['discount'] > 0 ? $row('Discount', -$q['discount']) : '')
            .$row('Delivery', $q['delivery_charge']).$row('Total (COD)', $q['total'], true).$errors.'</div>');
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            $order = app(OrderService::class)->place([
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'delivery_zone_id' => (int) $data['delivery_zone_id'],
                'coupon' => $data['coupon'] ?? null,
                'note' => $data['note'] ?? null,
                'payment_method' => 'cod',
                'items' => collect($data['items'])->map(fn ($i) => [
                    'product_id' => (int) $i['product_id'],
                    'variant_id' => ! empty($i['variant_id']) ? (int) $i['variant_id'] : null,
                    'qty' => \App\Support\Qty::of($i['qty']),
                ])->all(),
            ], $data['source'], ['created_by' => auth()->id(), 'locale' => 'en', 'quotation_id' => $this->quotationId, 'extra_discount' => $this->quotationDiscount()]);
        } catch (CheckoutException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new Halt;
        }

        $extra = array_filter(['admin_note' => $data['admin_note'] ?? null, 'district' => $data['district'] ?? null,
            'upazila' => $data['upazila'] ?? null, 'area' => $data['area'] ?? null]);
        if ($extra) {
            $order->update($extra);
        }
        if ($this->quotationId) {
            app(\App\Services\Quotation\Quotations::class)->converted($this->quotationId, $order);
        }
        if ($this->inboxId) {
            app(\App\Services\Social\SocialInbox::class)->orderMade($this->inboxId, $order, auth()->user());
        }
        if ($this->incompleteId) {
            IncompleteOrder::whereKey($this->incompleteId)->update(['status' => IncompleteOrder::CONVERTED, 'converted_order_id' => $order->id, 'contacted_by' => auth()->id()]);
        }

        return $order;
    }

    protected function getRedirectUrl(): string
    {
        return OrderResource::getUrl('view', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Order '.$this->getRecord()->order_no.' created';
    }
}
