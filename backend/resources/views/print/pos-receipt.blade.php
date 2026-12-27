@php
    $m = fn ($v) => number_format((float) $v, 2);
    $w = $shop['paper'];
    // থার্মাল প্রিন্টার কাগজের মাঝের অংশেই ছাপে: ৮০mm → ৭২mm (৫৭৬ ডট), ৫৮mm → ৪৮mm (৩৮৪ ডট) @ 203dpi
    $pw = $w === 58 ? 48 : 72;
    $copies = $copies ?? 1;
    $auto = $auto ?? false;
@endphp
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
        html, body { width: {{ $w }}mm; }
        .r { width: {{ $pw }}mm; margin: 0 auto; padding: 2mm 0 4mm; font-size: {{ $w === 58 ? 11 : 13 }}px; line-height: 1.3; }
        .r + .r { page-break-before: always; break-before: page; }
        .bc svg { width: {{ $w === 58 ? 46 : 52 }}mm; height: 10mm; display: block; margin: 4px auto 1px; }
        .bc small { font-family: monospace; letter-spacing: 1px; font-size: .9em; }
        .c { text-align: center; }
        h1 { font-size: {{ $w === 58 ? 15 : 17 }}px; margin: 2px 0; }
        img.logo { display: block; margin: 0 auto 2px; max-height: 14mm; max-width: 40mm; filter: grayscale(1) contrast(1.4); }
        hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; vertical-align: top; }
        td.n { text-align: right; white-space: nowrap; padding-left: 4px; }
        tr.t td { font-size: 1.25em; font-weight: 700; border-top: 1px solid #000; padding-top: 3px; }
        .muted { color: #000; font-size: .92em; }
        .noprint { margin: 10px; text-align: center; }
        .noprint button { padding: 8px 16px; font-size: 14px; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
@for ($copy = 1; $copy <= $copies; $copy++)
<div class="r">
    <div class="c">
        @include('print.brand', ['name' => $shop['name'], 'logo' => $shop['logo'], 'brandImgClass' => 'logo', 'brandTag' => 'h1'])
        @if ($shop['address'])<div class="muted">{{ $shop['address'] }}</div>@endif
        @if ($shop['phone'])<div class="muted">{{ $shop['phone'] }}</div>@endif
        @if ($lic = app(\App\Services\Pharmacy\Pharmacy::class)->licence())<div class="muted">Drug licence: {{ $lic }}</div>@endif
    </div>
    <hr>
    <table>
        <tr><td>Bill</td><td class="n"><b>{{ $o->order_no }}</b></td></tr>
        <tr><td>Date</td><td class="n">{{ $o->created_at->format('d M Y, h:i A') }}</td></tr>
        @if ($o->posSession)
        <tr><td>Counter</td><td class="n">{{ $o->posSession?->terminal?->name }} · {{ $o->creator?->name }}</td></tr>
        @else
        <tr><td>Sold by</td><td class="n">{{ $o->creator?->name }}</td></tr>
        @endif
        @unless ($walkIn)<tr><td>Customer</td><td class="n">{{ $o->name }} · {{ $o->phone }}</td></tr>@endunless
    </table>
    <hr>
    @php
        $rxLines = \App\Services\Pharmacy\Pharmacy::receiptLines($o->items);
    @endphp
    <table>
        @foreach ($o->items as $i)
            <tr><td colspan="2">{{ $i->product_name }}@if ($i->variant_label) ({{ $i->variant_label }})@endif</td></tr>
            @foreach (\App\Services\Serial\Serials::invoiceLines($i, $o) as $wl)<tr><td colspan="2" class="muted">&nbsp; {{ $wl }}</td></tr>@endforeach
            @if (! empty($rxLines[$i->id]))<tr><td colspan="2" class="muted">&nbsp; {{ $rxLines[$i->id] }}</td></tr>@endif
            <tr><td class="muted">&nbsp; {{ $i->qtyLabel() }} × {{ $m($i->unit_price) }}{{ $i->unit ? "/".$i->unit : "" }}</td><td class="n">{{ $m($i->line_total) }}</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Subtotal</td><td class="n">{{ $m($o->subtotal) }}</td></tr>
        @if ((float) $o->discount > 0)<tr><td>{{ (float) $o->member_discount > 0 ? ((float) $o->member_discount >= (float) $o->discount - 0.009 ? 'Member discount' : 'Discount (with member discount)') : 'Discount' }}{{ $o->coupon_code ? ' ('.$o->coupon_code.')' : '' }}</td><td class="n">-{{ $m($o->discount) }}</td></tr>@endif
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
    <div class="c bc">
        {{-- বিল নম্বরের বারকোড: ফেরত/আবার প্রিন্টে স্ক্যান করলে অর্ডার খোলে --}}
        {!! $barcode !!}
        <small>{{ $o->order_no }}</small>
        @if ($shop['footer'])<div style="margin-top: 4px">{{ $shop['footer'] }}</div>@endif
        @include('print.powered', ['size' => '10px', 'gap' => '6px'])
    </div>
</div>
@endfor
@php $popup = request()->boolean('popup'); @endphp
@unless ($auto && ! $popup)
<div class="noprint"><button onclick="window.print()">🖨 Print</button> <button onclick="window.close()">Close</button></div>
@endunless
{{-- লোগো লোড হওয়ার পরে প্রিন্ট; ?auto=1 হলে POS স্ক্রিনের লুকানো ফ্রেম থেকে চলে --}}
<script>window.addEventListener('load', () => setTimeout(() => window.print(), {{ $auto ? 100 : 250 }}));</script>
@if ($popup)
{{-- ট্যাব/মোবাইলে নতুন ট্যাবে খোলা: প্রিন্ট শেষে ট্যাব বন্ধ, POS-এ ফেরত --}}
<script>window.addEventListener('afterprint', () => setTimeout(() => window.close(), 300));</script>
@endif
</body>
</html>
