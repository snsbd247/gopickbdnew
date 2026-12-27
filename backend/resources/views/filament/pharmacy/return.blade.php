@php
    use App\Filament\Support\Ui;
    use App\Models\CompanyReturn;
    $r = $this->record->loadMissing('supplier', 'warehouse', 'account');
    $lines = $r->lines()->withoutGlobalScopes()->with('product')->orderBy('id')->get();
    $med = \App\Services\Pharmacy\Pharmacy::of($lines->pluck('product_id'));
@endphp
<x-filament-panels::page>
    <div class="nr-tk-grid">
        <div class="nr-card" style="min-width:0">
            <table class="nr-table nr-cm-table" style="width:100%">
                <thead><tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="r">Sent</th><th class="r">At our cost</th></tr></thead>
                <tbody>@foreach ($lines as $d)<tr><td><b>{{ $d->product?->name }}</b><span class="nr-sub-line muted">{{ $med->get($d->product_id)?->line() }}</span></td><td data-l="Batch">{{ $d->batch_no }}</td><td data-l="Expiry">{{ $d->expiry_date?->format('d M Y') }}</td>
                    <td class="r" data-l="Sent">{{ $med->get($d->product_id)?->pack((float) $d->qty) ?? \App\Support\Qty::fmt($d->qty) }}</td><td class="r" data-l="At our cost">{{ Ui::money($d->value()) }}</td></tr>@endforeach</tbody>
            </table>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Return</h3><div>{!! ($r->status === CompanyReturn::SENT ? Ui::pill('Waiting', 'amber') : Ui::pill('Settled', 'green'))->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Sent to</dt><dd>{{ $r->supplier->name }}</dd>
                    <dt>Sent on</dt><dd>{{ $r->sent_on->format('d M Y') }}</dd>
                    <dt>From</dt><dd>{{ $r->warehouse?->name }}</dd>
                    <dt>At our cost</dt><dd>{{ Ui::money($r->value) }}</dd>
                    @if ($r->status === CompanyReturn::SETTLED)
                        <dt>Company gave</dt><dd>{{ Ui::money($r->received) }}<br><span class="muted">{{ CompanyReturn::AS[$r->settled_as] ?? '' }}{{ $r->account ? ' · '.$r->account->name : '' }}</span></dd>
                        <dt>Loss</dt><dd>{{ Ui::money(max(0, $r->value - $r->received)) }}</dd>
                        <dt>On</dt><dd>{{ $r->settled_on?->format('d M Y') }}</dd>
                    @endif
                </dl>
                @if ($r->note)<p class="muted" style="white-space:pre-line">{{ $r->note }}</p>@endif
            </div>
        </aside>
    </div>
</x-filament-panels::page>
