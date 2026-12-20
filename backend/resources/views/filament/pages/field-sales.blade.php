@php
    use App\Filament\Support\Ui;
    $rows = $this->rows();
    $visits = $this->visits();
@endphp
<x-filament-panels::page>
    <div class="nr-card nr-vm-bar">
        <label>Month <input type="month" wire:model.live="month" class="nr-vm-month"></label>
        <span class="nr-empty">Sales = SR orders this month (not cancelled / returned), before delivery charge.</span>
    </div>

    <div class="nr-rd-stats">
        <div class="nr-card"><span>SR sales</span><b>{{ Ui::money($rows->sum('sales')) }}</b></div>
        <div class="nr-card"><span>Target (all SRs)</span><b>{{ Ui::money($rows->sum('target')) }}</b></div>
        <div class="nr-card"><span>Shop visits</span><b>{{ number_format($rows->sum('visits')) }}</b></div>
        <div class="nr-card"><span>Orders</span><b>{{ number_format($rows->sum('orders')) }}</b></div>
    </div>

    <div class="nr-card">
        <h3 class="nr-ap-h">Sales representatives</h3>
        @if ($rows->isEmpty())
            <p class="nr-empty">No SR yet. Add staff with the role <b>SR</b> (Settings → Staff), then give them a route (Customers → SR routes).</p>
        @else
            <div style="overflow-x:auto">
            <table class="nr-table" style="width:100%">
                <thead><tr><th>SR</th><th class="r">Target</th><th class="r">Sales</th><th style="min-width:140px">Achieved</th><th class="r">Visits</th><th class="r">Orders</th><th class="r">Strike rate</th></tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    <tr>
                        <td><b>{{ $r['sr']->name }}</b><br><span class="nr-empty">{{ $r['sr']->phone }}</span></td>
                        <td class="r">{{ $r['target'] > 0 ? Ui::money($r['target']) : '—' }}</td>
                        <td class="r">{{ Ui::money($r['sales']) }}</td>
                        <td>@if ($r['pct'] !== null)<div class="nr-fs-bar"><i style="width: {{ min(100, $r['pct']) }}%"></i></div> {{ $r['pct'] }}%@else — @endif</td>
                        <td class="r">{{ $r['visits'] }}</td>
                        <td class="r">{{ $r['orders'] }}</td>
                        <td class="r">{{ $r['strike'] !== null ? $r['strike'].'%' : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
            <p class="nr-empty" style="margin-top:.6rem">Strike rate = visits that ended with an order.</p>
        @endif
    </div>

    <div class="nr-card">
        <h3 class="nr-ap-h">Latest visits</h3>
        @if ($visits->isEmpty())
            <p class="nr-empty">No visits this month.</p>
        @else
            <div style="overflow-x:auto">
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Time</th><th>SR</th><th>Shop</th><th>Route</th><th>Result</th><th>Note / order</th></tr></thead>
                <tbody>
                @foreach ($visits as $v)
                    <tr>
                        <td style="white-space:nowrap">{{ $v->visited_at->format('M j, g:i A') }}</td>
                        <td>{{ $v->sr?->name }}</td>
                        <td>{{ $v->customer?->business_name ?: $v->customer?->name }}<br><span class="nr-empty">{{ $v->customer?->phone }}</span></td>
                        <td>{{ $v->route?->name ?? '—' }}</td>
                        <td>{!! Ui::pill(App\Models\SrVisit::RESULTS[$v->result] ?? $v->result, $v->result === 'ordered' ? 'green' : ($v->result === 'closed' ? 'amber' : 'gray'))->toHtml() !!}</td>
                        <td>
                            @if ($v->order)
                                <a href="{{ App\Filament\Resources\OrderResource::getUrl('view', ['record' => $v->order]) }}">{{ $v->order->order_no }}</a> · {{ Ui::money((float) $v->order->total) }}
                            @endif
                            {{ $v->reason }}
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
