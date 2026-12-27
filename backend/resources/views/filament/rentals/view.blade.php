@php
    use App\Filament\Resources\SaleResource;
    use App\Filament\Support\Ui;
    use App\Models\OrderPayment;
    use App\Models\Rental;
    $r = $this->record->loadMissing('customer', 'lines', 'order', 'extraOrder');
    $billUrl = fn ($o) => SaleResource::canAccess() ? SaleResource::getUrl('view', ['record' => $o]) : null;
@endphp
<x-filament-panels::page>
    @if ($r->isLate())<div class="nr-gr-alert rejected">These items should be back on {{ $r->ends_at->format('j M Y, g:i A') }}.</div>@endif
    <div class="nr-tk-grid">
        <div style="min-width:0;display:grid;gap:1.2rem">
            <div class="nr-rd-stats">
                <div class="nr-card"><span>Rent, {{ $r->length() }}</span><b>{{ Ui::money($r->amount) }}</b></div>
                <div class="nr-card"><span>Late and damage</span><b>{{ Ui::money($r->extraOrder?->total ?? 0) }}</b></div>
                <div class="nr-card"><span>Due</span><b>{{ Ui::money($r->due()) }}</b></div>
                <div class="nr-card"><span>{{ $r->deposit_back === null ? 'Deposit held' : 'Deposit given back' }}</span><b>{{ Ui::money($r->deposit_back ?? $r->deposit_paid) }}</b></div>
            </div>
            <div class="nr-card" style="min-width:0">
                <h3 class="nr-ap-h">Items</h3>
                <table class="nr-table nr-cm-table" style="width:100%">
                    <thead><tr><th>Item</th><th class="r">Quantity</th><th class="r">{{ $r->unit === 'hour' ? 'An hour' : 'A day' }}</th><th class="r">Rent</th></tr></thead>
                    <tbody>@foreach ($r->lines as $l)<tr><td><b>{{ $l->name }}</b></td><td class="r" data-l="Quantity"><span>{{ $l->qty }}</span></td><td class="r" data-l="{{ $r->unit === 'hour' ? 'An hour' : 'A day' }}"><span>{{ Ui::money($l->price) }}</span></td><td class="r" data-l="Rent"><span>{{ Ui::money($l->qty * $l->price * $r->units) }}</span></td></tr>@endforeach</tbody>
                </table>
                @if ($r->discount > 0)<p class="nr-empty" style="margin-top:10px">Discount {{ Ui::money($r->discount) }}</p>@endif
            </div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Rental</h3><div>{!! ($r->isLate() ? Ui::pill('Late', 'red') : Ui::pill(...Rental::STATES[$r->status]))->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Customer</dt><dd>{{ $r->customer->name }}<br><a href="tel:{{ $r->customer->phone }}">{{ $r->customer->phone }}</a></dd>
                    <dt>From</dt><dd>{{ $r->starts_at->format('j M Y, g:i A') }}</dd>
                    <dt>Comes back</dt><dd>{{ $r->ends_at->format('j M Y, g:i A') }}</dd>
                    @if ($r->out_at)<dt>Given</dt><dd>{{ $r->out_at->format('j M Y, g:i A') }}</dd>@endif
                    @if ($r->returned_at)<dt>Returned</dt><dd>{{ $r->returned_at->format('j M Y, g:i A') }}</dd>@endif
                    <dt>Deposit</dt><dd>{{ $r->deposit_paid > 0 ? Ui::money($r->deposit_paid).' by '.(OrderPayment::METHODS[$r->deposit_method] ?? $r->deposit_method) : ($r->deposit > 0 ? Ui::money($r->deposit).', not taken yet' : 'None') }}</dd>
                    @foreach (['Rent bill' => $r->order, 'Extra bill' => $r->extraOrder] as $k => $o)
                        @if ($o)<dt>{{ $k }}</dt><dd>@if ($u = $billUrl($o))<a href="{{ $u }}">{{ $o->order_no }}</a>@else{{ $o->order_no }}@endif · {{ Ui::money($o->total) }}</dd>@endif
                    @endforeach
                </dl>
            </div>
            @if ($r->note)<div class="nr-card"><h3 class="nr-ap-h">Note</h3><p style="white-space:pre-line">{{ $r->note }}</p></div>@endif
        </aside>
    </div>
</x-filament-panels::page>
