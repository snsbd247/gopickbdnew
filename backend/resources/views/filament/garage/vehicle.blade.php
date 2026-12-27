@php
    use App\Filament\Resources\GarageJobResource;
    use App\Filament\Support\Ui;
    use App\Models\RepairJob;
    use App\Models\Vehicle;
    $v = $this->record->loadMissing('customer');
    $jobs = $this->jobs();
    $spent = $jobs->where('status', RepairJob::DELIVERED)->sum(fn ($j) => (float) $j->order?->total);
    $day = fn ($d) => $d ? $d->format('d M Y') : '—';
@endphp
<x-filament-panels::page>
    <div class="nr-tk-grid">
        <div style="display:grid;gap:1rem;min-width:0">
            @forelse ($jobs as $j)
                <div class="nr-card" wire:key="j{{ $j->id }}">
                    <div class="nr-gr-head"><h3 class="nr-ap-h" style="margin:0"><a class="nr-link" href="{{ GarageJobResource::getUrl('view', ['record' => $j->id]) }}">{{ $j->job_no }}</a> · {{ $j->created_at->format('d M Y') }}</h3><div>{!! GarageJobResource::pill($j) !!}</div></div>
                    <p style="margin:.2rem 0 .5rem">{{ $j->problem }}</p>
                    <p class="muted" style="margin:0">{{ $j->card->km_in !== null ? number_format($j->card->km_in).' km. ' : '' }}{{ $j->works->pluck('name')->implode(', ') }}{{ $j->works->isNotEmpty() && $j->parts->isNotEmpty() ? '. Parts: ' : '' }}{{ $j->parts->pluck('name')->implode(', ') }}</p>
                    @if ($j->order)<p style="margin:.5rem 0 0"><b>{{ Ui::money($j->order->total) }}</b> <span class="muted">{{ $j->order->order_no }}, {{ $j->name }}</span></p>@endif
                </div>
            @empty
                <div class="nr-card nr-empty">No job card yet.</div>
            @endforelse
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <h3 class="nr-gr-plate">{{ $v->plate }}</h3>
                <p style="margin:.2rem 0 .6rem">{{ $v->title() }}{{ $v->color ? ', '.$v->color : '' }}</p>
                <dl class="nr-gr-dl">
                    <dt>Owner</dt><dd>@if ($v->customer){{ $v->customer->name }}<br><a class="nr-link" href="tel:{{ $v->customer->phone }}">{{ $v->customer->phone }}</a>@else — @endif</dd>
                    <dt>Type</dt><dd>{{ Vehicle::KINDS[$v->kind] ?? $v->kind }}</dd>
                    <dt>Engine no.</dt><dd>{{ $v->engine_no ?: '—' }}</dd>
                    <dt>Chassis no.</dt><dd>{{ $v->chassis_no ?: '—' }}</dd>
                    <dt>Visits</dt><dd>{{ $jobs->count() }}</dd>
                    <dt>Total billed</dt><dd>{{ Ui::money($spent) }}</dd>
                </dl>
            </div>
            <div class="nr-card">
                <h3 class="nr-ap-h">Next service and papers</h3>
                <dl class="nr-gr-dl">
                    <dt>Kilometres</dt><dd>{{ $v->last_km !== null ? number_format($v->last_km) : '—' }}@if ($v->km_per_day)<br><span class="muted">about {{ number_format($v->km_per_day) }} km a day</span>@endif</dd>
                    <dt>Next service</dt><dd>{{ $day($v->next_service_on) }}@if ($v->next_service_km)<br>or {{ number_format($v->next_service_km) }} km @endif</dd>
                    @if ($v->service_due_on)<dt>Expected</dt><dd @style(['color:#B3261E;font-weight:700' => $v->service_due_on->lte(today())])>{{ $day($v->service_due_on) }}</dd>@endif
                    @foreach (Vehicle::PAPERS as $k => $label)
                        @php($d = $v->{$k.'_until'})
                        <dt>{{ $label }}</dt><dd @style(['color:#B3261E;font-weight:700' => $d?->lt(today())])>{{ $day($d) }}</dd>
                    @endforeach
                </dl>
                @if ($v->no_reminders)<p class="nr-empty" style="margin:.5rem 0 0">Reminder SMS is off for this vehicle.</p>@endif
                @if ($v->note)<p style="margin:.5rem 0 0;white-space:pre-line">{{ $v->note }}</p>@endif
            </div>
        </aside>
    </div>
</x-filament-panels::page>
