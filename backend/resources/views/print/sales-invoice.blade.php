{{-- Sales-এর A4 ইনভয়েস (মডিউল store_sales, v1.35.0) — দোকানের পরিচয়, Bill to, পণ্য + সিরিয়াল/ওয়ারেন্টি, পরিশোধ/বাকি, কথায়, সই --}}
@php($brand = \App\Services\Theme\ThemeColors::brand())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $o->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,600,700|inter:400,600,700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 12mm; }
        * { box-sizing: border-box; }
        body { font-family: Inter, 'Hind Siliguri', sans-serif; color: #1F1720; font-size: 12.5px; margin: 0; }
        .doc { max-width: 190mm; margin: 0 auto; padding: 8px; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; border-bottom: 3px solid {{ $brand }}; padding-bottom: 10px; }
        .top img { max-height: 58px; max-width: 220px; }
        .muted { color: #6B5E66; }
        h1 { margin: 0 0 4px; color: {{ $brand }}; font-size: 24px; letter-spacing: .08em; }
        .grid { display: grid; grid-template-columns: 1.3fr 1fr; gap: 12px; margin: 14px 0; }
        .box { border: 1px solid color-mix(in srgb, {{ $brand }} 20%, #fff); border-radius: 8px; padding: 10px 12px; }
        .lbl { display: block; font-size: 10.5px; text-transform: uppercase; letter-spacing: .06em; color: #8A7480; margin-bottom: 4px; font-weight: 600; }
        .bn { font-family: 'Hind Siliguri', Inter, sans-serif; }
        table.items { width: 100%; border-collapse: collapse; }
        .items th { background: color-mix(in srgb, {{ $brand }} 10%, #fff); text-align: left; padding: 7px 8px; font-weight: 600; font-size: 11.5px; }
        .items td { padding: 7px 8px; border-bottom: 1px solid color-mix(in srgb, {{ $brand }} 12%, #fff); vertical-align: top; }
        .r { text-align: right; } .c { text-align: center; }
        .sn { font-size: 11px; color: #4b4450; margin-top: 3px; }
        .bottom { display: grid; grid-template-columns: 1fr 72mm; gap: 14px; margin-top: 10px; }
        .totals { width: 100%; border-collapse: collapse; }
        .totals td { padding: 4px 8px; }
        .totals .grand td { font-weight: 700; font-size: 15px; border-top: 2px solid {{ $brand }}; padding-top: 6px; }
        .totals .due td { font-weight: 700; color: #B3261E; }
        .paid-stamp { display: inline-block; border: 2px solid #14663A; color: #14663A; border-radius: 6px; padding: 2px 10px; font-weight: 700; letter-spacing: .1em; transform: rotate(-4deg); }
        .sign { display: flex; gap: 40px; margin-top: 64px; }
        .sign div { flex: 1; border-top: 1px solid #1F1720; text-align: center; padding-top: 4px; font-size: 11.5px; }
        .foot { margin-top: 18px; text-align: center; font-size: 11px; color: #6B5E66; }
        .bar { text-align: center; margin: 14px 0; }
        .bar button { padding: 8px 22px; border-radius: 999px; border: 0; background: {{ $brand }}; color: #fff; font-weight: 600; cursor: pointer; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Print invoice</button></div>
<div class="doc">
    <div class="top">
        <div>
            @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandStyle' => 'font-size: 24px; font-weight: 800'])
            @if ($site['address'])<div class="muted bn">{{ $site['address'] }}</div>@endif
            <div class="muted">{{ $site['phone'] }} @if ($site['email']) · {{ $site['email'] }} @endif</div>
            @if ($site['bin'])<div class="muted">BIN: {{ $site['bin'] }}</div>@endif
        </div>
        <div style="text-align:right">
            <h1>INVOICE</h1>
            <div><strong>{{ $o->order_no }}</strong></div>
            <div class="muted">{{ $o->created_at->format('d M Y, h:i A') }}</div>
            <div style="margin-top:4px">{!! $barcode !!}</div>
        </div>
    </div>

    <div class="grid">
        <div class="box">
            <span class="lbl">Bill to</span>
            <strong class="bn" style="font-size:14px">{{ $o->name }}</strong>
            <div>{{ $o->phone }}</div>
            @if ($o->email)<div class="muted">{{ $o->email }}</div>@endif
            @if ($o->address && ! str_starts_with($o->address, 'In-store'))<div class="muted bn">{{ $o->address }}</div>@endif
        </div>
        <div class="box">
            <span class="lbl">Details</span>
            <div><span class="muted">Invoice no:</span> {{ $o->order_no }}</div>
            <div><span class="muted">Date:</span> {{ $o->created_at->format('d M Y') }}</div>
            <div><span class="muted">Sold by:</span> {{ $o->creator?->name ?? '—' }}</div>
            <div><span class="muted">Payment:</span>
                @if ($due <= 0) <span class="paid-stamp">PAID</span>
                @elseif ($paid > 0) Partly paid
                @else Due @endif
            </div>
        </div>
    </div>

    <table class="items">
        <thead><tr><th style="width:28px">#</th><th>Item</th><th class="c" style="width:60px">Qty</th><th class="r" style="width:90px">Unit price</th><th class="r" style="width:100px">Amount</th></tr></thead>
        <tbody>
        @foreach ($o->items as $i => $it)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <span class="bn">{{ $it->product_name }}</span>@if ($it->variant_label) <span class="muted">· {{ $it->variant_label }}</span>@endif
                    @if ($it->sku)<div class="muted" style="font-size:11px">SKU {{ $it->sku }}</div>@endif
                    @foreach ($serials[$it->id] ?? [] as $sn)
                        <div class="sn">S/N {{ $sn->serial }}@if ($sn->warranty_until) · Warranty till {{ $sn->warranty_until->format('d M Y') }}@endif</div>
                    @endforeach
                </td>
                <td class="c">{{ \App\Support\Qty::label($it->qty, $it->unit) }}</td>
                <td class="r">৳{{ number_format((float) $it->unit_price, 2) }}</td>
                <td class="r">৳{{ number_format((float) $it->line_total, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="bottom">
        <div>
            <div class="box">
                <span class="lbl">In words</span>
                <div>{{ $words }}</div>
            </div>
            @if ($o->orderPayments->isNotEmpty())
                <div class="box" style="margin-top:10px">
                    <span class="lbl">Payments</span>
                    @foreach ($o->orderPayments as $p)
                        <div>{{ \App\Models\OrderPayment::METHODS[$p->method] ?? $p->method }} — ৳{{ number_format((float) $p->amount, 2) }}
                            @if ($p->reference)<span class="muted">({{ $p->reference }})</span>@endif
                            <span class="muted">· {{ $p->created_at->format('d M Y') }}</span></div>
                    @endforeach
                </div>
            @endif
            @if ($o->customer_note)<div class="box" style="margin-top:10px"><span class="lbl">Note</span><div class="bn">{{ $o->customer_note }}</div></div>@endif
        </div>
        <table class="totals">
            <tr><td>Subtotal</td><td class="r">৳{{ number_format((float) $o->subtotal, 2) }}</td></tr>
            @if ((float) $o->discount > 0)<tr><td>Discount</td><td class="r">−৳{{ number_format((float) $o->discount, 2) }}</td></tr>@endif
            @if ((float) $o->vat_amount > 0)<tr><td>VAT</td><td class="r">৳{{ number_format((float) $o->vat_amount, 2) }}</td></tr>@endif
            <tr class="grand"><td>Total</td><td class="r">৳{{ number_format((float) $o->total, 2) }}</td></tr>
            <tr><td>Paid</td><td class="r">৳{{ number_format($paid, 2) }}</td></tr>
            @if ($due > 0)<tr class="due"><td>Due</td><td class="r">৳{{ number_format($due, 2) }}</td></tr>@endif
        </table>
    </div>

    <div class="sign"><div>Customer's signature</div><div>Authorised signature</div></div>
    <div class="foot bn">{{ $footer ?: 'Thank you for your purchase.' }}</div>
    @include('print.powered')
</div>
</body>
</html>
