@php
    use App\Filament\Support\Ui;
    use App\Models\WarrantyClaim;
@endphp
<div class="nr-sn-hist">
    <div class="nr-sn-top">
        <div><span>Product</span><b>{{ $c->product?->name ?? '—' }}</b></div>
        @if ($c->serial)<div><span>Serial</span><b class="nr-mono">{{ $c->serial->serial }}</b></div>@endif
        <div><span>Customer</span><b>{{ $c->name }}</b> · {{ $c->phone }}</div>
        @if ($c->order)<div><span>Invoice</span><a href="{{ App\Filament\Resources\OrderResource::getUrl('view', ['record' => $c->order_id]) }}"><b>{{ $c->order->order_no }}</b></a></div>@endif
        <div><span>Status</span>{!! Ui::pill(WarrantyClaim::STATUSES[$c->status] ?? $c->status, WarrantyClaim::TONES[$c->status] ?? 'gray')->toHtml() !!}</div>
        <div><span>Warranty</span>{!! Ui::pill($c->in_warranty ? 'In warranty' : 'Out of warranty', $c->in_warranty ? 'green' : 'red')->toHtml() !!}</div>
        @if ($c->supplier)<div><span>Supplier</span><b>{{ $c->supplier->name }}</b>@if ($c->sent_to_supplier_at) · sent {{ $c->sent_to_supplier_at->format('j M') }}@endif @if ($c->back_from_supplier_at) · back {{ $c->back_from_supplier_at->format('j M') }}@endif</div>@endif
        @if ($c->resolution)<div><span>Result</span><b>{{ WarrantyClaim::RESOLUTIONS[$c->resolution] ?? $c->resolution }}</b>@if ($c->replacement) — new S/N {{ $c->replacement->serial }}@endif</div>@endif
        @if ((float) $c->charge > 0)<div><span>Charge</span><b>{{ Ui::money((float) $c->charge) }}</b> {{ $c->charge_paid ? '(paid by '.$c->charge_method.')' : '(not paid yet)' }}</div>@endif
    </div>
    <p class="nr-sn-h">Problem</p>
    <p style="white-space: pre-line">{{ $c->problem }}</p>
    @if ($c->photos)
        <div class="nr-sn-photos">@foreach ($c->photos as $ph)<a href="{{ Storage::disk('public')->url($ph) }}" target="_blank"><img src="{{ Storage::disk('public')->url($ph) }}" alt=""></a>@endforeach</div>
    @endif
    @if ($c->staff_note)
        <p class="nr-sn-h">Updates</p>
        <p style="white-space: pre-line" class="nr-empty">{{ $c->staff_note }}</p>
    @endif
</div>
