{{-- সব পেজে টপবার একই (মালিক 2026-12-04): ☰ · আইকন + পেজের নাম · সার্চ … Visit Website · বেল · ? · ছবি + নাম ⌄ --}}
<button type="button" class="nr-topbar-menu" aria-label="Toggle menu"
        x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()">
    <x-filament::icon icon="heroicon-o-bars-3" />
</button>
@if (filled($title))
    <div class="nr-topbar-title">
        <x-filament::icon :icon="$icon" />
        <span>{{ $title }}</span>
    </div>
@endif
{{-- টপবারে দোকানের লোগো নেই (মালিকের নির্দেশ 2026-12-04: "বাজে দেখাচ্ছে"; মোবাইল নমুনাতেও নেই) --}}
