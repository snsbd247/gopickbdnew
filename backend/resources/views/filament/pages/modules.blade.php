@php
    $words = $this->searchWords();
@endphp
<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6"
        x-data="{
            q: '', only: 'all', at: {}, words: @js($words),
            on(k) { return !! ($wire.data?.[k]) },
            hit(k) {
                const q = this.q.trim().toLowerCase();
                if (q && ! q.split(/\s+/).every(w => this.words[k].includes(w))) return false;
                return this.only === 'all' || !! this.at[k] === (this.only === 'on');
            },
            some(keys) { return keys.some(k => this.hit(k)) },
            count(keys) { return keys.filter(k => this.on(k)).length + ' of ' + keys.length + ' on' },
        }">
        {{ $this->form }}

        <div class="nr-mod-save">
            <span x-text="count(Object.keys(words))"></span>
            <x-filament::button type="submit" icon="heroicon-o-check">Save</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
