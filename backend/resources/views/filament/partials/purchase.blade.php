@php($money = fn ($v) => \App\Filament\Support\Ui::money($v))
<dl class="nr-od-dl">
    <div><dt>Supplier</dt><dd>{{ $p->supplier?->name }} @if ($p->supplier?->phone)· {{ $p->supplier->phone }}@endif</dd></div>
    <div><dt>Date</dt><dd>{{ $p->purchase_date?->format('M j, Y') }}</dd></div>
    <div><dt>Status</dt><dd>{{ \App\Models\Purchase::STATUSES[$p->status] ?? $p->status }} @if ($p->received_at)· received {{ $p->received_at->format('M j, Y') }}@endif</dd></div>
</dl>
<table class="nr-table" style="margin-top:.8rem">
    <thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Unit cost</th><th class="r">Total</th></tr></thead>
    <tbody>
        @foreach ($p->items as $i)
            <tr><td class="nr-bn">{{ $i->description }}</td><td class="r">{{ $i->qty }}</td><td class="r">{{ $money($i->unit_cost) }}</td><td class="r">{{ $money($i->line_total) }}</td></tr>
        @endforeach
    </tbody>
</table>
<dl class="nr-od-dl" style="margin-top:.6rem">
    <div><dt>Other cost</dt><dd>{{ $money($p->other_cost) }}</dd></div>
    @if ((float) $p->discount > 0)<div><dt>Discount</dt><dd>− {{ $money($p->discount) }}</dd></div>@endif
    <div><dt>Total</dt><dd><b>{{ $money($p->total) }}</b></dd></div>
    <div><dt>Paid</dt><dd>{{ $money($p->paid) }}</dd></div>
    <div><dt>Due</dt><dd><b class="nr-due">{{ $money($p->due()) }}</b></dd></div>
    @if ($p->note)<div><dt>Note</dt><dd class="nr-bn">{{ $p->note }}</dd></div>@endif
</dl>
