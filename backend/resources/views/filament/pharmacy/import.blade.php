<x-filament-panels::page>
    <form wire:submit="check" class="nr-card nr-ph-form">
        <p class="nr-empty">Excel (.xlsx) or CSV, up to {{ number_format(\App\Services\Pharmacy\MedicineImport::MAX_ROWS) }} rows. Needed columns: Name, Generic. Other columns are used if they are there. <button type="button" class="nr-link" wire:click="template">Download a sample file</button></p>
        <div class="nr-ph-fields">
            <label class="nr-field wide"><span>File</span><input type="file" wire:model="file" accept=".csv,.xlsx,.txt">@error('file')<small class="err">{{ $message }}</small>@enderror</label>
            <label class="nr-field"><span>MRP and cost in the file are for</span><select wire:model.live="priceUnit" class="nr-select">@foreach (\App\Filament\Pages\Pharmacy\ImportMedicines::UNITS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
            <label class="nr-field"><span>Stock in the file is counted in</span><select wire:model.live="stockUnit" class="nr-select"><option value="piece">Pieces</option><option value="strip">Strips</option><option value="box">Boxes</option></select></label>
            <label class="nr-field"><span>Put the stock in</span><select wire:model.live="warehouseId" class="nr-select">@foreach (\App\Models\Warehouse::options() as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
            <label class="nr-field"><span>Category</span><select wire:model.live="categoryId" class="nr-select"><option value="">Medicine (new)</option>@foreach ($this->categories() as $id => $n)<option value="{{ $id }}">{{ $n }}</option>@endforeach</select></label>
        </div>
        <div><x-filament::button type="submit" wire:target="file, check" wire:loading.attr="disabled">Check the file</x-filament::button> <span wire:loading wire:target="file" class="nr-empty">Uploading…</span></div>
    </form>
    @if ($report)
        <div class="nr-card">
            <h3 class="nr-ap-h">{{ $report['ok'] }} rows are ready{{ $report['stock'] ? ', '.$report['stock'].' of them with stock' : '' }}</h3>
            @if ($report['bad'])
                <div class="nr-gr-alert" style="margin-bottom:12px"><b>{{ $report['bad'] }} rows will be left out:</b>
                    @foreach ($report['errors'] as $e)<div>Row {{ $e['line'] }}: {{ $e['text'] }}</div>@endforeach
                    @if ($report['bad'] > count($report['errors']))<div>…and {{ $report['bad'] - count($report['errors']) }} more</div>@endif
                </div>
            @endif
            @if ($report['sample'])
                <p class="nr-empty">Check that the price of one piece is right:</p>
                <table class="nr-table nr-cm-table" style="width:100%">
                    <thead><tr><th>Medicine</th><th>Pack</th><th class="r">MRP, one piece</th><th class="r">Cost, one piece</th><th>Batch</th><th class="r">Stock (pieces)</th></tr></thead>
                    <tbody>@foreach ($report['sample'] as $s)<tr><td><b>{{ $s['name'] }}</b><span class="nr-sub-line muted">{{ collect([$s['generic'], $s['form'], $s['company']])->filter()->implode(' · ') }}</span></td>
                        <td data-l="Pack">{{ $s['strip_size'] }} × {{ $s['box_strips'] }}</td><td class="r" data-l="MRP, one piece">{{ $s['mrp'] === null ? '—' : '৳ '.number_format($s['mrp'], 2) }}</td><td class="r" data-l="Cost, one piece">{{ $s['cost'] === null ? '—' : '৳ '.number_format($s['cost'], 2) }}</td>
                        <td data-l="Batch">{{ $s['batch'] ? $s['batch'].' · '.\Illuminate\Support\Carbon::parse($s['expiry'])->format('m/Y') : '—' }}</td><td class="r" data-l="Stock (pieces)">{{ \App\Support\Qty::fmt($s['stock']) }}</td></tr>@endforeach</tbody>
                </table>
                <div style="margin-top:14px"><x-filament::button wire:click="import" wire:loading.attr="disabled" color="success">Import {{ $report['ok'] }} medicines</x-filament::button> <span wire:loading wire:target="import" class="nr-empty">Importing, please wait…</span></div>
            @endif
        </div>
    @endif
</x-filament-panels::page>
