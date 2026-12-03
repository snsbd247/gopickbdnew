@php $m = fn ($v) => number_format((float) $v, 2); $w = $shop['paper']; @endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $o->order_no }}</title>
    <style>
        @page { size: {{ $w }}mm auto; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Hind Siliguri', Arial, sans-serif; color: #000; }
        .r { width: {{ $w }}mm; padding: 3mm {{ $w === 58 ? 2 : 4 }}mm; font-size: {{ $w === 58 ? 11 : 12 }}px; }
        .c { text-align: center; }
        h1 { font-size: {{ $w === 58 ? 15 : 17 }}px; margin: 2px 0; }
        img.logo { max-height: 42px; max-width: 70%; filter: grayscale(1); }
        hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        td.n { text-align: right; white-space: nowrap; padding-left: 4px; }
        tr.t td { font-size: 1.25em; font-weight: 700; border-top: 1px solid #000; padding-top: 3px; }
        .muted { color: #333; font-size: .92em; }
        .noprint { margin: 10px; text-align: center; }
        .noprint button { padding: 8px 16px; font-size: 14px; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
<div class="r">
    <div class="c">
        @if ($shop['logo'])<img class="logo" src="{{ $shop['logo'] }}" alt=""><br>@endif
        <h1>{{ $shop['name'] }}</h1>
        @if ($shop['address'])<div class="muted">{{ $shop['address'] }}</div>@endif
        @if ($shop['phone'])<div class="muted">{{ $shop['phone'] }}</div>@endif
    </div>
    <hr>
    <table>
        <tr><td>Bill</td><td class="n"><b>{{ $o->order_no }}</b></td></tr>
        <tr><td>Date</td><td class="n">{{ $o->created_at->format('d M Y, h:i A') }}</td></tr>
        <tr><td>Counter</td><td class="n">{{ $o->posSession?->terminal?->name }} · {{ $o->creator?->name }}</td></tr>
        @unless ($walkIn)<tr><td>Customer</td><td class="n">{{ $o->name }} · {{ $o->phone }}</td></tr>@endunless
    </table>
    <hr>
    <table>
        @foreach ($o->items as $i)
            <tr><td colspan="2">{{ $i->product_name }}@if ($i->variant_label) ({{ $i->variant_label }})@endif</td></tr>
            <tr><td class="muted">&nbsp; {{ $i->qty }} × {{ $m($i->unit_price) }}</td><td class="n">{{ $m($i->line_total) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Subtotal</td><td class="n">{{ $m($o->subtotal) }}</td></tr>
        @if ((float) $o->discount > 0)<tr><td>Discount{{ $o->coupon_code ? ' ('.$o->coupon_code.')' : '' }}</td><td class="n">-{{ $m($o->discount) }}</td></tr>@endif
        @if ((float) $o->vat_amount > 0)<tr><td>VAT</td><td class="n">{{ $m($o->vat_amount) }}</td></tr>@endif
        <tr class="t"><td>TOTAL ৳</td><td class="n">{{ $m($o->total) }}</td></tr>
        @if ((float) $o->wallet_used > 0)<tr><td>Wallet</td><td class="n">{{ $m($o->wallet_used) }}</td></tr>@endif
        @foreach ($o->orderPayments->where('is_due_collection', false)->where('method', '!=', 'wallet') as $p)
            <tr><td>{{ \App\Models\OrderPayment::METHODS[$p->method] ?? $p->method }}{{ $p->reference ? ' · '.$p->reference : '' }}</td><td class="n">{{ $m($p->amount) }}</td></tr>
            @if ($p->tendered !== null)
                <tr><td class="muted">&nbsp; Cash given</td><td class="n">{{ $m($p->tendered) }}</td></tr>
                <tr><td class="muted">&nbsp; Change</td><td class="n">{{ $m($p->change()) }}</td></tr>
            @endif
        @endforeach
        @if (($due = $o->posDue()) > 0)<tr class="t"><td>DUE ৳</td><td class="n">{{ $m($due) }}</td></tr>@endif
    </table>
    <hr>
    <div class="c">
        <div style="font-family: monospace; letter-spacing: 2px">{{ $o->order_no }}</div>
        @if ($shop['footer'])<div style="margin-top: 4px">{{ $shop['footer'] }}</div>@endif
    </div>
</div>
<div class="noprint"><button onclick="window.print()">🖨 Print</button> <button onclick="window.close()">Close</button></div>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 250));</script>
</body>
</html>
