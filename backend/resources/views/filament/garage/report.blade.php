@php
    use App\Filament\Pages\Garage\GarageReport;
    use App\Filament\Support\Ui;
    [$t, $rows] = $this->data();
    $m = fn ($v) => Ui::money($v);
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end">
        <label class="nr-field"><span class="nr-empty">From</span><input type="date" wire:model.live="from" class="nr-select"></label>
        <label class="nr-field"><span class="nr-empty">To</span><input type="date" wire:model.live="to" class="nr-select"></label>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">@foreach (GarageReport::BY as $k => $l)<button type="button" class="nr-chip {{ $by === $k ? 'is-active' : '' }}" aria-pressed="{{ $by === $k ? 'true' : 'false' }}" wire:click="$set('by', '{{ $k }}')">{{ $l }}</button>@endforeach</div>
    </div>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Job cards billed</span><b>{{ $t['n'] }}</b></div>
        <div class="nr-card"><span>Labour</span><b>{{ $m($t['labour']) }}</b></div>
        <div class="nr-card"><span>Parts sold</span><b>{{ $m($t['parts']) }}</b></div>
        <div class="nr-card"><span>Parts and outside cost</span><b>{{ $m($t['cost']) }}</b></div>
        <div class="nr-card"><span>Profit</span><b>{{ $m($t['profit']) }}</b></div>
        <div class="nr-card"><span>Comeback cards</span><b>{{ $t['comeback'] }}</b></div>
    </div>
    <div class="nr-card">
        @if ($rows->isEmpty())
            <p class="nr-empty">No job card was billed in these days.</p>
        @elseif ($by === 'vehicle')
            <table class="nr-table nr-cm-table" style="width:100%">
                <thead><tr><th>Vehicle</th><th class="r">Cards</th><th class="r">Labour</th><th class="r">Parts</th><th class="r">Discount</th><th class="r">Cost</th><th class="r">Profit</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr wire:key="v{{ $r['id'] }}"><td><a class="nr-link" href="{{ \App\Filament\Resources\VehicleResource::getUrl('view', ['record' => $r['id']]) }}"><b>{{ $r['name'] }}</b></a><span class="nr-sub-line muted">{{ $r['sub'] }}</span></td>
                    <td class="r" data-l="Cards">{{ $r['n'] }}</td><td class="r" data-l="Labour">{{ $m($r['labour']) }}</td><td class="r" data-l="Parts">{{ $m($r['parts']) }}</td><td class="r" data-l="Discount">{{ $m($r['discount']) }}</td><td class="r" data-l="Cost">{{ $m($r['cost']) }}</td><td class="r" data-l="Profit"><b>{{ $m($r['profit']) }}</b></td></tr>@endforeach</tbody>
            </table>
        @elseif ($by === 'mechanic')
            <table class="nr-table nr-cm-table" style="width:100%">
                <thead><tr><th>Mechanic</th><th class="r">Cards</th><th class="r">Works</th><th class="r">Labour</th><th class="r">Outside cost</th><th class="r">Commission</th><th class="r">Came back</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr><td><b>{{ $r['name'] }}</b></td><td class="r" data-l="Cards">{{ $r['n'] }}</td><td class="r" data-l="Works">{{ $r['works'] }}</td><td class="r" data-l="Labour"><b>{{ $m($r['labour']) }}</b></td><td class="r" data-l="Outside cost">{{ $m($r['outside']) }}</td><td class="r" data-l="Commission">{{ $m($r['commission']) }}</td><td class="r" data-l="Came back">{{ $r['back'] }}</td></tr>@endforeach</tbody>
            </table>
        @else
            <table class="nr-table nr-cm-table" style="width:100%">
                <thead><tr><th>Work</th><th class="r">Times</th><th class="r">Labour</th><th class="r">Outside cost</th><th class="r">Left after outside</th><th class="r">Usual time</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr><td><b>{{ $r['name'] }}</b></td><td class="r" data-l="Times">{{ $r['works'] }}</td><td class="r" data-l="Labour">{{ $m($r['labour']) }}</td><td class="r" data-l="Outside cost">{{ $m($r['outside']) }}</td><td class="r" data-l="Left after outside"><b>{{ $m($r['profit']) }}</b></td><td class="r" data-l="Usual time">{{ $r['mins'] === null ? '—' : ($r['mins'] >= 60 ? intdiv($r['mins'], 60).'h ' : '').($r['mins'] % 60).'m' }}</td></tr>@endforeach</tbody>
            </table>
        @endif
        <p class="nr-empty" style="margin-top:10px">Counted on the day the bill was made. Profit = labour + parts − discount − cost of parts − outside workshops. Salaries and other expenses are not in it.</p>
    </div>
</x-filament-panels::page>
