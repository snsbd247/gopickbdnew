@php
    $items = $this->items();
    $s = $this->summary();
    $edit = $this->editable();
@endphp
<x-filament-panels::page>
    <div class="nr-stats nr-stats-4">
        @foreach ([['Products', $s['total'], 'pink'], ['Counted', $s['counted'], 'green'], ['Left to count', $s['total'] - $s['counted'], 'amber'], ['Differences', $s['diff'], 'red']] as [$t, $v, $tone])
            <div class="nr-stat nr-tone-{{ $tone }}"><div class="nr-stat-body"><div class="nr-stat-label">{{ $t }}</div><div class="nr-stat-value">{{ number_format($v) }}</div></div></div>
        @endforeach
    </div>

    <div class="nr-card" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center">
        <input type="search" wire:model.live.debounce.400ms="q" placeholder="Search product or SKU..." class="nr-select" style="flex: 1 1 260px; background-image: none">
        @if ($racks = $this->racks())
            <select wire:model.live="rack" class="nr-select" style="flex: 0 1 200px"><option value="">All racks</option>@foreach ($racks as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach<option value="none">No shelf set</option></select>
        @endif
        @foreach (['all' => 'All', 'pending' => 'Not counted', 'diff' => 'Differences'] as $k => $label)
            <button type="button" wire:click="$set('show', '{{ $k }}')" class="nr-chip {{ $show === $k ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
        @unless ($edit)<span class="nr-empty">Completed {{ $this->record->completed_at?->format('M j, Y h:i A') }}</span>@endunless
    </div>

    <div class="nr-card">
        <table class="nr-table" style="width: 100%">
            <thead><tr><th>Product</th><th class="r">System</th><th class="r" style="width: 140px">Counted</th><th class="r">Difference</th></tr></thead>
            <tbody>
                @forelse ($items as $i)
                    @php($c = $counted[$i->id] ?? null)
                    @php($d = $c === null || $c === '' ? null : \App\Support\Qty::of((float) $c - $i->system_qty))
                    <tr wire:key="ci-{{ $i->id }}">
                        <td>{!! \App\Filament\Support\Ui::thumb($i->product?->mainImage?->path, $i->product?->name ?? '—', $i->variant ? \App\Filament\Support\StockItemSelect::variantLabel($i->variant) : $i->product?->sku) !!}@if ($i->place)<small class="nr-shelf">📍 {{ $i->place }}</small>@endif</td>
                        <td class="r">{{ $i->system_qty }}</td>
                        <td class="r">
                            @if ($edit)
                                <input type="number" min="0" step="any" inputmode="decimal" wire:model.blur="counted.{{ $i->id }}" class="nr-select" style="width: 110px; min-width: 0; text-align: right; background-image: none; padding-right: .6rem">
                            @else
                                {{ $i->counted_qty ?? '—' }}
                            @endif
                        </td>
                        <td class="r">
                            @if ($d !== null)
                                <b style="color: {{ $d === 0 ? '#15803d' : '#b91c1c' }}">{{ $d > 0 ? '+' : '' }}{{ $d }}</b>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="nr-empty">Nothing here.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="margin-top: 12px">{{ $items->links() }}</div>
    </div>
</x-filament-panels::page>
