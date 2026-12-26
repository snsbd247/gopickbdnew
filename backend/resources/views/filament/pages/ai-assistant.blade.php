@php
    $u = $this->usage();
    $samples = $this->samples();
@endphp
<x-filament-panels::page>
    <div class="nr-ai">
        @if (! $this->isReady())
            <div class="nr-card nr-empty">
                The AI assistant needs an API key from Anthropic (Claude).
                @if (\App\Filament\Pages\IntegrationSettings::canAccess())<a class="nr-od-link" href="{{ \App\Filament\Pages\IntegrationSettings::getUrl() }}">Add it in Settings → Payment &amp; messaging</a>.@else Ask the owner to add it in Settings. @endif
            </div>
        @else
            <div class="nr-ai-chat" role="log" aria-label="Questions and answers">
                @forelse ($chat as $i => $t)
                    <div class="nr-ai-q" wire:key="q-{{ $i }}">{{ $t['q'] }}</div>
                    <div class="nr-card nr-ai-a" wire:key="a-{{ $i }}">{{ $this::html($t['a']) }}</div>
                @empty
                    <div class="nr-card nr-ai-start">
                        <p>Ask about your shop in Bangla or English. Answers come from the reports your role can see.</p>
                        <div class="row">
                            @foreach ($samples as $s)<button type="button" class="nr-chip" wire:click="ask(@js($s))" wire:loading.attr="disabled">{{ $s }}</button>@endforeach
                        </div>
                    </div>
                @endforelse
                <div class="nr-ai-wait" wire:loading.flex wire:target="ask"><x-filament::loading-indicator class="h-5 w-5" /> Looking at the reports… this can take up to a minute.</div>
            </div>
            <form class="nr-card nr-ai-form" wire:submit="ask">
                <label for="nr-ai-q" class="sr-only">Question</label>
                <textarea id="nr-ai-q" wire:model="question" rows="2" maxlength="2000" placeholder="Which products sold most this month?"
                    x-data x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.ask() }"></textarea>
                @error('question')<p class="err">{{ $message }}</p>@enderror
                <div class="row">
                    <small>{{ number_format($u['requests']) }} of {{ number_format($u['max_requests']) }} requests used this month. Check important figures in the report itself.</small>
                    @if ($chat)<x-filament::button type="button" color="gray" wire:click="clear">New chat</x-filament::button>@endif
                    <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:target="ask" wire:loading.attr="disabled">Ask</x-filament::button>
                </div>
            </form>
        @endif
    </div>
</x-filament-panels::page>
