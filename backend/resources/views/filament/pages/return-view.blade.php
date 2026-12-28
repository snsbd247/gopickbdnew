@php
    use App\Filament\Support\Ui;
    use App\Models\ReturnItem;
    use App\Models\ReturnRequest;
    $r = $this->record->load(['items', 'order', 'warehouse']);
    $o = $r->order;
    $steps = ['requested' => 'Requested', 'approved' => 'Approved', 'received' => 'Received & checked', 'completed' => 'Refunded'];
    $order = array_keys($steps);
    $at = array_search($r->status, $order, true);
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center">
        {!! Ui::pill(ReturnRequest::STATUSES[$r->status] ?? $r->status, \App\Filament\Resources\ReturnRequestResource::statusTone($r->status))->toHtml() !!}
        {!! Ui::pill($r->type === 'courier_rto' ? 'Courier return (RTO)' : 'Customer return', $r->type === 'courier_rto' ? 'gray' : 'pink')->toHtml() !!}
        @if ($at !== false)
            <span class="nr-empty" style="margin-left: auto">
                @foreach ($steps as $k => $label)
                    <span style="{{ array_search($k, $order, true) <= $at ? 'color:#15803d;font-weight:700' : '' }}">{{ array_search($k, $order, true) <= $at ? '✓' : '○' }} {{ $label }}</span>@if (! $loop->last) &nbsp;→&nbsp; @endif
                @endforeach
            </span>
        @endif
    </div>

    <div class="nr-grid-2">
        <div class="nr-card">
            <div class="nr-card-head"><h3>Order</h3></div>
            <p><a class="nr-od-link" href="{{ \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $o]) }}">{{ $o?->order_no }}</a>
                · {{ \App\Models\Order::STATUSES[$o?->status] ?? $o?->status }}</p>
            <p>{{ $o?->name }} · {{ $o?->phone }}</p>
            <p class="nr-empty">{{ $o?->address }}</p>
            <p>Order total: <b>{{ Ui::money($o?->total) }}</b> · {{ $o?->isCounterSale() ? 'Received' : 'Paid in advance' }}: {{ Ui::money($o?->isCounterSale() ? \App\Services\Returns\ReturnService::receivedFor($this->record) : $o?->advance_paid) }}</p>
        </div>
        <div class="nr-card">
            <div class="nr-card-head"><h3>Reason</h3></div>
            <p><b>{{ ReturnRequest::REASONS[$r->reason] ?? $r->reason }}</b> · via {{ $r->requested_via }} · {{ $r->created_at?->format('M j, Y h:i A') }}</p>
            @if ($r->reason_note)<p>{{ $r->reason_note }}</p>@endif
            @if ($r->photos)
                <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-top: 8px">
                    @foreach ($r->photos as $p)
                        <a href="{{ Storage::disk('public')->url($p) }}" target="_blank" rel="noopener"><img src="{{ Storage::disk('public')->url($p) }}" alt="Return photo" style="height: 90px; border-radius: 8px; object-fit: cover"></a>
                    @endforeach
                </div>
            @endif
            @if ($r->admin_note)<p class="nr-empty">Note: {{ $r->admin_note }}</p>@endif
        </div>
    </div>

    <div class="nr-card">
        <div class="nr-card-head"><h3>Items</h3>@if ($r->warehouse)<span class="nr-empty">Received into {{ $r->warehouse->name }} · {{ $r->received_at?->format('M j, h:i A') }}</span>@endif</div>
        <table class="nr-table" style="width: 100%">
            <thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Value</th><th>Check</th></tr></thead>
            <tbody>
                @foreach ($r->items as $i)
                    <tr>
                        <td>{{ $i->product_name }}</td>
                        <td class="r">{{ $i->qty }}</td>
                        <td class="r">{{ Ui::money($i->unit_price) }}</td>
                        <td class="r">{{ Ui::money($i->qty * (float) $i->unit_price) }}</td>
                        <td>{!! Ui::pill(ReturnItem::CONDITIONS[$i->condition] ?? $i->condition, match ($i->condition) { 'restock' => 'green', 'damaged' => 'red', 'pending' => 'gray', default => 'amber' })->toHtml() !!}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th colspan="3">Total</th><th class="r">{{ Ui::money($r->itemsValue()) }}</th><th></th></tr></tfoot>
        </table>
        @if ($r->status === 'completed')
            <p style="margin-top: 10px"><b>Refund:</b> {{ ReturnRequest::REFUND_METHODS[$r->refund_method] ?? $r->refund_method }} · {{ Ui::money($r->refund_amount) }}
                @if ($r->refund_reference) · {{ $r->refund_reference }}@endif · {{ $r->completed_at?->format('M j, Y') }}</p>
        @endif
    </div>
</x-filament-panels::page>
