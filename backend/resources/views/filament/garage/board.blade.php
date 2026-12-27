@php
    use App\Filament\Pages\Garage\WorkBoard;
    use App\Filament\Resources\GarageJobResource;
    $cols = $this->columns();
    $bays = $this->bays();
@endphp
<x-filament-panels::page>
    <div wire:poll.60s style="display:grid;gap:1rem">
        @if ($bays)
            <div class="nr-gr-bays">
                @foreach ($bays as $bay => $jobs)
                    <div class="{{ $jobs->isEmpty() ? 'free' : '' }}"><span>{{ $bay }}</span><b>{{ $jobs->isEmpty() ? 'Free' : $jobs->map(fn ($j) => $j->card->vehicle->plate)->implode(', ') }}</b></div>
                @endforeach
            </div>
        @endif
        <div class="nr-gr-board">
            @foreach ($cols as $key => $jobs)
                <section aria-label="{{ WorkBoard::COLUMNS[$key] }}">
                    <h3>{{ WorkBoard::COLUMNS[$key] }} <span>{{ $jobs->count() }}</span></h3>
                    @forelse ($jobs as $j)
                        <a href="{{ GarageJobResource::getUrl('view', ['record' => $j->id]) }}" class="{{ $j->late() ? 'late' : '' }}" wire:key="b{{ $j->id }}">
                            <b>{{ $j->card->vehicle->plate }}</b>
                            <span>{{ $j->card->vehicle->title() }}</span>
                            <span>{{ \Illuminate\Support\Str::limit($j->problem, 70) }}</span>
                            @php($who = $j->works->pluck('mechanic.name')->filter()->unique()->implode(', '))
                            <small>{{ collect([$j->works->isNotEmpty() ? $j->works->where('status', 'done')->count().' of '.$j->works->count().' done' : null, $who ?: null, $j->card->bay])->filter()->implode(' · ') }}</small>
                            @if ($j->promised_on)<small class="{{ $j->late() ? 'red' : '' }}">{{ $j->late() ? 'Late, promised '.$j->promised_on->format('M j') : 'Ready by '.$j->promised_on->format('M j') }}</small>@endif
                        </a>
                    @empty
                        <p>Nothing here</p>
                    @endforelse
                </section>
            @endforeach
        </div>
    </div>
</x-filament-panels::page>
