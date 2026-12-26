@php
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\ProductResource;
    use App\Filament\Resources\LandingPageResource;
    use App\Filament\Pages\StockLevels;
    use App\Services\Report\DashboardData;
    use App\Models\Order;

    $d = $this->data();
    $cards = $d->cards($range);
    $ov = $d->salesOverview($period);
    $chart = DashboardData::lineChart($ov['points']);
    $src = $d->sources($period);
    $donut = DashboardData::donut($src['rows']);
    $todo = $d->todo();
    $recent = $d->recentOrders(4);
    $low = $d->lowStock(3);
    $user = auth()->user();
    $first = \Illuminate\Support\Str::of($user?->name ?? 'Admin')->before(' ')->toString();
    $first = in_array(strtolower($first), ['super', ''], true) ? 'Admin' : $first;
    $statusLabel = fn (string $s) => match ($s) { Order::PROCESSING => 'Processing', Order::CONFIRMED => 'Confirmed', default => Order::STATUSES[$s] ?? $s };
    $srcLabel = fn (string $s) => match ($s) { Order::SOURCE_LANDING => 'Landing Page', Order::SOURCE_PHONE => 'Phone', default => Order::SOURCES[$s] ?? $s };
    $ordersUrl = OrderResource::getUrl();
    // ব্যবসার ধরন (plan.md §১৪.গ): অনলাইন বন্ধ থাকলে কুরিয়ার/সোর্সের অংশ নেই, POS-এর অংশ আছে
    $online = \App\Support\SalesChannels::online();
    $posOn = \App\Support\Modules::enabled('pos');
    $posPage = \App\Filament\Pages\Pos\PointOfSale::class;
    $actions = array_slice(array_values(array_filter([
        // ক্রম মালিকের মোবাইল নমুনা অনুযায়ী (2026-12-04); যেটার অনুমতি নেই সেটার জায়গায় পরেরটা
        ['Add Product', 'heroicon-o-cube', ProductResource::getUrl('create'), ProductResource::canCreate()],
        ['Landing Page', 'heroicon-o-square-3-stack-3d', $online ? LandingPageResource::getUrl('create') : null, $online && LandingPageResource::canAccess()],
        ['New Order', 'heroicon-o-shopping-cart', $online ? OrderResource::getUrl('create') : null, $online && OrderResource::canCreate()],
        ['Courier Booking', 'heroicon-o-truck', $ordersUrl.'?status=ready', $online && OrderResource::canAccess()],
        ['Open POS', 'heroicon-o-calculator', $posOn ? $posPage::getUrl() : null, $posOn && $posPage::canAccess()],
        ['POS report', 'heroicon-o-chart-bar', $posOn ? \App\Filament\Pages\Pos\PosReport::getUrl() : null, $posOn && \App\Filament\Pages\Pos\PosReport::canAccess()],
        ['Stock levels', 'heroicon-o-archive-box', StockLevels::getUrl(), StockLevels::canAccess()],
    ], fn ($a) => $a[3])), 0, 4);
    $shop = (! $online && $posOn) ? app(\App\Services\Pos\PosService::class) : null;
    // অনলাইন বিক্রি চালু কিন্তু কোনো ডেলিভারি জোন চালু নেই → স্টোরে অর্ডার নেয়া বন্ধ থাকে
    $checkoutClosed = $online && ! \App\Models\DeliveryZone::active()->where('charge', '>', 0)->exists();
    $shifts = $shop ? \App\Models\PosSession::with(['terminal', 'user'])->whereNull('closed_at')->latest('id')->limit(5)->get() : collect();
@endphp

<x-filament-panels::page class="nr-dashboard-page">
<div class="nr-dash">

    @if ($checkoutClosed)
        <div role="alert" style="display:flex;gap:.75rem;align-items:flex-start;padding:1rem 1.25rem;border-radius:1rem;background:#fef2f2;border:1px solid #fecaca;color:#991b1b">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6 shrink-0" />
            <div>
                <strong>Online ordering is closed.</strong>
                No delivery zone is active, so customers cannot place orders on the website or landing pages.
                @if (\App\Filament\Resources\DeliveryZoneResource::canAccess())
                    <a href="{{ \App\Filament\Resources\DeliveryZoneResource::getUrl() }}" style="text-decoration:underline;font-weight:600">Set a charge and turn on delivery zones</a>
                @endif
            </div>
        </div>
    @endif

    {{-- শুভেচ্ছা --}}
    <section class="nr-hero">
        <div>
            <h2>{{ $this->greeting() }}, {{ $first }} 👋</h2>
            <p>Here's what's happening with your store today.</p>
        </div>
        <svg class="nr-hero-art" viewBox="0 0 220 110" aria-hidden="true">
            <g fill="none" style="stroke: var(--nr-tint-5)" stroke-width="2" stroke-linecap="round">
                <path d="M10 105 C60 70 110 55 210 10"/><path d="M70 78 C80 55 95 45 110 40"/><path d="M120 55 C135 35 150 28 170 26"/>
            </g>
            <g style="fill: var(--nr-tint-6)">
                <ellipse cx="40" cy="88" rx="11" ry="5" transform="rotate(-35 40 88)"/><ellipse cx="62" cy="70" rx="12" ry="5" transform="rotate(-50 62 70)"/>
                <ellipse cx="96" cy="60" rx="12" ry="5" transform="rotate(-20 96 60)"/><ellipse cx="112" cy="40" rx="10" ry="4.5" transform="rotate(-60 112 40)"/>
                <ellipse cx="150" cy="36" rx="12" ry="5" transform="rotate(-15 150 36)"/><ellipse cx="172" cy="25" rx="10" ry="4.5" transform="rotate(-40 172 25)"/>
                <ellipse cx="192" cy="16" rx="9" ry="4" transform="rotate(-25 192 16)"/>
            </g>
            <g fill="#E7C27A"><circle cx="84" cy="52" r="3"/><circle cx="132" cy="46" r="3"/><circle cx="182" cy="32" r="2.5"/></g>
        </svg>
        {{-- মোবাইলে ডানে পাতার ছবি (মালিকের নমুনা) --}}
        <svg class="nr-hero-leaf" viewBox="0 0 120 80" aria-hidden="true">
            <path d="M60 80 C58 60 62 40 74 22" fill="none" style="stroke: var(--nr-maroon-2)" stroke-width="2"/>
            <path d="M74 22 C70 8 82 0 100 2 C98 16 90 26 74 22 Z" style="fill: var(--nr-primary)"/>
            <path d="M64 44 C46 40 38 26 42 12 C56 16 66 28 64 44 Z" style="fill: var(--nr-brand-3)"/>
            <path d="M62 56 C78 46 96 48 108 58 C94 68 76 68 62 56 Z" style="fill: var(--nr-primary)" opacity=".85"/>
            <path d="M60 66 C44 62 30 66 20 76 C36 80 50 76 60 66 Z" style="fill: var(--nr-brand-3)" opacity=".9"/>
            <path d="M88 40 C96 30 110 28 118 32 C112 42 100 44 88 40 Z" style="fill: var(--nr-tint-6)"/>
            <g fill="none" stroke="#fff" stroke-width=".9" opacity=".7"><path d="M76 20 L96 5"/><path d="M62 42 L45 15"/><path d="M64 56 L104 58"/></g>
        </svg>
        <label class="nr-range">
            <x-filament::icon icon="heroicon-o-calendar-days" />
            <select wire:model.live="range" aria-label="Date range">
                @foreach (DashboardData::RANGES as $key => $name)
                    <option value="{{ $key }}">{{ $this->rangeLabel($key) }}</option>
                @endforeach
            </select>
        </label>
    </section>
    {{-- মোবাইল: তারিখের বাক্স ব্যানারের নিচে আলাদা কার্ডে --}}
    <label class="nr-range nr-range-m">
        <x-filament::icon icon="heroicon-o-calendar-days" />
        <select wire:model.live="range" aria-label="Date range (mobile)">
            @foreach (DashboardData::RANGES as $key => $name)
                <option value="{{ $key }}">{{ $this->rangeLabel($key) }}</option>
            @endforeach
        </select>
    </label>

    {{-- ৫টা স্ট্যাট কার্ড --}}
    <section class="nr-stats">
        @foreach ($cards as $c)
            <div class="nr-stat nr-tone-{{ $c['tone'] }} {{ $loop->index >= 4 ? 'nr-stat-x' : '' }}">
                <span class="nr-icon-box"><x-filament::icon :icon="$c['icon']" class="nr-icon" /></span>
                <div class="nr-stat-body">
                    <div class="nr-stat-label">{{ $c['label'] }}</div>
                    <div class="nr-stat-value">{{ $c['value'] }}</div>
                    <div class="nr-stat-hint">
                        @if ($c['delta'] === null)
                            <span>— {{ $c['vs'] }}</span>
                        @elseif ($c['delta'] >= 0)
                            <span class="nr-up">↑ +{{ rtrim(rtrim(number_format($c['delta'], 1), '0'), '.') }}%</span> {{ $c['vs'] }}
                        @else
                            <span class="nr-down">↓ {{ rtrim(rtrim(number_format($c['delta'], 1), '0'), '.') }}%</span> {{ $c['vs'] }}
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </section>

    <section class="nr-dash-grid">
        {{-- Sales Overview --}}
        <div class="nr-card">
            <div class="nr-card-head">
                <h3>Sales Overview</h3>
                <select class="nr-select" wire:model.live="period" aria-label="Period">
                    @foreach (DashboardData::PERIODS as $key => $name)
                        <option value="{{ $key }}">{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="nr-big">
                <strong>৳ {{ DashboardData::bdt($ov['total']) }}</strong>
                @if ($ov['delta'] !== null)
                    <span class="nr-delta {{ $ov['delta'] >= 0 ? 'up' : 'down' }}">{{ $ov['delta'] >= 0 ? '↑ +' : '↓ ' }}{{ rtrim(rtrim(number_format($ov['delta'], 1), '0'), '.') }}%</span>
                @endif
            </div>
            <div class="nr-sub">Total Sales ({{ $ov['label'] }})</div>
            <svg class="nr-chart" viewBox="0 0 {{ $chart['w'] }} {{ $chart['h'] }}" role="img" aria-label="Sales chart">
                <defs>
                    <linearGradient id="nrArea" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" style="stop-color: var(--nr-brand-3)" stop-opacity=".32"/>
                        <stop offset="100%" style="stop-color: var(--nr-brand-3)" stop-opacity=".03"/>
                    </linearGradient>
                </defs>
                @foreach ($chart['ticks'] as $tk)
                    <text x="{{ $chart['padL'] - 10 }}" y="{{ $tk['y'] + 4 }}" text-anchor="end">{{ $tk['label'] }}</text>
                @endforeach
                <line x1="{{ $chart['padL'] }}" y1="{{ $chart['base'] }}" x2="{{ $chart['w'] - $chart['padR'] }}" y2="{{ $chart['base'] }}" style="stroke: var(--nr-tint-5)"/>
                <path d="{{ $chart['area'] }}" fill="url(#nrArea)"/>
                <path d="{{ $chart['path'] }}" fill="none" style="stroke: var(--nr-primary)" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round"/>
                @foreach ($chart['dots'] as [$x, $y])
                    <circle cx="{{ $x }}" cy="{{ $y }}" r="3.6" style="fill: var(--nr-primary)" stroke="#fff" stroke-width="1.2"/>
                @endforeach
                @foreach ($chart['labels'] as $l)
                    <line x1="{{ $l['x'] }}" y1="{{ $chart['base'] }}" x2="{{ $l['x'] }}" y2="{{ $chart['base'] + 4 }}" style="stroke: var(--nr-tint-5)"/>
                    <text x="{{ $l['x'] }}" y="{{ $chart['h'] - 8 }}" text-anchor="middle">{{ $l['label'] }}</text>
                @endforeach
            </svg>
        </div>

        {{-- Orders by Source (অনলাইন চালু থাকলে) / খোলা শিফট (শুধু দোকান) --}}
        @if (! $online)
        <div class="nr-card">
            <div class="nr-card-head">
                <h3>Shop counters</h3>
                @if ($posOn)<a class="nr-more" href="{{ \App\Filament\Resources\PosSessionResource::getUrl() }}">Shifts</a>@endif
            </div>
            <div class="nr-todo">
                @forelse ($shifts as $sh)
                    @php($sum = $shop->summary($sh))
                    <a href="{{ $posPage::getUrl() }}">
                        <span class="grow"><b>{{ $sh->terminal?->name }}</b> · {{ $sh->user?->name }}<br>
                            <small>Since {{ $sh->opened_at?->format('h:i A') }} · {{ $sum['orders'] }} bills · ৳ {{ DashboardData::bdt($sum['sales']) }}</small></span>
                        <x-filament::icon icon="heroicon-m-chevron-right" class="chev" />
                    </a>
                @empty
                    <p class="nr-empty">No shift is open right now.@if ($posOn) Open POS to start selling.@endif</p>
                @endforelse
            </div>
        </div>
        @else
        <div class="nr-card">
            <div class="nr-card-head"><h3>Orders by Source</h3></div>
            <div class="nr-donut-wrap">
                <svg class="nr-donut" viewBox="0 0 160 160" role="img" aria-label="Orders by source">
                    <circle cx="80" cy="80" r="{{ $donut['r'] }}" fill="none" style="stroke: var(--nr-tint-3)" stroke-width="34"/>
                    <g transform="rotate(-90 80 80)">
                        @foreach ($donut['segs'] as $sg)
                            <circle cx="80" cy="80" r="{{ $donut['r'] }}" fill="none" stroke="{{ $sg['color'] }}" stroke-width="34"
                                    stroke-dasharray="{{ $sg['dash'] }}" stroke-dashoffset="{{ $sg['offset'] }}"/>
                        @endforeach
                    </g>
                    <circle cx="80" cy="80" r="43" fill="#fff"/>
                    <text x="80" y="80" text-anchor="middle" font-size="21" font-weight="700" fill="#1F1720">{{ number_format($src['total']) }}</text>
                    <text x="80" y="98" text-anchor="middle" font-size="11" fill="#2A2026">Total Orders</text>
                </svg>
                <div class="nr-legend">
                    @foreach ($src['rows'] as $r)
                        <div class="{{ $r['count'] ? '' : 'zero' }}"><i style="background: {{ $r['color'] }}"></i><b>{{ $r['label'] }}</b><span>{{ $r['pct'] }}%<em> ({{ $r['count'] }})</em></span></div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        {{-- Quick Actions + To Do --}}
        <div class="nr-col">
            <div class="nr-card nr-card-tinted">
                <div class="nr-card-head"><h3>Quick Actions</h3></div>
                <div class="nr-qa">
                    @foreach ($actions as $i => [$text, $icon, $url])
                        <a class="q{{ $i + 1 }}" href="{{ $url }}"><x-filament::icon :icon="$icon" />{{ $text }}</a>
                    @endforeach
                </div>
            </div>
            <div class="nr-card nr-card-tinted nr-todo-card">
                <div class="nr-card-head"><h3>To Do List</h3></div>
                <div class="nr-todo">
                    @foreach (array_values(array_filter([
                        $online ? ['Pending Orders', $todo['pending'], $ordersUrl.'?status=pending'] : null,
                        $online && $todo['on_hold'] ? ['On Hold Orders', $todo['on_hold'], $ordersUrl.'?status=on_hold'] : null,
                        $online ? ['Ready to Ship', $todo['ready'], $ordersUrl.'?status=ready'] : null,
                        ['Low Stock Products', $todo['low'], StockLevels::getUrl().'?card=low'],
                        \App\Support\Modules::enabled('returns') && \App\Filament\Resources\ReturnRequestResource::canAccess()
                            ? ['Return Requests', $todo['returns'], \App\Filament\Resources\ReturnRequestResource::getUrl().'?card=open'] : null,
                    ])) as $i => [$text, $count, $url])
                        <a href="{{ $url }}">
                            <span class="box {{ $i === 0 ? 'on' : '' }}">@if ($i === 0)<x-filament::icon icon="heroicon-m-check" />@endif</span>
                            <span class="grow">{{ $text }} ({{ $count }})</span>
                            <x-filament::icon icon="heroicon-m-chevron-right" class="chev" />
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="nr-dash-bottom">
        {{-- Recent Orders --}}
        <div class="nr-card">
            <div class="nr-card-head">
                <h3>{{ $online ? 'Recent Orders' : 'Recent Sales' }}</h3>
                <a class="nr-more" href="{{ $online || ! \App\Filament\Resources\SaleResource::canAccess() ? $ordersUrl : \App\Filament\Resources\SaleResource::getUrl() }}">View All <x-filament::icon icon="heroicon-m-arrow-right" style="width:1rem;height:1rem" /></a>
            </div>
            <div class="nr-table-wrap">
                <table class="nr-table">
                    <thead><tr><th>Order ID</th><th>Customer</th><th>Source</th><th>Amount</th><th>Payment</th><th>Status</th><th>Courier</th><th>Date</th><th></th></tr></thead>
                    <tbody>
                        @forelse ($recent as $o)
                            @php($s = $o->latestShipment)
                            <tr>
                                <td class="strong">#{{ $o->order_no }}</td>
                                <td><span class="nr-cust-name strong">{{ $o->name }}</span><span class="sub">{{ $o->phone }}</span></td>
                                <td><span class="nr-pill src-{{ $o->source }}">{{ $srcLabel($o->source) }}</span></td>
                                <td class="strong">৳ {{ DashboardData::bdt((float) $o->total) }}</td>
                                <td>
                                    @if ($o->source === Order::SOURCE_POS)
                                        POS
                                    @elseif ($o->payment_method === 'bkash')
                                        <span class="nr-bkash">bKash<svg viewBox="0 0 12 12" width="11" height="11" aria-hidden="true"><path d="M1 1 L11 4 L6 6 L8 11 Z" fill="#E2136E"/></svg></span>
                                    @else
                                        COD
                                    @endif
                                </td>
                                <td><span class="nr-pill st-{{ $o->status }}">{{ $statusLabel($o->status) }}</span></td>
                                <td>
                                    @if ($s)
                                        @php($cname = $s->courier === 'manual' ? ($s->courier_name ?: 'Courier') : ucfirst($s->courier))
                                        <span class="nr-courier"><i style="background: {{ str_contains(strtolower($cname), 'steadfast') ? '#1F6FEB' : '#E23B2E' }}">{{ strtoupper(substr($cname, 0, 1)) }}</i>{{ preg_replace('/\s*\(demo\)/i', '', $cname) }}</span>
                                    @else
                                        <span class="sub">—</span>
                                    @endif
                                </td>
                                <td>{{ $o->created_at->format('M j, Y') }}<span class="sub">{{ $o->created_at->format('h:i A') }}</span></td>
                                <td class="eye"><a href="{{ OrderResource::getUrl('view', ['record' => $o]) }}" aria-label="View {{ $o->order_no }}"><x-filament::icon icon="heroicon-o-eye" /></a></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="nr-empty">No orders yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{-- মোবাইল: ছবিসহ তালিকা (ডিজাইন অনুযায়ী) --}}
            <div class="nr-recent-m">
                @forelse ($recent as $o)
                    @php($img = $o->items->first()?->product?->mainImage?->path)
                    <a href="{{ OrderResource::getUrl('view', ['record' => $o]) }}">
                        @if ($img)<img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($img) }}" alt="" loading="lazy">@else<span class="ph"><x-filament::icon icon="heroicon-o-shopping-bag" /></span>@endif
                        <span class="grow">
                            <b>#{{ $o->order_no }}</b>
                            <span class="nr-cust-name">{{ $o->name }}</span>
                            <span class="amt">৳ {{ DashboardData::bdt((float) $o->total) }} •
                                @if ($o->source === Order::SOURCE_POS) POS @elseif ($o->payment_method === 'bkash')<em class="bk">bKash</em>@else COD @endif</span>
                        </span>
                        <span class="nr-pill st-{{ $o->status }}">{{ $statusLabel($o->status) }}</span>
                        <x-filament::icon icon="heroicon-m-chevron-right" class="chev" />
                    </a>
                @empty
                    <p class="nr-empty">No orders yet.</p>
                @endforelse
            </div>
        </div>

        {{-- Low Stock --}}
        <div class="nr-card">
            <div class="nr-card-head">
                <h3>Low Stock Products</h3>
                <a class="nr-more" href="{{ StockLevels::getUrl() }}?card=low">View All</a>
            </div>
            <div class="nr-low">
                @forelse ($low as $p)
                    <a href="{{ ProductResource::getUrl('view', ['record' => $p]) }}">
                        <img src="{{ $p->mainImage ? \Illuminate\Support\Facades\Storage::disk('public')->url($p->mainImage->path) : \App\Support\Brand::placeholder() }}" alt="" loading="lazy" @unless ($p->mainImage) data-ph @endunless>
                        <span class="grow">
                            <span class="name">{{ $p->name }}</span>
                            <span class="stock">Stock: {{ $p->totalStock() }}</span>
                        </span>
                        <x-filament::icon icon="heroicon-m-chevron-right" class="chev" />
                    </a>
                @empty
                    <p class="nr-empty">All products have enough stock.</p>
                @endforelse
            </div>
        </div>
    </section>
</div>
</x-filament-panels::page>
