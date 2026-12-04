@php
    use App\Filament\Support\Ui;
    $products = $this->byProduct();
    $reasons = $this->byReason();
    $couriers = $this->byCourier();
    $damage = $this->damage();
@endphp
<x-filament-panels::page>
    <div class="nr-toolbar">
        @foreach ([30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'] as $d => $t)
            <button type="button" wire:click="$set('days', {{ $d }})" class="nr-chip {{ $days === $d ? 'is-active' : '' }}">{{ $t }}</button>
        @endforeach
    </div>

    <div class="nr-grid-2">
        <div class="nr-card">
            <div class="nr-card-head"><h3>Most returned products</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Product</th><th class="r">Returned</th><th class="r">Sold</th><th class="r">Rate</th></tr></thead>
                <tbody>
                    @forelse ($products as $p)
                        <tr><td>{{ $p->name }}</td><td class="r">{{ $p->returned }}</td><td class="r">{{ $p->sold }}</td>
                            <td class="r">{!! $p->rate === null ? '—' : Ui::pill($p->rate.'%', $p->rate >= 20 ? 'red' : ($p->rate >= 10 ? 'amber' : 'green'))->toHtml() !!}</td></tr>
                    @empty
                        <tr><td colspan="4" class="nr-empty">No returns in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="nr-card">
            <div class="nr-card-head"><h3>Why customers return</h3></div>
            @php($total = max(1, $reasons->sum('c')))
            @forelse ($reasons as $r)
                <div class="nr-meter">
                    <span class="nr-meter-label">{{ \App\Models\ReturnRequest::REASONS[$r->reason] ?? $r->reason }}</span>
                    <span class="nr-meter-track"><span style="width: {{ round($r->c / $total * 100) }}%; background: {{ \App\Services\Theme\ThemeColors::adminBrand() }}"></span></span>
                    <span class="nr-meter-num">{{ round($r->c / $total * 100) }}% ({{ $r->c }})</span>
                </div>
            @empty
                <p class="nr-empty">No returns in this period.</p>
            @endforelse
        </div>
    </div>

    <div class="nr-grid-2">
        <div class="nr-card">
            <div class="nr-card-head"><h3>Courier returns (RTO) rate</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Courier</th><th class="r">Parcels sent</th><th class="r">Came back</th><th class="r">Rate</th></tr></thead>
                <tbody>
                    @forelse ($couriers as $c)
                        <tr><td>{{ $c->courier }}</td><td class="r">{{ $c->shipped }}</td><td class="r">{{ $c->rto }}</td>
                            <td class="r">{!! Ui::pill($c->rate.'%', $c->rate >= 20 ? 'red' : ($c->rate >= 10 ? 'amber' : 'green'))->toHtml() !!}</td></tr>
                    @empty
                        <tr><td colspan="4" class="nr-empty">No parcels sent in this period.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="nr-card">
            <div class="nr-card-head"><h3>Damage loss by reason</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Reason</th><th class="r">Units</th><th class="r">Loss</th></tr></thead>
                <tbody>
                    @forelse ($damage as $d)
                        <tr><td>{{ $d->reason }}</td><td class="r">{{ $d->qty }}</td><td class="r">{{ Ui::money($d->loss) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="nr-empty">No damage recorded in this period.</td></tr>
                    @endforelse
                </tbody>
                @if ($damage->isNotEmpty())
                    <tfoot><tr><th>Total</th><th class="r">{{ $damage->sum('qty') }}</th><th class="r">{{ Ui::money($damage->sum('loss')) }}</th></tr></tfoot>
                @endif
            </table>
        </div>
    </div>
</x-filament-panels::page>
