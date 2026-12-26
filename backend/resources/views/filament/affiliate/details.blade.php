@php
    use App\Models\AffiliateReferral;
    use App\Models\AffiliatePayout;
    $m = fn ($v) => \App\Filament\Support\Ui::money((float) $v);
    $tone = ['pending' => 'amber', 'earned' => 'blue', 'available' => 'green', 'cancelled' => 'gray', 'requested' => 'amber', 'paid' => 'green', 'rejected' => 'gray'];
@endphp
<div style="display: flex; flex-direction: column; gap: 16px">
    <div class="nr-stats" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px">
        @foreach ([['Clicks', number_format($stats['clicks'])], ['Orders', $stats['orders']], ['Waiting', $m($stats['pending'] + $stats['earned'])], ['Available', $m($stats['available'])], ['Paid', $m($stats['paid'])], ['To pay', $m($stats['balance'])]] as [$l, $v])
            <div class="nr-card" style="padding: 10px 12px"><div style="font-size: 12px; color: #6b7280">{{ $l }}</div><div style="font-weight: 700; font-size: 17px">{{ $v }}</div></div>
        @endforeach
    </div>
    <div>
        <div style="font-weight: 700; margin-bottom: 6px">Orders from this link</div>
        <table class="nr-table" style="width: 100%; font-size: 13px">
            <thead><tr><th style="text-align: left">Order</th><th style="text-align: left">Date</th><th style="text-align: right">Order total</th><th style="text-align: right">Commission</th><th style="text-align: left">Status</th></tr></thead>
            <tbody>
            @forelse ($referrals as $r)
                <tr>
                    <td>{{ $r->order?->order_no ?? '#'.$r->order_id }}</td>
                    <td>{{ $r->created_at?->format('M j, Y') }}</td>
                    <td style="text-align: right">{{ $m($r->order?->total) }}</td>
                    <td style="text-align: right; font-weight: 600">{{ $m($r->amount) }}</td>
                    <td>{!! \App\Filament\Support\Ui::pill(AffiliateReferral::STATUSES[$r->status] ?? $r->status, $tone[$r->status] ?? 'gray') !!}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="color: #6b7280">No orders yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div>
        <div style="font-weight: 700; margin-bottom: 6px">Payouts</div>
        <table class="nr-table" style="width: 100%; font-size: 13px">
            <thead><tr><th style="text-align: left">Date</th><th style="text-align: right">Amount</th><th style="text-align: left">Method</th><th style="text-align: left">Reference</th><th style="text-align: left">Status</th></tr></thead>
            <tbody>
            @forelse ($payouts as $p)
                <tr>
                    <td>{{ ($p->paid_at ?? $p->created_at)?->format('M j, Y') }}</td>
                    <td style="text-align: right; font-weight: 600">{{ $m($p->amount) }}</td>
                    <td>{{ AffiliatePayout::METHODS[$p->method] ?? $p->method }}{{ $p->account_no ? ' · '.$p->account_no : '' }}</td>
                    <td>{{ $p->reference ?: '—' }}</td>
                    <td>{!! \App\Filament\Support\Ui::pill(AffiliatePayout::STATUSES[$p->status] ?? $p->status, $tone[$p->status] ?? 'gray') !!}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="color: #6b7280">No payouts yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
