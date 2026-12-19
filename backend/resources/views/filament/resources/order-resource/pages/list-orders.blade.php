@php
    use App\Models\Order;
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\OrderResource\Pages\ListOrders;

    $c = $this->statusCounts();
    $cards = [
        ['Total Orders', $c['total'], 'pink', 'heroicon-o-shopping-cart', null],
        // নতুন অর্ডার এখানে অপেক্ষায় থাকে, কনফার্ম করলে Confirmed-এ যায় (মালিকের নির্দেশ 2026-12-11)
        ['Pending', $c['pending'], 'amber', 'heroicon-o-clock', Order::PENDING],
        ['Confirmed', $c['confirmed'], 'green', 'heroicon-m-check', Order::CONFIRMED],
        // Shipped = কুরিয়ারে এন্ট্রি (In review), Processing = কুরিয়ার ডেলিভারি করছে (v1.21.0)
        ['Shipped', $c['shipped'], 'blue', 'heroicon-o-truck', Order::SHIPPED],
        ['Processing', $c['processing'], 'purple', 'heroicon-o-arrow-path', Order::PROCESSING],
        ['Delivered', $c['delivered'], 'mint', 'heroicon-o-check-circle', Order::DELIVERED],
        ['Cancelled', $c['cancelled'], 'red', 'heroicon-o-x-circle', Order::CANCELLED],
    ];
    $canExport = \App\Support\Permissions::can('orders', 'export');
@endphp

<x-filament-panels::page class="fi-resource-list-records-page nr-ol nr-orders">
<div class="nr-ol-wrap">

    {{-- হেডার --}}
    <header class="nr-ol-header">
        <div class="nr-ol-title">
            <x-filament::icon icon="heroicon-o-shopping-cart" />
            <div>
                <h1>Orders</h1>
                <p>Manage, track and process all customer orders</p>
            </div>
        </div>
        <div class="nr-ol-actions">
            @if (OrderResource::canCreate() && \App\Support\SalesChannels::online())
                <a href="{{ OrderResource::getUrl('create') }}" class="nr-ol-btn create"><x-filament::icon icon="heroicon-o-plus" />Create Order</a>
            @endif
            <div class="nr-ol-bulk" x-data="{ open: false, msg: '' }" x-on:click.outside="open = false">
                <button type="button" class="nr-ol-btn" x-on:click="open = ! open"><x-filament::icon icon="heroicon-o-clipboard-document-check" />Bulk Action<x-filament::icon icon="heroicon-m-chevron-down" class="chev" /></button>
                <div class="nr-ol-menu" x-show="open" x-cloak x-transition.opacity>
                    <p class="nr-ol-menu-hint" x-text="msg || 'প্রথমে টেবিল থেকে অর্ডার বাছাই করুন'"></p>
                    @foreach ($this->bulkMenu() as [$name, $label, $icon])
                        <button type="button" x-on:click="
                            const t = document.querySelector('.nr-ol .fi-ta');
                            const tbl = t ? Alpine.$data(t) : null;
                            if (! tbl || ! tbl.selectedRecords.length) { msg = 'কোনো অর্ডার বাছাই করা হয়নি'; return; }
                            open = false; msg = '';
                            tbl.mountBulkAction('{{ $name }}')">
                            <x-filament::icon :icon="$icon" />{{ $label }}
                        </button>
                    @endforeach
                </div>
            </div>
            @if ($canExport)
                <button type="button" class="nr-ol-btn" wire:click="mountAction('exportCsv')"><x-filament::icon icon="heroicon-o-arrow-down-tray" />Export</button>
            @endif
        </div>
    </header>

    {{-- ৭টা কার্ড (Pending সহ) --}}
    <section class="nr-ol-stats is-7" style="--nr-cols: {{ count($cards) }}">
        @foreach ($cards as [$label, $value, $tone, $icon, $status])
            <button type="button" class="nr-ol-stat t-{{ $tone }} {{ $this->status === $status && $status ? 'is-on' : '' }}" wire:click="setStatusFilter(@js($status))">
                <span class="ic"><x-filament::icon :icon="$icon" /></span>
                <span class="tx"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></span>
            </button>
        @endforeach
    </section>

    {{-- মেনুর ব্যাজ = Pending কার্ড। মেনু Livewire-এ রিফ্রেশ হয় না, তাই সংখ্যা বদলালে এখান থেকে মেলানো হয় --}}
    <span hidden wire:key="nr-pending-{{ $c['pending'] }}" x-data x-init="
        const b = document.querySelector('.fi-sidebar-item-active .fi-badge');
        if (b) {
            let t = b;
            while (t.firstElementChild) t = t.firstElementChild;
            t.textContent = '{{ $c['pending'] }}';
            b.style.display = {{ $c['pending'] }} ? '' : 'none';
        }"></span>

    {{-- On hold-এর আলাদা কার্ড নেই বলে এখানে দেখানো হয় --}}
    @if ($c['on_hold'])
        <button type="button" class="nr-ol-hold" wire:click="setStatusFilter(@js(Order::ON_HOLD))">
            <x-filament::icon icon="heroicon-o-pause-circle" />
            <span><b>{{ number_format($c['on_hold']) }} on hold</b> — waiting for your check (not counted in Pending)</span><u>Show</u>
        </button>
    @endif

    {{-- সোর্স ট্যাব --}}
    <x-filament-panels::resources.tabs />

    {{-- ফিল্টার সারি --}}
    <form class="nr-ol-filters" wire:submit="applyFilters">
        <label class="sel date">
            <x-filament::icon icon="heroicon-o-calendar-days" />
            <select wire:model.live="date"><option value="">All Dates</option>@foreach (ListOrders::DATE_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
        </label>
        <label class="sel"><select wire:model.live="status"><option value="">All Status</option>@foreach (ListOrders::STATUS_OPTIONS as $k => $v)@continue($k === 'preorders' && ! \App\Services\Order\PreOrders::on())<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="source"><option value="">All Sources</option>@foreach (Order::SOURCES as $k => $v)<option value="{{ $k }}">{{ $k === Order::SOURCE_LANDING ? 'Landing Page' : ($k === Order::SOURCE_PHONE ? 'Phone' : $v) }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="payment"><option value="">All Payment</option>@foreach (ListOrders::PAYMENT_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="courier"><option value="">All Couriers</option>@foreach (ListOrders::COURIER_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" />
            <input type="search" wire:model="search" placeholder="Search by Order ID, Phone, Name..." aria-label="Search orders">
        </label>
        <button type="submit" class="nr-ol-filterbtn"><x-filament::icon icon="heroicon-o-funnel" />Filter</button>
    </form>

    {{ $this->table }}
</div>

{{-- এই পেজে টপবারের সার্চের লেখা স্যাম্পলের মতো --}}
<script>
</script>
</x-filament-panels::page>
