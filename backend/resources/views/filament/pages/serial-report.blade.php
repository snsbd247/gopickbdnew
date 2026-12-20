@php
    use App\Filament\Support\Ui;
    use App\Models\WarrantyClaim;
    $stock = $this->stockRows();
    $ending = $this->ending();
    $rates = $this->claimRates();
    $counts = $this->claimCounts();
@endphp
<x-filament-panels::page>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>Serial products</span><b>{{ $stock->count() }}</b></div>
        <div class="nr-card"><span>Pieces in stock</span><b>{{ number_format($stock->sum('serials')) }}</b></div>
        <div class="nr-card"><span>Open claims</span><b>{{ collect($counts)->only(WarrantyClaim::OPEN)->sum() }}</b></div>
        <div class="nr-card"><span>Warranty ends in 30 days</span><b>{{ $ending->count() }}</b></div>
    </div>

    <div class="nr-card">
        <h3 class="nr-ap-h">Stock vs serial numbers</h3>
        @if ($stock->isEmpty())
            <p class="nr-empty">No product has “Track serial numbers” on yet (Products → edit → Stock).</p>
        @else
            <div style="overflow-x:auto">
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Product</th><th class="r">Stock</th><th class="r">Serials in stock</th><th class="r">Sold (serials)</th><th></th></tr></thead>
                <tbody>
                @foreach ($stock as $r)
                    @php $diff = (int) round($r['stock']) - $r['serials']; @endphp
                    <tr>
                        <td><a href="{{ App\Filament\Resources\ProductSerialResource::getUrl() }}?product={{ $r['product']->id }}"><b>{{ $r['product']->name }}</b></a></td>
                        <td class="r">{{ App\Support\Qty::fmt($r['stock']) }}</td>
                        <td class="r">{{ $r['serials'] }}</td>
                        <td class="r">{{ $r['sold'] }}</td>
                        <td>{!! $diff === 0 ? Ui::pill('Matches', 'green')->toHtml() : Ui::pill($diff > 0 ? $diff.' without serial — add serials' : abs($diff).' more serials than stock', 'amber')->toHtml() !!}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    <div class="nr-card">
        <h3 class="nr-ap-h">Stock check — scan the boxes in a warehouse</h3>
        <div class="nr-sr-audit">
            <select wire:model="warehouse" class="nr-vm-month">
                @foreach (App\Models\Warehouse::options() as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
            <textarea wire:model="scanned" rows="5" placeholder="Scan every serial-number box on the shelf (one per line)"></textarea>
            <button type="button" class="nr-ol-btn solid" wire:click="runAudit"><x-filament::icon icon="heroicon-o-check-badge" />Compare</button>
        </div>
        @if ($audit)
            <p style="margin-top:.6rem">{!! Ui::pill($audit['ok'].' found', 'green')->toHtml() !!} {!! Ui::pill(count($audit['missing']).' missing', count($audit['missing']) ? 'red' : 'gray')->toHtml() !!} {!! Ui::pill(count($audit['unknown']).' not in this warehouse\'s stock', count($audit['unknown']) ? 'amber' : 'gray')->toHtml() !!}</p>
            @if ($audit['missing'])
                <p class="nr-sn-h">Missing (in the system, not scanned)</p>
                <p class="nr-mono">@foreach ($audit['missing'] as $m){{ $m['serial'] }} <span class="nr-empty">({{ $m['name'] }})</span>@if (! $loop->last), @endif @endforeach</p>
                @if (App\Support\Permissions::can('serials', 'edit'))
                    <button type="button" class="nr-chip" wire:click="markMissingLost" wire:confirm="Mark all missing pieces as lost? Stock goes down.">Mark missing as lost</button>
                @endif
            @endif
            @if ($audit['unknown'])
                <p class="nr-sn-h">Scanned but not in this warehouse's stock</p>
                <p class="nr-mono">{{ implode(', ', $audit['unknown']) }}</p>
                <p class="nr-empty">Check them in Serial numbers — sold, in another warehouse, or never entered.</p>
            @endif
        @endif
    </div>

    <div class="nr-card">
        <h3 class="nr-ap-h">Warranty ends in the next 30 days</h3>
        @if ($ending->isEmpty())
            <p class="nr-empty">None.</p>
        @else
            <div style="overflow-x:auto">
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Serial</th><th>Product</th><th>Customer</th><th>Ends</th></tr></thead>
                <tbody>
                @foreach ($ending as $s)
                    <tr><td class="nr-mono">{{ $s->serial }}</td><td>{{ $s->product?->name }}</td>
                        <td>{{ $s->order?->name }} <span class="nr-empty">{{ $s->order?->phone }} · {{ $s->order?->order_no }}</span></td>
                        <td>{{ $s->warranty_until->format('j M Y') }}</td></tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>

    <div class="nr-sr-two">
        @foreach (['products' => 'Claims by product (12 months)', 'suppliers' => 'Claims by supplier (12 months)'] as $k => $title)
            <div class="nr-card">
                <h3 class="nr-ap-h">{{ $title }}</h3>
                @if ($rates[$k]->isEmpty())
                    <p class="nr-empty">No claims.</p>
                @else
                    <table class="nr-table" style="width:100%">
                        <thead><tr><th>{{ $k === 'products' ? 'Product' : 'Supplier' }}</th><th class="r">Claims</th><th class="r">Sold</th><th class="r">Rate</th></tr></thead>
                        <tbody>
                        @foreach ($rates[$k] as $r)
                            <tr><td>{{ $r['name'] }}</td><td class="r">{{ $r['claims'] }}</td><td class="r">{{ $r['sold'] ?: '—' }}</td>
                                <td class="r">{{ $r['sold'] ? round($r['claims'] / $r['sold'] * 100, 1).'%' : '—' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
