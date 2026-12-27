@php
    use App\Filament\Resources\ProductBatchResource;
    use App\Filament\Support\Ui;
    use App\Support\Qty;
    [$rows, $companies, $suppliers] = $this->data();
    $value = fn ($b) => (float) $b->unit_cost * $b->qty_left;
    $dead = $rows->filter(fn ($b) => $b->expiry_date->lt(today()));
    $can = $this->canMake();
    $on = collect($pick)->filter(fn ($p) => ! empty($p['on']));
@endphp
<x-filament-panels::page>
    <div class="nr-card nr-ph-fields">
        <label class="nr-field"><span>Expires within (days)</span><input type="number" min="1" max="720" wire:model.blur="days" class="nr-select"></label>
        <label class="nr-field"><span>Company</span><select wire:model.live="company" class="nr-select"><option value="">All companies</option>@foreach ($companies as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select></label>
        <label class="nr-field"><span>Bought from</span><select wire:model.live="supplier" class="nr-select"><option value="">All suppliers</option><option value="none">Not known</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
        @if (count($this->warehouses()) > 1)<label class="nr-field"><span>Warehouse</span><select wire:model.live="wh" class="nr-select"><option value="">All</option>@foreach ($this->warehouses() as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>@endif
    </div>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Batches</span><b>{{ $rows->count() }}</b></div>
        <div class="nr-card"><span>At our cost</span><b>{{ Ui::money($rows->sum($value)) }}</b></div>
        <div class="nr-card"><span>Already expired</span><b>{{ $dead->count() }}</b></div>
        <div class="nr-card"><span>Expired, at cost</span><b>{{ Ui::money($dead->sum($value)) }}</b></div>
    </div>
    <form wire:submit="make" class="nr-card">
        @if ($rows->isEmpty())
            <p class="nr-empty" style="margin:0">No medicine expires in these days.</p>
        @else
            <table class="nr-table nr-cm-table nr-ph-pick" style="width:100%">
                <thead><tr>@if ($can)<th><button type="button" class="nr-link" wire:click="pickAll">All</button></th>@endif<th>Medicine</th><th>Company</th><th>Batch</th><th>Expiry</th><th class="r">In stock</th><th class="r">At cost</th>@if ($can)<th class="r">Return</th>@endif</tr></thead>
                <tbody>
                    @foreach ($rows as $b)
                        <tr wire:key="b{{ $b->id }}">
                            @if ($can)<td class="ck"><input type="checkbox" wire:model.live="pick.{{ $b->id }}.on" aria-label="Return {{ $b->product?->name }} {{ $b->batch_no }}"></td>@endif
                            <td><b>{{ $b->product?->name }}</b><span class="nr-sub-line muted">{{ $b->medicine?->line() }}</span></td>
                            <td data-l="Company">{{ $b->medicine?->company ?? '—' }}<span class="nr-sub-line muted">{{ $suppliers[$b->sid] ?? '' }}</span></td>
                            <td data-l="Batch">{{ $b->batch_no }}</td>
                            <td data-l="Expiry">{{ $b->expiry_date->format('d M Y') }}@if ($b->expiry_date->lt(today())) {!! Ui::pill('Expired', 'red')->toHtml() !!}@endif</td>
                            <td class="r" data-l="In stock">{{ $b->medicine?->pack($b->qty_left) ?? Qty::fmt($b->qty_left) }}</td>
                            <td class="r" data-l="At cost">{{ Ui::money($value($b)) }}</td>
                            @if ($can)<td class="r" data-l="Return (pieces)"><input type="number" min="0" max="{{ $b->qty_left }}" step="any" placeholder="{{ Qty::fmt($b->qty_left) }}" wire:model="pick.{{ $b->id }}.qty" class="nr-select" style="width:90px" aria-label="Pieces to return"></td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($can)
                <div class="nr-ph-fields" style="margin-top:16px">
                    <label class="nr-field"><span>Send to</span><select wire:model="to" class="nr-select"><option value="">Choose the supplier</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
                    <label class="nr-field"><span>Note (printed)</span><input type="text" maxlength="300" wire:model="note" class="nr-select"></label>
                    <div style="align-self:end"><x-filament::button type="submit" wire:loading.attr="disabled" :disabled="$on->isEmpty()">Make the return ({{ $on->count() }})</x-filament::button></div>
                </div>
                <p class="nr-empty" style="margin-top:10px">The chosen medicines leave the stock now. When the company answers, open the return and write what they gave: money, or off your bill.</p>
            @endif
        @endif
    </form>
</x-filament-panels::page>
