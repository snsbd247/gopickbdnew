@php
    use App\Filament\Support\Ui;
    use App\Models\FleetLog;
    use App\Models\FleetVehicle;
    $v = $this->record;
    $s = app(\App\Services\Fleet\Fleet::class)->stats($v, $from, $to);
    $logs = $v->logs()->with('expense')->whereDate('logged_on', '>=', $from)->whereDate('logged_on', '<=', $to)->limit(300)->get();
    $ending = $v->papersEnding();
@endphp
<x-filament-panels::page>
    @if ($ending)<div class="nr-gr-alert">{{ collect($ending)->map(fn ($d, $l) => $l.($d->lt(today()) ? ' ended on ' : ' ends on ').$d->format('j M Y'))->implode('. ') }}.</div>@endif
    <div class="nr-card" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end">
        <label class="nr-field"><span class="nr-empty">From</span><input type="date" wire:model.live="from" class="nr-select"></label>
        <label class="nr-field"><span class="nr-empty">To</span><input type="date" wire:model.live="to" class="nr-select"></label>
    </div>
    <div class="nr-tk-grid">
        <div style="min-width:0;display:grid;gap:1.2rem">
            <div class="nr-rd-stats">
                <div class="nr-card"><span>Cost</span><b>{{ Ui::money($s['cost']) }}</b></div>
                <div class="nr-card"><span>Drove</span><b>{{ number_format($s['km']) }} km</b></div>
                <div class="nr-card"><span>Cost of a km</span><b>{{ $s['per_km'] === null ? '—' : '৳ '.number_format($s['per_km'], 2) }}</b></div>
                <div class="nr-card"><span>Km from a litre</span><b>{{ $s['per_litre'] ?? '—' }}</b></div>
            </div>
            <div class="nr-card" style="min-width:0">
                @if ($logs->isEmpty())<p class="nr-empty">Nothing written in these days.</p>@else
                <table class="nr-table nr-cm-table" style="width:100%">
                    <thead><tr><th>Date</th><th>What</th><th class="r">Meter</th><th class="r">Cost</th><th></th></tr></thead>
                    <tbody>@foreach ($logs as $l)
                        <tr wire:key="l{{ $l->id }}">
                            <td><b>{{ $l->logged_on->format('d M Y') }}</b></td>
                            <td data-l="What"><span>{{ FleetLog::KINDS[$l->kind][0] }}{{ $l->litres ? ', '.\App\Support\Qty::fmt($l->litres).' L' : '' }}@if ($l->note)<span class="nr-sub-line muted">{{ $l->note }}</span>@endif</span></td>
                            <td class="r" data-l="Meter"><span>{{ $l->km === null ? '—' : number_format($l->km).' km' }}</span></td>
                            <td class="r" data-l="Cost"><span>{{ $l->expense ? Ui::money($l->expense->amount) : '—' }}</span></td>
                            <td class="r">@if ($this->allowed('delete')){{ ($this->removeLogAction)(['id' => $l->id]) }}@endif</td>
                        </tr>
                    @endforeach</tbody>
                </table>@endif
            </div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Vehicle</h3><div>{!! ($v->is_active ? Ui::pill('In use', 'blue') : Ui::pill('Stopped', 'gray'))->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Kind</dt><dd>{{ FleetVehicle::KINDS[$v->kind] ?? $v->kind }}</dd>
                    <dt>Meter</dt><dd>{{ number_format($s['meter']) }} km</dd>
                    <dt>Driver</dt><dd>{{ $v->driver ?: '—' }}@if ($v->driver_phone)<br><a href="tel:{{ $v->driver_phone }}">{{ $v->driver_phone }}</a>@endif</dd>
                    @foreach (FleetVehicle::PAPERS as $k => $l)<dt>{{ $l }}</dt><dd>{{ $v->{$k}?->format('d M Y') ?? '—' }}</dd>@endforeach
                </dl>
            </div>
            @if ($v->note)<div class="nr-card"><h3 class="nr-ap-h">Note</h3><p style="white-space:pre-line">{{ $v->note }}</p></div>@endif
        </aside>
    </div>
</x-filament-panels::page>
