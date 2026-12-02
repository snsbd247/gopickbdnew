<div class="nr-brand">
    <div class="nr-brand-row">
        @if ($logo = \App\Support\Brand::logoRound())
            <img src="{{ $logo }}" alt="" style="height: 40px; width: 40px; border-radius: 999px; object-fit: cover; background: #fff">
        @else
        <svg viewBox="0 0 48 48" aria-hidden="true" fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round">
            <path d="M8 42 C18 32 26 22 40 6"/>
            <path d="M16 33 C11 31 8 27 8 22 C13 23 16 27 16 33 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M22 26 C18 22 17 17 19 12 C23 15 24 21 22 26 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M28 19 C27 14 29 10 33 7 C35 11 33 16 28 19 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M21 31 C26 31 30 29 32 25 C27 24 23 26 21 31 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M30 22 C34 22 37 20 39 16 C35 15 32 17 30 22 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M40 6 L43 3" stroke-width="1.2"/>
        </svg>
        @endif
        <span class="nr-brand-name">{{ \App\Support\Brand::name() }}</span>
    </div>
    <span class="nr-brand-sub">{{ filament()->getCurrentPanel()?->getId() === 'vendor' ? 'Seller Panel' : 'Admin Panel' }}</span>
</div>
