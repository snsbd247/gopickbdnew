@php
    // মোবাইলের নিচের ট্যাব বার (মালিকের নমুনা 2026-12-04): Dashboard, Orders, Products, Landing Page, More।
    // যার যে পেজে ঢোকার অনুমতি আছে শুধু সেগুলো; ল্যান্ডিং পেজ না থাকলে সেই জায়গায় POS।
    use App\Filament\Resources\OrderResource;
    use App\Filament\Resources\ProductResource;
    use App\Filament\Resources\LandingPageResource;
    use App\Filament\Pages\Pos\PointOfSale;
    $route = request()->route()?->getName() ?? '';
    $lp = \App\Support\SalesChannels::online() && LandingPageResource::canAccess();
    $pos = \App\Support\Modules::enabled('pos') && PointOfSale::canAccess();
    $sales = ! \App\Support\SalesChannels::blocked(\App\Filament\Resources\SaleResource::class) && \App\Filament\Resources\SaleResource::canAccess();
    $tabs = array_filter([
        ['Dashboard', 'heroicon-o-home', filament()->getUrl(), $route === 'filament.admin.pages.dashboard', \App\Filament\Pages\Dashboard::canAccess()],
        \App\Support\SalesChannels::online()
            ? ['Orders', 'heroicon-o-shopping-cart', OrderResource::canAccess() ? OrderResource::getUrl() : null, str_contains($route, 'resources.orders.'), OrderResource::canAccess()]
            : ['Sales', 'heroicon-o-receipt-percent', $sales ? \App\Filament\Resources\SaleResource::getUrl() : null, str_contains($route, 'resources.sales.'), $sales],
        ['Products', 'heroicon-o-cube', ProductResource::canAccess() ? ProductResource::getUrl() : null, str_contains($route, 'resources.products.'), ProductResource::canAccess()],
        $lp
            ? ['Landing Page', 'heroicon-o-square-3-stack-3d', LandingPageResource::getUrl(), str_contains($route, 'resources.landing-pages.'), true]
            : ['POS', 'heroicon-o-calculator', $pos ? PointOfSale::getUrl() : null, false, $pos],
    ], fn ($t) => $t[4]);
    $onPos = $route === 'filament.admin.pages.pos';
@endphp
{{-- লগইন পেজে নয়, POS স্ক্রিনে নয় (সেখানে নিচে Pay বার) --}}
@if (auth()->check() && ! $onPos)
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
