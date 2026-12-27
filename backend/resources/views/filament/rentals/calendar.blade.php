@php
    use App\Filament\Pages\Rentals\RentalCalendar;
    use App\Filament\Resources\RentalResource;
    $from = $this->start();
    $rows = app(\App\Services\Rentals\Rentals::class)->calendar($from, RentalCalendar::DAYS);
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center">
        <button type="button" class="nr-chip" wire:click="step(-1)" aria-label="Two weeks before">‹</button>
        <label><span class="sr-only">First day</span><input type="date" wire:model.live="from" value="{{ $from->toDateString() }}" class="nr-select"></label>
        <button type="button" class="nr-chip" wire:click="step(1)" aria-label="Two weeks after">›</button>
        <b>{{ $from->format('j M') }} – {{ $from->addDays(RentalCalendar::DAYS - 1)->format('j M Y') }}</b>
        @if (RentalResource::canCreate())<span style="margin-left:auto"><x-filament::button tag="a" :href="RentalResource::getUrl('create')" icon="heroicon-o-plus">New rental</x-filament::button></span>@endif
    </div>
    <div class="nr-card" style="min-width:0">
        @if ($rows->isEmpty())<p class="nr-empty">Add the things you rent out in Rental items first.</p>@else
        <div class="nr-rc-wrap" tabindex="0" role="region" aria-label="Free items by day">
            <table class="nr-rc">
                <thead><tr><th scope="col">Item</th>@for ($d = 0; $d < RentalCalendar::DAYS; $d++)<th scope="col" @class(['is-today' => $from->addDays($d)->isToday()])>{{ $from->addDays($d)->format('D') }}<b>{{ $from->addDays($d)->format('j') }}</b></th>@endfor</tr></thead>
                <tbody>@foreach ($rows as $r)
                    <tr wire:key="r{{ $r['item']->id }}"><th scope="row">{{ $r['item']->label() }}<span>{{ $r['item']->qty }} in all</span></th>
                        @foreach ($r['days'] as $day => $c)<td class="{{ $c['free'] <= 0 ? 'is-full' : ($c['free'] < $r['item']->qty ? 'is-some' : 'is-free') }}" title="{{ $c['who'] ?: 'Free' }}">{{ $c['free'] <= 0 ? 'Full' : $c['free'] }}</td>@endforeach</tr>
                @endforeach</tbody>
            </table>
        </div>
        <p class="nr-empty" style="margin-top:10px">The number is how many are free all day. The Rentals list shows who has each item. Items that did not come back in time count as taken today.</p>@endif
    </div>
</x-filament-panels::page>
