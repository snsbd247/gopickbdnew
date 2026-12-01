@if ($title === null)
    <button type="button" class="nr-topbar-menu" aria-label="Toggle menu"
            x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open()">
        <x-filament::icon :icon="$icon" />
    </button>
@else
    <div class="nr-topbar-title">
        <x-filament::icon :icon="$icon" />
        <span>{{ $title }}</span>
    </div>
@endif
