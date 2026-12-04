{{-- সব তালিকা পেজের একই চেহারা (App\Filament\Support\NrListPage, UI.md §৩.চ) --}}
@php
    $m = $this->nrMeta();
    $cards = $this->nrCards();
    $filters = $this->nrFilters();
@endphp

<x-filament-panels::page class="fi-resource-list-records-page nr-ol nr-pl nr-gl" style="--nr-unit: ' {{ $m['unit'] }}'">
<div class="nr-ol-wrap">

    <header class="nr-ol-header">
        <div class="nr-ol-title">
            <x-filament::icon :icon="$m['icon']" />
            <div>
                <h1>{{ $m['title'] }}</h1>
                <p>{{ $m['subtitle'] }}</p>
            </div>
        </div>
        <div class="nr-ol-actions">
            @foreach ($this->nrButtons() as $b)
                @if (! empty($b['url']))
                    <a href="{{ $b['url'] }}" class="nr-ol-btn {{ ! empty($b['solid']) ? 'solid' : '' }}"><x-filament::icon :icon="$b['icon']" />{{ $b['label'] }}</a>
                @else
                    <button type="button" class="nr-ol-btn {{ ! empty($b['solid']) ? 'solid' : '' }}" wire:click="mountAction('{{ $b['action'] }}')"><x-filament::icon :icon="$b['icon']" />{{ $b['label'] }}</button>
                @endif
            @endforeach
        </div>
    </header>

    @if ($cards)
        {{-- কলামের সংখ্যা CSS ভেরিয়েবলে: inline grid দিলে মোবাইলের ২-কলাম নিয়ম কাজ করত না (কার্ড চেপে যেত) --}}
        <section class="nr-ol-stats" style="--nr-cols: {{ count($cards) > 6 ? (int) ceil(count($cards) / 2) : count($cards) }}">
            @foreach ($cards as [$label, $value, $tone, $icon, $key])
                <button type="button" class="nr-ol-stat t-{{ $tone }} {{ $key && $this->card === $key ? 'is-on' : '' }}" wire:click="nrSetCard(@js($key))">
                    <span class="ic"><x-filament::icon :icon="$icon" /></span>
                    @php($shown = is_numeric($value) ? number_format($value) : (string) $value)
                    <span class="tx"><span>{{ $label }}</span><strong class="{{ mb_strlen($shown) > 9 ? 'long' : '' }}" title="{{ $shown }}">{{ $shown }}</strong></span>
                </button>
            @endforeach
        </section>
    @endif

    @if (method_exists($this, 'getCachedTabs'))
        <x-filament-panels::resources.tabs />
    @endif

    <form class="nr-ol-filters" wire:submit="nrSearch">
        @foreach ($filters as $key => [$placeholder, $options])
            <label class="sel"><select wire:model.live="f.{{ $key }}"><option value="">{{ $placeholder }}</option>@foreach ($options as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></label>
        @endforeach
        @if ($this->nrSearchColumns())
            <label class="search">
                <x-filament::icon icon="heroicon-o-magnifying-glass" />
                <input type="search" wire:model="search" placeholder="{{ $m['search'] }}" aria-label="Search">
            </label>
            <button type="submit" class="nr-ol-filterbtn"><x-filament::icon icon="heroicon-o-funnel" />Filter</button>
        @endif
    </form>

    {{ $this->table }}
</div>
</x-filament-panels::page>
