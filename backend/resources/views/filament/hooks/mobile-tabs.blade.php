@php
    // মোবাইলের নিচের ট্যাব বার: যার যে পেজে ঢোকার অনুমতি আছে শুধু সেগুলো
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\ProductResource;
    use App\Filament\Pages\Pos\PointOfSale;
    $route = request()->route()?->getName() ?? '';
    $tabs = array_filter([
        ['Dashboard', 'heroicon-o-home', filament()->getUrl(), $route === 'filament.admin.pages.dashboard', true],
        ['Orders', 'heroicon-o-shopping-bag', OrderResource::canAccess() ? OrderResource::getUrl() : null, str_contains($route, 'resources.orders.'), OrderResource::canAccess()],
        ['Products', 'heroicon-o-cube', ProductResource::canAccess() ? ProductResource::getUrl() : null, str_contains($route, 'resources.products.'), ProductResource::canAccess()],
        ['POS', 'heroicon-o-calculator', \App\Support\Modules::enabled('pos') && PointOfSale::canAccess() ? PointOfSale::getUrl() : null, false, \App\Support\Modules::enabled('pos') && PointOfSale::canAccess()],
    ], fn ($t) => $t[4]);
    $onPos = $route === 'filament.admin.pages.pos';
@endphp
@if (! $onPos)
<nav class="nr-mtabs" aria-label="Quick navigation">
    @foreach ($tabs as [$label, $icon, $url, $active])
        <a href="{{ $url }}" @class(['on' => $active])>
            <x-filament::icon :icon="$icon" />
            <span>{{ $label }}</span>
        </a>
    @endforeach
    <button type="button" x-data x-on:click="$store.sidebar.open()">
        <x-filament::icon icon="heroicon-o-squares-2x2" />
        <span>More</span>
    </button>
</nav>
@endif
