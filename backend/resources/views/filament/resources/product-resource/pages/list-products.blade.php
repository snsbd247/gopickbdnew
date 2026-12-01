@php
    use App\Filament\Resources\ProductResource;
    use App\Filament\Resources\ProductResource\Pages\ListProducts;

    $c = $this->counts();
    $cards = [
        ['Total Products', $c['total'], 'pink', 'heroicon-o-cube', null, null],
        ['Active', $c['active'], 'green', 'heroicon-o-check-circle', 'active', null],
        ['Low Stock', $c['low'], 'amber', 'heroicon-o-gift', 'active', 'low'],
        ['Out of Stock', $c['out'], 'red', 'heroicon-o-x-circle', 'active', 'out'],
        ['Featured', $c['featured'], 'purple', 'heroicon-o-star', 'featured', null],
        ['Draft', $c['draft'], 'blue', 'heroicon-o-eye', 'draft', null],
    ];
@endphp

<x-filament-panels::page class="fi-resource-list-records-page nr-ol nr-pl">
<div class="nr-ol-wrap">

    <header class="nr-ol-header">
        <div class="nr-ol-title">
            <x-filament::icon icon="heroicon-o-cube" />
            <div>
                <h1>Products</h1>
                <p>Manage your products, stock and pricing</p>
            </div>
        </div>
        <div class="nr-ol-actions">
            <button type="button" class="nr-ol-btn" wire:click="mountAction('importCsv')"><x-filament::icon icon="heroicon-o-arrow-down-tray" />Import</button>
            <button type="button" class="nr-ol-btn" wire:click="mountAction('exportCsv')"><x-filament::icon icon="heroicon-o-arrow-up-tray" />Export</button>
            <a href="{{ ProductResource::getUrl('create') }}" class="nr-ol-btn solid"><x-filament::icon icon="heroicon-o-plus" />Add Product</a>
        </div>
    </header>

    <section class="nr-ol-stats">
        @foreach ($cards as [$label, $value, $tone, $icon, $st, $sk])
            <button type="button" class="nr-ol-stat t-{{ $tone }} {{ $this->pstatus === $st && $this->stock === $sk && ($st || $sk) ? 'is-on' : '' }}" wire:click="setCard(@js($st), @js($sk))">
                <span class="ic"><x-filament::icon :icon="$icon" /></span>
                <span class="tx"><span>{{ $label }}</span><strong>{{ number_format($value) }}</strong></span>
            </button>
        @endforeach
    </section>

    <form class="nr-ol-filters" wire:submit="applyFilters">
        <label class="sel wide"><select wire:model.live="category"><option value="">All Categories</option>@foreach ($this->categoryOptions() as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="pstatus"><option value="">All Status</option>@foreach (ListProducts::STATUS_OPTIONS as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        <label class="sel narrow"><select wire:model.live="stock"><option value="">Stock: All</option>@foreach (ListProducts::STOCK_OPTIONS as $k => $v)<option value="{{ $k }}">Stock: {{ $v }}</option>@endforeach</select></label>
        <label class="sel"><select wire:model.live="sort">@foreach (ListProducts::SORT_OPTIONS as $k => $v)<option value="{{ $k }}">Sort By: {{ $v }}</option>@endforeach</select></label>
        <label class="search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" />
            <input type="search" wire:model="search" placeholder="Search by product name, SKU..." aria-label="Search products">
        </label>
        <button type="submit" class="nr-ol-filterbtn"><x-filament::icon icon="heroicon-o-funnel" />Filter</button>
        <span class="nr-layout">
            <button type="button" class="{{ $display === 'grid' ? 'on' : '' }}" wire:click="setLayout('grid')" aria-label="Grid view"><x-filament::icon icon="heroicon-o-squares-2x2" /></button>
            <button type="button" class="{{ $display === 'list' ? 'on' : '' }}" wire:click="setLayout('list')" aria-label="List view"><x-filament::icon icon="heroicon-o-list-bullet" /></button>
        </span>
    </form>

    {{ $this->table }}
</div>
<script>
    document.querySelectorAll('.fi-global-search-field input').forEach((i) => i.setAttribute('placeholder', 'Search product (name, SKU, etc)...'));
</script>
</x-filament-panels::page>
