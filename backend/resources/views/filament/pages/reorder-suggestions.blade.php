@php
    use App\Filament\Support\Ui;
    use App\Support\Qty;
    $list = $this->shown();
    $companies = $this->companies();
    $suppliers = $this->suppliers();
    $on = collect($this->rows)->intersectByKeys($list)->filter(fn ($r) => ! empty($r['on']));
@endphp
<x-filament-panels::page>
    <div class="nr-card">
        <p class="nr-empty" style="margin:0">Products at or below their reorder level. Quantity = average sale per day (last 30 days) × {{ $this->days() }} days of stock, minus stock and goods on the way — never less than the reorder level. Change the days in Settings → General.</p>
    </div>
    @if ($companies)
        <div class="nr-card"><label class="nr-field"><span class="nr-empty">Company</span><select wire:model.live="company" class="nr-select"><option value="">All companies</option>@foreach ($companies as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select></label></div>
    @endif
    @if ($list->isEmpty())
        <div class="nr-card"><p class="nr-empty" style="margin:0">Nothing to order now. Every product has enough stock or is already on the way.</p></div>
    @else
        <form wire:submit="make" class="nr-card">
            <div style="overflow-x:auto">
                <table class="nr-table nr-ro" style="width:100%">
                    <thead><tr><th></th><th>Product</th><th class="r">Stock</th><th class="r">Sold (30 days)</th><th class="r">On the way</th><th>Order</th><th>Supplier</th><th class="r">Unit cost</th></tr></thead>
                    <tbody>
                    @foreach ($list as $k => $s)
                        <tr wire:key="r{{ $k }}">
                            <td><input type="checkbox" wire:model.live="rows.{{ $k }}.on" aria-label="Order {{ $s['name'] }}" style="width:20px;height:20px"></td>
                            <td class="pn" style="min-width:180px"><b>{{ $s['name'] }}</b>@if ($s['company'] ?? $s['sku'])<br><span class="nr-empty">{{ $s['company'] ?? $s['sku'] }}</span>@endif</td>
                            <td class="r st" data-l="Stock">{{ Qty::label($s['stock'], $s['unit']) }}<br><span class="nr-empty" style="white-space:nowrap">level {{ Qty::fmt($s['level']) }}</span></td>
                            <td class="r" data-l="Sold (30 days)">{{ Qty::fmt($s['sold']) }}</td>
                            <td class="r" data-l="On the way">{{ $s['incoming'] > 0 ? Qty::fmt($s['incoming']) : '—' }}</td>
                            <td class="qt" data-l="Order"><input type="number" min="0" step="any" wire:model="rows.{{ $k }}.qty" aria-label="Quantity of {{ $s['name'] }}" class="nr-vm-month" style="width:90px"></td>
                            <td class="sp" data-l="Supplier"><select wire:model="rows.{{ $k }}.supplier_id" aria-label="Supplier of {{ $s['name'] }}" class="nr-vm-month" style="min-width:150px"><option value="">Choose…</option>@foreach ($suppliers as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></td>
                            <td class="r uc">{{ Ui::money($s['cost']) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;margin-top:14px">
                <x-filament::button type="submit" icon="heroicon-o-clipboard-document-list" :disabled="$on->isEmpty()">Make draft orders ({{ $on->count() }})</x-filament::button>
                <span class="nr-empty">One order for each supplier.</span>
            </div>
        </form>
    @endif
</x-filament-panels::page>
