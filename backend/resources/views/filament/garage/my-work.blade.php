@php
    use App\Filament\Support\Ui;
    use App\Models\GarageWork;
    use App\Support\Qty;
    $jobs = $this->jobs();
@endphp
<x-filament-panels::page>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Vehicles</span><b>{{ $jobs->count() }}</b></div>
        <div class="nr-card"><span>Work left</span><b>{{ $jobs->flatten()->where('status', '!=', 'done')->count() }}</b></div>
        <div class="nr-card"><span>Done today</span><b>{{ $this->doneToday() }}</b></div>
    </div>
    <div class="nr-rd-list">
        @forelse ($jobs as $works)
            @php($j = $works->first()->job)
            <div class="nr-card" wire:key="m{{ $j->id }}">
                <div style="display:flex;justify-content:space-between;gap:.75rem;flex-wrap:wrap"><h3 class="nr-gr-plate">{{ $j->card->vehicle->plate }}</h3><span class="muted">{{ $j->job_no }}{{ $j->card->bay ? ' · '.$j->card->bay : '' }}</span></div>
                <p style="margin:.1rem 0 .5rem">{{ $j->card->vehicle->title() }}@if ($j->promised_on) · <b @style(['color:#B3261E' => $j->late()])>{{ $j->late() ? 'late, promised ' : 'ready by ' }}{{ $j->promised_on->format('M j') }}</b>@endif</p>
                <p style="white-space:pre-line;margin:0 0 .4rem">{{ $j->problem }}</p>
                @if ($j->card->inspection)<p class="muted" style="white-space:pre-line;margin:0 0 .4rem">Inspection: {{ $j->card->inspection }}</p>@endif
                @if ($j->garageParts->isNotEmpty())<p class="muted" style="margin:0 0 .4rem">Parts: {{ $j->garageParts->map(fn ($p) => $p->name.' × '.Qty::fmt($p->qty).($p->repair_part_id ? '' : ' (not taken yet)'))->implode(', ') }}</p>@endif
                @foreach ($works as $w)
                    <div class="nr-gr-line" wire:key="mw{{ $w->id }}">
                        <div class="main"><b>{{ $w->name }}</b>@if ($w->note)<span class="muted">{{ $w->note }}</span>@endif</div>
                        <div class="side">{!! Ui::pill(...GarageWork::STATES[$w->status])->toHtml() !!}</div>
                        @if ($w->status !== 'done')
                            <div class="nr-rd-actions" style="flex-basis:100%">
                                @if ($w->status === 'todo')<x-filament::button color="gray" wire:click="set({{ $w->id }}, 'doing')">Start</x-filament::button>@endif
                                <x-filament::button color="success" icon="heroicon-o-check" wire:click="set({{ $w->id }}, 'done')">Finished</x-filament::button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @empty
            <div class="nr-card nr-empty">No work for you right now.</div>
        @endforelse
    </div>
</x-filament-panels::page>
