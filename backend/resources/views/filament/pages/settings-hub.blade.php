<x-filament-panels::page>
    <div class="nr-grid-3">
        @foreach ($this->cards() as [$title, $desc, $icon, $url])
            <a href="{{ $url }}" class="nr-card nr-link-card">
                <span class="nr-icon-box nr-tone-pink"><x-filament::icon :icon="$icon" class="nr-icon" /></span>
                <span>
                    <strong>{{ $title }}</strong>
                    <small>{{ $desc }}</small>
                </span>
            </a>
        @endforeach
    </div>
</x-filament-panels::page>
