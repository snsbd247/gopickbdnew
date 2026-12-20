@php
    use App\Filament\Support\Ui;
    use App\Models\ProductSerial;
    use App\Models\SerialEvent;
    [$wl, $wt] = $s->warrantyState();
@endphp
<div class="nr-sn-hist">
    <div class="nr-sn-top">
        <div><span>Product</span><b>{{ $s->label() }}</b></div>
        <div><span>Status</span>{!! Ui::pill(ProductSerial::STATUSES[$s->status] ?? $s->status, ProductSerial::TONES[$s->status] ?? 'gray')->toHtml() !!}</div>
        <div><span>Warranty</span>{!! Ui::pill($wl, $wt)->toHtml() !!}</div>
        <div><span>Warehouse</span><b>{{ $s->warehouse?->name ?? '—' }}</b></div>
        @if ($s->purchase)<div><span>Bought</span><b>{{ $s->purchase->purchase_no }}</b> · {{ $s->supplier?->name }}</div>@endif
        @if ($s->supplier_warranty_until)<div><span>Supplier warranty</span><b>{{ $s->supplier_warranty_until->format('j M Y') }}</b></div>@endif
        @if ($s->order)<div><span>Sold</span><a href="{{ App\Filament\Resources\OrderResource::getUrl('view', ['record' => $s->order_id]) }}"><b>{{ $s->order->order_no }}</b></a> · {{ $s->order->name }} · {{ $s->order->phone }}</div>@endif
    </div>
    @if ($s->claims->isNotEmpty())
        <p class="nr-sn-h">Warranty claims</p>
        <ul class="nr-sn-list">
            @foreach ($s->claims as $c)
                <li><b>{{ $c->claim_no }}</b> · {{ $c->created_at->format('j M Y') }} · {!! Ui::pill(App\Models\WarrantyClaim::STATUSES[$c->status] ?? $c->status, App\Models\WarrantyClaim::TONES[$c->status] ?? 'gray')->toHtml() !!} — {{ Str::limit($c->problem, 80) }}</li>
            @endforeach
        </ul>
    @endif
    <p class="nr-sn-h">History</p>
    <ul class="nr-sn-list">
        @forelse ($s->events as $e)
            <li><span class="t">{{ $e->created_at->format('j M Y, g:i A') }}</span> <b>{{ SerialEvent::EVENTS[$e->event] ?? $e->event }}</b>@if ($e->note) — {{ $e->note }}@endif @if ($e->user)<span class="nr-empty">· {{ $e->user->name }}</span>@endif</li>
        @empty
            <li class="nr-empty">No history yet.</li>
        @endforelse
    </ul>
</div>
