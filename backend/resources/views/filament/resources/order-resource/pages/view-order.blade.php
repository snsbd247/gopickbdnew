@php
    use App\Models\Order;
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\LandingPageResource;
    use App\Filament\Support\CourierActions;
    use App\Services\Report\DashboardData;
    use Illuminate\Support\Facades\Storage;

    $o = $this->record->loadMissing(['items.product.mainImage', 'histories', 'latestShipment', 'customer', 'landingPage', 'fraudCheck', 'calls.staff', 'payments']);
    $money = fn ($v) => '৳ '.DashboardData::bdt((float) $v);
    $srcLabel = match ($o->source) { Order::SOURCE_LANDING => 'Landing Page', Order::SOURCE_PHONE => 'Phone', default => Order::SOURCES[$o->source] ?? $o->source };
    $hist = $o->histories->sortBy('created_at')->values();
    $reached = fn (string $s) => $hist->firstWhere('to_status', $s)?->created_at;
    $ship = $o->latestShipment;
    $isClosed = in_array($o->status, [Order::CANCELLED, Order::RETURNED], true);

    // স্টেপার: [লেবেল, আইকন, সম্পন্ন হলে সময়]
    $flowIndex = array_search($o->status, [Order::PENDING, Order::CONFIRMED, Order::SHIPPED, Order::PROCESSING, Order::DELIVERED, Order::PARTIAL_DELIVERED], true);
    // Processing-এর সময় (হিস্ট্রি না থাকলে): শেষ সিঙ্কের সময়, কিন্তু Delivered-এর পরে নয় (সিঙ্ক ডেলিভারির পরেও চলে)
    // delivered_at থেকে (ডেলিভারি উল্টালে null হয় — হিস্ট্রিতে পুরনো Delivered থাকলেও টিক দেখায় না)
    $deliveredAt = $o->delivered_at;
    $transitAt = ($ship && in_array($o->status, [Order::PROCESSING, Order::DELIVERED, Order::PARTIAL_DELIVERED, Order::RETURNED], true) && ($ship->last_synced_at || $o->delivered_at)) ? ($ship->last_synced_at ?? $ship->sent_at) : null;
    if ($transitAt && $deliveredAt && $transitAt->gt($deliveredAt)) {
        $transitAt = ($ship->sent_at && $ship->sent_at->lte($deliveredAt)) ? $ship->sent_at : $deliveredAt;
    }
    $steps = [
        ['Order Placed', 'heroicon-o-shopping-cart', $o->created_at],
        ['Confirmed', 'heroicon-o-check-badge', $reached(Order::CONFIRMED) ?? $o->confirmed_at],
        ['Shipped', 'heroicon-o-truck', $reached(Order::SHIPPED) ?? $o->shipped_at ?? $ship?->sent_at],
        // কুরিয়ার ডেলিভারির কাজ শুরু করেছে (v1.21.0-এর আগের অর্ডারে হিস্ট্রি নেই → সিঙ্কের সময়)
        ['Processing', 'heroicon-o-map-pin', $reached(Order::PROCESSING) ?? $transitAt],
        ['Delivered', 'heroicon-o-gift', $deliveredAt],
    ];
    // স্ট্যাটাস পেছনে গেলে (ডেলিভারি উল্টানো) পরের ধাপের পুরনো টিক নয় — বাতিল/ফেরতে আগের মতোই
    if (! $isClosed) {
        $rank = match ($o->status) { Order::CONFIRMED => 1, Order::SHIPPED => 2, Order::PROCESSING => 3, Order::DELIVERED, Order::PARTIAL_DELIVERED => 4, default => 0 };
        foreach ([1, 2, 3, 4] as $need) {
            if ($need > $rank) {
                $steps[$need][2] = null;
            }
        }
    }
    $next = $this->nextStatus();
    $customerOrders = $o->customer?->total_orders ?? Order::where('phone', $o->phone)->count();
    $returning = $customerOrders > 1;
    $dups = \App\Support\DuplicateOrders::for($o);
    $preShip = $o->is_preorder ? $o->items->map(fn ($i) => $i->product?->preorder_ships_on)->filter()->max() : null;

    // কুরিয়ার রেকর্ড (ফ্রড চেক): মোট + প্রতিটা সোর্স — ডেলিভারি, ক্যান্সেল/রিটার্ন, সাকসেস রেশিও
    $fc = $o->fraudCheck;
    $ratioOf = fn (int $ok, int $bad) => $ok + $bad > 0 ? (int) floor($ok / ($ok + $bad) * 100) : null;
    $fraudRows = collect($fc?->breakdown ?? [])->map(fn ($v, $k) => [
        'label' => ['pathao' => 'Pathao', 'steadfast' => 'Steadfast', 'internal' => 'This shop'][$k] ?? ucfirst($k),
        'delivered' => (int) ($v['delivered'] ?? 0), 'returned' => (int) ($v['returned'] ?? 0),
        'ratio' => $ratioOf((int) ($v['delivered'] ?? 0), (int) ($v['returned'] ?? 0)),
        'estimated' => ! empty($v['estimated']), 'reports' => (int) ($v['reports'] ?? 0),
        'failed' => false,
        'rating' => ! empty($v['rating']) ? ucfirst(str_replace('_', ' ', (string) $v['rating'])) : null,
        'risky_rating' => \App\Services\Fraud\FraudCheckService::riskyRating($v['rating'] ?? null),
    ])->values();
    foreach ((array) ($fc?->sources_ok ?? []) as $src => $ok) {
        if (! $ok && ! isset(($fc->breakdown ?? [])[$src])) {
            $fraudRows->push(['label' => ucfirst($src), 'failed' => true]);
        }
    }
    $fraudRatio = $fc ? ($fc->success_ratio !== null ? (int) floor((float) $fc->success_ratio) : null) : null;
    $fraudTone = ['safe' => 'ok', 'caution' => 'warn', 'risky' => 'bad'][$o->risk_level] ?? 'none';
    $wa = 'https://wa.me/88'.ltrim($o->phone, '+').'?text='.rawurlencode('প্রিয় '.$o->name.', আপনার অর্ডার '.$o->order_no.' সম্পর্কে '.\App\Support\Brand::name().' থেকে বলছি।');
    $courierName = $ship ? ($ship->courier === 'manual' ? preg_replace('/\s*\(demo\)/i', '', $ship->courier_name ?: 'Courier') : ucfirst($ship->courier)) : null;
    $payLabel = $o->payment_method === 'bkash' ? 'bKash' : 'Cash on Delivery (COD)';
    $payStatus = ['unpaid' => 'Unpaid', 'partial' => 'Partially paid', 'paid' => 'Paid', 'refunded' => 'Refunded'][$o->payment_status] ?? ucfirst($o->payment_status);
    $statusPill = match ($o->status) { Order::CONFIRMED => 'blue', Order::PROCESSING => 'violet', Order::SHIPPED, Order::DELIVERED, Order::PARTIAL_DELIVERED => 'green', Order::CANCELLED, Order::RETURNED => 'red', default => 'amber' };
@endphp

<x-filament-panels::page class="nr-od">
<div class="nr-od-grid">
    {{-- ===== বাম কলাম ===== --}}
    <div class="nr-od-main">

        {{-- অর্ডার কার্ড --}}
        <section class="nr-od-head">
            <span class="nr-od-headicon"><x-filament::icon icon="heroicon-o-shopping-cart" /></span>
            <div class="nr-od-id">
                <span class="nr-od-cap">Order ID</span>
                <span class="nr-od-no" x-data="{ c: false }">#{{ $o->order_no }}
                    <button type="button" title="Copy" x-on:click="navigator.clipboard.writeText('{{ $o->order_no }}'); c = true; setTimeout(() => c = false, 1200)">
                        <x-filament::icon x-show="! c" icon="heroicon-o-document-duplicate" /><x-filament::icon x-show="c" x-cloak icon="heroicon-m-check" />
                    </button>
                </span>
                <span class="nr-pill nr-pill-violet">{{ $srcLabel }} Order</span>
            </div>
            <div class="nr-od-sep"></div>
            <div class="nr-od-date">
                <x-filament::icon icon="heroicon-o-calendar-days" />
                <div>
                    <span class="nr-od-cap">Order Date</span>
                    <strong>{{ $o->created_at->format('M j, Y') }}</strong>
                    <span class="nr-od-time">{{ $o->created_at->format('h:i A') }}</span>
                </div>
            </div>
            <div class="nr-od-sep"></div>
            <div class="nr-od-status">
                <span class="nr-od-cap">Order Status</span>
                @php($allowed = $o->allowedNextStatuses())
                <label class="nr-od-statussel nr-tone-{{ $statusPill }}">
                    <select x-on:change="$wire.mountAction('setStatus', { status: $event.target.value }); $event.target.value = '{{ $o->status }}'" @disabled($allowed === []) aria-label="Order status">
                        <option value="{{ $o->status }}" selected>{{ Order::STATUSES[$o->status] }}</option>
                        @foreach ($allowed as $s)
                            <option value="{{ $s }}">{{ Order::STATUSES[$s] }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
        </section>

        {{-- স্টেপার --}}
        <section class="nr-card nr-od-steps">
            @foreach ($steps as $i => [$label, $icon, $at])
                @php($done = (bool) $at)
                @php($nextDone = isset($steps[$i + 1]) && $steps[$i + 1][2])
                <div class="nr-step {{ $done ? 'is-done' : '' }} {{ $i === 0 ? 'is-first' : '' }}">
                    @if ($i < count($steps) - 1)<span class="nr-step-line {{ $done && $nextDone ? 'on' : ($done ? 'half' : '') }}"></span>@endif
                    <span class="nr-step-dot {{ $done ? ($i === 0 ? 'green' : 'maroon') : '' }}">
                        @if ($done)<x-filament::icon icon="heroicon-m-check" />@else<x-filament::icon :icon="$icon" />@endif
                    </span>
                    <span class="nr-step-label">{{ $label }}</span>
                    @if ($done)<span class="nr-step-at">{{ $at->format('M j, h:i A') }}</span>@endif
                </div>
            @endforeach
            @if ($isClosed)
                <div class="nr-step is-done">
                    <span class="nr-step-dot red"><x-filament::icon icon="heroicon-m-x-mark" /></span>
                    <span class="nr-step-label">{{ Order::STATUSES[$o->status] }}</span>
                    <span class="nr-step-at">{{ ($reached($o->status) ?? $o->updated_at)->format('M j, h:i A') }}</span>
                </div>
            @endif
        </section>

        @if ($o->is_preorder || $o->subscription_id)
            {{-- Pre-order / Subscription (মডিউল preorder) --}}
            <div class="nr-od-pre" role="note">
                <x-filament::icon icon="{{ $o->is_preorder ? 'heroicon-o-clock' : 'heroicon-o-arrow-path' }}" />
                <div>
                    @if ($o->is_preorder)
                        <b>Pre-order.</b> Some products were ordered before stock arrived{{ $preShip ? ' — expected to ship around '.$preShip->format('M j, Y') : '' }}. Confirm and ship when the stock is in.
                    @endif
                    @if ($o->subscription_id)
                        <b>Subscription order.</b> Created automatically from a repeating order.
                        @if (\App\Services\Subscription\Subscriptions::on())
                            <a href="{{ \App\Filament\Resources\SubscriptionResource::getUrl() }}">See subscriptions</a>
                        @endif
                    @endif
                </div>
            </div>
        @endif

        @if ($dups->isNotEmpty())
            {{-- একই ফোন থেকে ৩ দিনের মধ্যে আরেকটা অর্ডার — নিজে থেকে কিছু বাতিল হয় না --}}
            <div class="nr-od-dup" role="note">
                <x-filament::icon icon="heroicon-o-document-duplicate" />
                <div>
                    <b>Possible duplicate.</b> This phone placed {{ $dups->count() === 1 ? 'another order' : $dups->count().' other orders' }} within {{ intdiv(\App\Support\DuplicateOrders::WINDOW_HOURS, 24) }} days:
                    @foreach ($dups as $d)
                        <a href="{{ OrderResource::getUrl('view', ['record' => $d]) }}">#{{ $d->order_no }}</a> <span class="nr-pill st-{{ $d->status }}">{{ Order::STATUSES[$d->status] ?? $d->status }}</span> {{ $money($d->total) }}@if (! $loop->last), @endif
                    @endforeach
                    <span class="hint">Check with the customer; if it is a repeat, cancel this one.</span>
                </div>
            </div>
        @endif

        <div class="nr-od-two">
            {{-- কাস্টমার --}}
            <section class="nr-card">
                <div class="nr-card-head">
                    <h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-user" />Customer Information</h3>
                    <a class="nr-pill nr-pill-pink" href="{{ OrderResource::getUrl() }}?tableSearch={{ $o->phone }}">Order History ({{ $customerOrders }})</a>
                </div>
                <ul class="nr-od-list">
                    <li><x-filament::icon icon="heroicon-o-user" /><span class="nr-bn">{{ $o->name }}</span></li>
                    <li><x-filament::icon icon="heroicon-o-phone" /><span>{{ $o->phone }}</span>
                        <a class="nr-od-btn wa" href="{{ $wa }}" target="_blank" rel="noopener" title="WhatsApp"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.3-.4.7-1.4a.5.5 0 0 0 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 2.9 2.9 0 0 0-.9 2.2 5 5 0 0 0 1.1 2.7 11.5 11.5 0 0 0 4.4 3.9c1.6.7 2.3.7 3.1.6a2.6 2.6 0 0 0 1.7-1.2 2.1 2.1 0 0 0 .1-1.2c0-.1-.2-.2-.5-.3Z"/></svg></a>
                        <a class="nr-od-btn call" href="tel:{{ $o->phone }}" title="Call"><x-filament::icon icon="heroicon-o-phone" /></a>
                    </li>
                    <li><x-filament::icon icon="heroicon-o-envelope" /><span>{{ $o->email ?: '—' }}</span></li>
                    <li><x-filament::icon icon="heroicon-o-identification" /><span>Customer Type:</span>
                        <span class="nr-pill {{ $o->customer?->is_blocked ? 'st-cancelled' : ($returning ? 'nr-pill-violet' : 'st-shipped') }}">{{ $o->customer?->is_blocked ? 'Blocked' : ($returning ? 'Returning Customer' : 'New Customer') }}</span></li>
                </ul>

                {{-- কুরিয়ার রেকর্ড — নিজে থেকে (Pathao + Steadfast + এই দোকান) --}}
                <div class="nr-od-fraud t-{{ $fraudTone }}" @if (! $fc) wire:poll.15s @endif>
                    @if ($fc)
                        <div class="top">
                            <span class="ttl"><x-filament::icon icon="heroicon-o-shield-check" />Courier record</span>
                            <span class="nr-pill {{ ['safe' => 'st-shipped', 'caution' => 'st-processing', 'risky' => 'st-cancelled'][$o->risk_level] ?? 'nr-pill-gray' }}">{{ ucfirst($o->risk_level ?? 'new') }}</span>
                        </div>
                        <div class="nums">
                            <div><strong>{{ $fc->delivered + $fc->returned }}</strong><span>Total</span></div>
                            <div class="ok"><strong>{{ $fc->delivered }}</strong><span>Delivered</span></div>
                            <div class="bad"><strong>{{ $fc->returned }}</strong><span>Cancelled</span></div>
                            <div class="ratio"><strong>{{ $fraudRatio !== null ? $fraudRatio.'%' : '—' }}</strong><span>Success</span></div>
                        </div>
                        <div class="bar" role="img" aria-label="Success {{ $fraudRatio ?? 0 }}%"><span style="width: {{ $fraudRatio ?? 0 }}%"></span></div>
                        <ul class="src">
                            @foreach ($fraudRows as $r)
                                <li>
                                    <b>{{ $r['label'] }}</b>
                                    @if ($r['failed'])
                                        <span class="muted">couldn't check</span>
                                    @elseif ($r['delivered'] + $r['returned'] === 0)
                                        <span class="{{ $r['risky_rating'] ? 'rep' : 'muted' }}">{{ $r['rating'] ?? 'no parcels yet' }}</span>
                                    @else
                                        <span>{{ $r['estimated'] ? '~' : '' }}{{ $r['delivered'] }} delivered · {{ $r['estimated'] ? '~' : '' }}{{ $r['returned'] }} cancelled</span>
                                        <em>{{ $r['ratio'] }}%</em>
                                        @if ($r['rating'])<span class="{{ $r['risky_rating'] ? 'rep' : 'muted' }}">{{ $r['rating'] }}</span>@endif
                                    @endif
                                    @if (! empty($r['reports']))<span class="rep">{{ $r['reports'] }} fraud report{{ $r['reports'] > 1 ? 's' : '' }}</span>@endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="foot">Checked {{ $fc->updated_at?->diffForHumans() }} · <button type="button" wire:click="mountAction('fraudCheck')">Re-check</button></p>
                    @else
                        <div class="top"><span class="ttl"><x-filament::icon icon="heroicon-o-shield-check" />Courier record</span></div>
                        <p class="muted">Checking Pathao &amp; Steadfast records… <button type="button" wire:click="mountAction('fraudCheck')">Check now</button></p>
                    @endif
                </div>
            </section>

            {{-- ঠিকানা --}}
            <section class="nr-card">
                <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-map-pin" />Delivery Address</h3></div>
                <p class="nr-od-addr nr-bn">{{ $o->address }}</p>
                <ul class="nr-od-list">
                    <li><x-filament::icon icon="heroicon-o-map-pin" /><span>District:</span> <span class="nr-bn">{{ $o->district ? \App\Support\BdLocations::label($o->district) : ($o->deliveryZone?->name ?? '—') }}</span></li>
                    <li><x-filament::icon icon="heroicon-o-map-pin" /><span>Upazila:</span> <span class="nr-bn">{{ $o->upazila ? \App\Support\BdLocations::label($o->upazila, $o->district) : '—' }}</span></li>
                    <li><x-filament::icon icon="heroicon-o-map" /><span>Area:</span> <span class="nr-bn">{{ $o->area ?: '—' }}</span></li>
                </ul>
            </section>
        </div>

        {{-- আইটেম --}}
        <section class="nr-card">
            @php($snItems = \App\Services\Serial\Serials::on() ? $o->items->filter(fn ($it) => \App\Services\Serial\Serials::tracked($it->product_id)) : collect())
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-clipboard-document-list" />Order Items ({{ $o->items->count() }})</h3>
                @if ($snItems->isNotEmpty() && ! in_array($o->status, [Order::CANCELLED, Order::RETURNED], true))
                    @php($snMiss = \App\Services\Serial\Serials::missing($o))
                    <button type="button" class="nr-chip {{ $snMiss ? 'nr-chip-warn' : '' }}" wire:click="mountAction('assignSerials')"><x-filament::icon icon="heroicon-o-qr-code" />{{ $snMiss ? 'Assign serial numbers' : 'Serial numbers' }}</button>
                @endif
            </div>
            <div class="nr-table-wrap">
                <table class="nr-table nr-od-items">
                    <thead><tr><th>Product</th><th class="r">Price</th><th class="c">Qty</th><th class="r">Subtotal</th></tr></thead>
                    <tbody>
                        @foreach ($o->items as $it)
                            @php($img = $it->product?->mainImage?->path)
                            <tr>
                                <td>
                                    <div class="nr-od-prod">
                                        <img src="{{ $img ? Storage::disk('public')->url($img) : asset('images/logo-round.png') }}" alt="" loading="lazy">
                                        <div>
                                            <strong class="nr-bn">{{ $it->product?->getTranslation('name', 'bn', false) ?: $it->product_name }}</strong>
                                            <span class="sub">@if ($it->sku)SKU: {{ $it->sku }}@endif @if ($it->variant_label)<i>|</i> Variant: <span class="nr-bn">{{ $it->variant_label }}</span>@endif</span>
                                            @if ($snItems->has($loop->index))
                                                @php($sns = \App\Services\Serial\Serials::assignedTo($it))
                                                <span class="nr-od-sn">@forelse ($sns as $sn)<b>S/N {{ $sn->serial }}</b>@if ($sn->warranty_until) <i>warranty till {{ $sn->warranty_until->format('j M Y') }}</i>@endif @empty<em>Serial number not assigned yet</em>@endforelse</span>
                                            @endif
                                        </div>
                                    </div>
                                </td>
                                <td class="r strong">{{ $money($it->unit_price) }}</td>
                                <td class="c"><span class="nr-od-qty">{{ $it->qtyLabel() }}</span></td>
                                <td class="r strong">{{ $money($it->line_total) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="nr-od-bottom">
                <div class="nr-od-notes">
                    <h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-document-text" />Remarks / Notes</h3>
                    <p class="nr-od-note nr-bn">{{ $o->customer_note ?: 'No customer note.' }}</p>
                    @if ($o->admin_note)
                        <p class="nr-od-note admin nr-bn"><b>Staff:</b> {!! nl2br(e($o->admin_note)) !!}</p>
                    @endif
                </div>
            <div class="nr-od-totals">
                <div><span>Items Total</span><b>{{ $money($o->subtotal) }}</b></div>
                <div><span>Delivery Charge</span><b>{{ $money($o->delivery_charge) }}</b></div>
                <div><span class="strong">Discount</span><b class="nr-up">- {{ $money($o->discount) }}</b></div>
                @if ((float) $o->advance_paid > 0)<div><span>Paid in advance</span><b class="nr-up">- {{ $money($o->advance_paid) }}</b></div>@endif
                <div class="grand"><span>Grand Total</span><b>{{ $money($o->total) }}</b></div>
            </div>
            </div>
        </section>

    </div>

    {{-- ===== ডান কলাম ===== --}}
    <aside class="nr-od-side">
        <section class="nr-card">
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-shopping-bag" />Order Summary</h3></div>
            <dl class="nr-od-dl">
                <div><dt>Order Source</dt><dd><span class="nr-pill src-{{ $o->source }}">{{ $srcLabel }}</span></dd></div>
                <div><dt>Landing Page</dt><dd>
                    @if ($o->landingPage)
                        <a class="nr-od-link" href="{{ url('/lp/'.$o->landingPage->slug) }}" target="_blank" rel="noopener">lp/{{ $o->landingPage->slug }} <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" /></a>
                    @else — @endif
                </dd></div>
                <div><dt>Payment Method</dt><dd><span class="nr-pill {{ $o->payment_method === 'bkash' ? 'nr-pill-pink' : 'st-processing' }}">{{ $payLabel }}</span></dd></div>
                <div><dt>Payment Status</dt><dd><span class="nr-pill {{ $o->payment_status === 'paid' ? 'st-shipped' : 'st-cancelled' }}">{{ $payStatus }}</span></dd></div>
                <div><dt>Assigned Courier</dt><dd>
                    @if ($courierName)
                        <span class="nr-courier"><i style="background: {{ str_contains(strtolower($courierName), 'steadfast') ? '#1F6FEB' : '#1C1A1F' }}">{{ strtoupper(substr($courierName, 0, 1)) }}</i>{{ $courierName }}</span>
                    @else — @endif
                </dd></div>
                <div><dt>Tracking Number</dt><dd>
                    @if ($ship?->tracking_code)
                        @if ($ship->tracking_url)
                            <span class="nr-od-track" x-data="{ c: false }">
                                <a class="nr-od-link" href="{{ $ship->tracking_url }}" target="_blank" rel="noopener">{{ $ship->tracking_code }}</a>
                                {{-- কুরিয়ারের সাইটে শুধু কোড চলে না (Steadfast) — কাস্টমারকে পাঠানোর জন্য পুরো লিংক কপি (v1.18.1) --}}
                                <button type="button" class="nr-od-copy" title="Copy tracking link" x-on:click="navigator.clipboard.writeText(@js($ship->tracking_url)); c = true; setTimeout(() => c = false, 1500)">
                                    <x-filament::icon x-show="! c" icon="heroicon-o-link" /><x-filament::icon x-show="c" x-cloak icon="heroicon-m-check" />
                                    <span x-text="c ? 'Copied' : 'Copy link'">Copy link</span>
                                </button>
                            </span>
                        @else{{ $ship->tracking_code }}@endif
                    @else — @endif
                </dd></div>
            </dl>
        </section>

        <section class="nr-card">
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-squares-plus" />Actions</h3></div>
            <div class="nr-od-actions">
                <button type="button" class="a-green" wire:click="mountAction('markNext')" @disabled(! $next)>
                    <x-filament::icon icon="heroicon-o-check-circle" />{{ $next ? 'Mark as '.Order::STATUSES[$next] : 'No next step' }}</button>
                <button type="button" class="a-violet" wire:click="mountAction('sendCourier')" @disabled(! in_array($o->status, \App\Services\Courier\CourierManager::SENDABLE, true))>
                    <x-filament::icon icon="heroicon-o-truck" />Create Shipment</button>
                <button type="button" class="a-pink" wire:click="mountAction('addNote')"><x-filament::icon icon="heroicon-o-pencil-square" />Add Note</button>
                <a class="a-wa" href="{{ $wa }}" target="_blank" rel="noopener"><svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Z"/></svg>Send WhatsApp</a>
                <button type="button" class="a-blue" wire:click="mountAction('sendSms')"><x-filament::icon icon="heroicon-o-chat-bubble-left-right" />Send SMS</button>
                <button type="button" class="a-red" wire:click="mountAction('cancelOrder')" @disabled(! in_array(Order::CANCELLED, $o->allowedNextStatuses(), true))>
                    <x-filament::icon icon="heroicon-o-x-circle" />Cancel Order</button>
            </div>
        </section>

        <section class="nr-card">
            <div class="nr-card-head"><h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-clock" />Order Timeline</h3></div>
            <ol class="nr-od-tl">
                @foreach ($hist as $i => $h)
                    <li class="done {{ $i === 0 ? 'first' : '' }} {{ in_array($h->to_status, [Order::CANCELLED, Order::RETURNED], true) ? 'bad' : '' }}">
                        <span class="dot"><x-filament::icon icon="heroicon-m-check" /></span>
                        <div><b>{{ $i === 0 ? 'Order Placed' : 'Order '.(Order::STATUSES[$h->to_status] ?? $h->to_status) }}</b>
                            <span>{{ $h->created_at?->format('M j, Y, h:i A') }}</span>
                            @if ($h->note && $i > 0)<em class="nr-bn">{{ $h->note }}</em>@endif</div>
                    </li>
                @endforeach
                @if ($next)
                    <li><span class="dot"></span><div><b class="muted">Next: {{ Order::STATUSES[$next] }}</b></div></li>
                @endif
            </ol>
        </section>
    </aside>
</div>

{{-- ===== স্যাম্পলের নিচে: কাজের অতিরিক্ত তথ্য ===== --}}
<div class="nr-od-extra">
    <section class="nr-card">
        <div class="nr-card-head">
            <h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-shield-check" />Fraud check</h3>
            <button type="button" class="nr-chip" wire:click="mountAction('fraudCheck')">Re-check</button>
        </div>
        @if ($o->fraudCheck)
            <p><span class="nr-pill {{ ['safe' => 'st-shipped', 'caution' => 'st-processing', 'risky' => 'st-cancelled'][$o->risk_level] ?? 'nr-pill-gray' }}">{{ CourierActions::riskLabel($o) }}</span>
                <span class="sub">{{ $o->fraudCheck->delivered }} delivered · {{ $o->fraudCheck->returned }} returned</span></p>
        @else
            <p class="nr-empty">Not checked yet.</p>
        @endif
    </section>
    <section class="nr-card">
        <div class="nr-card-head">
            <h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-phone-arrow-up-right" />Confirmation calls</h3>
            <button type="button" class="nr-chip" wire:click="mountAction('logCall')">Log call</button>
        </div>
        @forelse ($o->calls->sortByDesc('created_at')->take(4) as $c)
            <p class="nr-od-mini"><b>{{ \App\Models\OrderCall::RESULTS[$c->result] ?? $c->result }}</b> · {{ $c->staff?->name ?? 'Auto call' }} · {{ $c->created_at?->format('M j, h:i A') }}@if ($c->note)<br><span class="sub nr-bn">{{ $c->note }}</span>@endif</p>
        @empty
            <p class="nr-empty">No calls logged.</p>
        @endforelse
    </section>
    @if (\App\Support\Modules::enabled(\App\Services\AutoCall\AutoCallService::MODULE))
        @include('filament.partials.auto-call-card', ['o' => $o])
    @endif
    <section class="nr-card">
        <div class="nr-card-head">
            <h3 class="nr-od-h"><x-filament::icon icon="heroicon-o-credit-card" />bKash payments</h3>
            @if (auth()->user()?->isSuperAdmin() && $o->payments->where('status', 'completed')->isNotEmpty())
                <button type="button" class="nr-chip" wire:click="mountAction('refund')">Refund</button>
            @endif
        </div>
        @forelse ($o->payments as $p)
            <p class="nr-od-mini"><b>{{ $money($p->amount) }}</b> · {{ $p->status }} @if ($p->trx_id)· {{ $p->trx_id }}@endif</p>
        @empty
            <p class="nr-empty">No online payment.</p>
        @endforelse
    </section>
</div>
</x-filament-panels::page>
