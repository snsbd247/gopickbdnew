@php
    use App\Filament\Pages\Pharmacy\PharmacyReport;
    use App\Filament\Support\Ui;
    [$t, $rows] = $this->data();
    $m = fn ($v) => Ui::money($v);
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display:flex;flex-wrap:wrap;gap:.75rem;align-items:flex-end">
        <label class="nr-field"><span class="nr-empty">From</span><input type="date" wire:model.live="from" class="nr-select"></label>
        <label class="nr-field"><span class="nr-empty">To</span><input type="date" wire:model.live="to" class="nr-select"></label>
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">@foreach (PharmacyReport::BY as $k => $l)<button type="button" class="nr-chip {{ $by === $k ? 'is-active' : '' }}" aria-pressed="{{ $by === $k ? 'true' : 'false' }}" wire:click="$set('by', '{{ $k }}')">{{ $l }}</button>@endforeach</div>
    </div>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Medicine sale</span><b>{{ $m($t['sale']) }}</b></div>
        <div class="nr-card"><span>Cost</span><b>{{ $m($t['cost']) }}</b></div>
        <div class="nr-card"><span>Profit</span><b>{{ $m($t['profit']) }}</b></div>
        <div class="nr-card"><span>Expired, at cost</span><b>{{ $m($t['expired']) }}</b></div>
        <div class="nr-card"><span>Company gave back</span><b>{{ $m($t['back']) }}</b></div>
    </div>
    <div class="nr-card">
        @if ($rows->isEmpty())
            <p class="nr-empty">Nothing in these days.</p>
        @elseif ($by === 'expiry')
            <table class="nr-table nr-cm-table" style="width:100%">
                <thead><tr><th>Company</th><th class="r">Batches</th><th class="r">At our cost</th><th class="r">Company gave back</th><th class="r">Waiting</th><th class="r">Loss</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr><td><b>{{ $r['name'] }}</b></td><td class="r" data-l="Batches">{{ $r['n'] }}</td><td class="r" data-l="At our cost">{{ $m($r['value']) }}</td><td class="r" data-l="Company gave back">{{ $m($r['back']) }}</td><td class="r" data-l="Waiting">{{ $m($r['wait']) }}</td><td class="r" data-l="Loss"><b>{{ $m(max(0, $r['value'] - $r['back'] - $r['wait'])) }}</b></td></tr>@endforeach</tbody>
            </table>
        @else
            <table class="nr-table nr-cm-table" style="width:100%">
                <thead><tr><th>{{ ['generic' => 'Generic', 'company' => 'Company', 'medicine' => 'Medicine'][$by] }}</th><th class="r">Pieces</th><th class="r">Sale</th><th class="r">Cost</th><th class="r">Profit</th><th class="r">Profit %</th></tr></thead>
                <tbody>@foreach ($rows as $r)<tr><td><b>{{ $r['name'] }}</b><span class="nr-sub-line muted">{{ $r['sub'] }}</span></td><td class="r" data-l="Pieces">{{ \App\Support\Qty::fmt($r['qty']) }}</td><td class="r" data-l="Sale">{{ $m($r['sale']) }}</td><td class="r" data-l="Cost">{{ $m($r['cost']) }}</td><td class="r" data-l="Profit"><b>{{ $m($r['profit']) }}</b></td><td class="r" data-l="Profit %">{{ $r['sale'] > 0 ? round($r['profit'] / $r['sale'] * 100, 1).'%' : '—' }}</td></tr>@endforeach</tbody>
            </table>
        @endif
        <p class="nr-empty" style="margin-top:10px">Sale is after the bill discount. Returned bills are not in it. The profit is before expiry loss, salaries and other expenses.</p>
    </div>
</x-filament-panels::page>
