@php
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\BlockedEntryResource;
    use App\Filament\Resources\CustomerResource\Pages\ListCustomers;

    $c = $this->counts();
    $cards = [
        ['Total Customers', $c['total'], 'blue', 'heroicon-o-user-group', null],
        ['New (30 days)', $c['new'], 'green', 'heroicon-o-sparkles', 'new'],
        ['Returning', $c['returning'], 'purple', 'heroicon-o-arrow-path', 'returning'],
        ['Registered', $c['registered'], 'pink', 'heroicon-o-identification', 'registered'],
        ['Risky', $c['risky'], 'red', 'heroicon-o-shield-exclamation', 'risky'],
        ['Blocked', $c['blocked'], 'amber', 'heroicon-o-no-symbol', 'blocked'],
    ];
    $canExport = \App\Support\Permissions::can('customers', 'export');
@endphp

<x-filament-panels::page class="fi-resource-list-records-page nr-ol nr-pl nr-cl">
<div class="nr-ol-wrap">

    <header class="nr-ol-header">
        <div class="nr-ol-title">
            <x-filament::icon icon="heroicon-o-user-group" />
            <div>
                <h1>Customers</h1>
                <p>Manage customers, order history and delivery success</p>
            </div>
        </div>
        <div class="nr-ol-actions">
            @if (BlockedEntryResource::canAccess())
                <a href="{{ BlockedEntryResource::getUrl() }}" class="nr-ol-btn"><x-filament::icon icon="heroicon-o-no-symbol" />Blocklist</a>
            @endif
            @if ($canExport)
                <button type="button" class="nr-ol-btn" wire:click="mountAction('exportCsv')"><x-filament::icon icon="heroicon-o-arrow-up-tray" />Export</button>
            @endif
            <a href="{{ OrderResource::getUrl('create') }}" class="nr-ol-btn solid"><x-filament::icon icon="heroicon-o-plus" />New Order</a>
        </div>
    </header>

    <section class="nr-ol-stats">
        @foreach ($cards as [$label, $value, $tone, $icon, $key])
            <button type="button" class="nr-ol-stat t-{{ $tone }} {{ $this->card === $key && $key ? 'is-on' : '' }}" wire:click="setCard(@js($key))">
                <span class="ic"><x-filament::icon :icon="$icon" /></span>
                <span class="tx"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></span>
            </button>
        @endforeach
    </section>

    <x-filament-panels::resources.tabs />

    <form class="nr-ol-filters" wire:submit="applyFilters">
        <label class="sel date">
            <x-filament::icon icon="heroicon-o-calendar-days" />
            <select wire:model.live="joined"><option value="">Joined: Any time</option>@foreach (ListCustomers::JOINED_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
        </label>
        <label class="sel"><select wire:model.live="orders"><option value="">All Orders</option>@foreach (ListCustomers::ORDERS_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="success"><option value="">All Success</option>@foreach (ListCustomers::SUCCESS_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="account"><option value="">All Accounts</option>@foreach (ListCustomers::ACCOUNT_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="sort">@foreach (ListCustomers::SORT_OPTIONS as $k => $v)<option value="{{ $k }}">Sort By: {{ $v }}</option>@endforeach</select></label>
        <label class="search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" />
            <input type="search" wire:model="search" placeholder="Search by name, phone, email..." aria-label="Search customers">
        </label>
        <button type="submit" class="nr-ol-filterbtn"><x-filament::icon icon="heroicon-o-funnel" />Filter</button>
    </form>

    {{ $this->table }}
</div>
<script>
    document.querySelectorAll('.fi-global-search-field input').forEach((i) => i.setAttribute('placeholder', 'Search customer, phone, order...'));
</script>
</x-filament-panels::page>
