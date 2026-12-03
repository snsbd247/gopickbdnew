<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $slip ? 'Packing slip' : 'Invoice' }} {{ $orders->count() === 1 ? $orders->first()->order_no : '('.$orders->count().')' }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Hind Siliguri', sans-serif; color: #2A1A22; font-size: 14px; background: #f3f3f3; }
        /* A4 (মালিকের নির্দেশ) — প্রতিটা অর্ডার আলাদা A4 পাতায় */
        .sheet { width: 210mm; min-height: 297mm; margin: 10mm auto; padding: 14mm 15mm; background: #fff; page-break-after: always; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
        .sheet:last-child { page-break-after: auto; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid {{ \App\Services\Theme\ThemeColors::brand() }}; padding-bottom: 8px; }
        .top img { height: 68px; }
        .muted { color: #6E5A64; }
        h1 { margin: 0; font-size: 26px; color: {{ \App\Services\Theme\ThemeColors::brand() }}; letter-spacing: 1px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 12px 0; }
        .box { border: 1px solid #EFE2E8; border-radius: 8px; padding: 8px 10px; }
        .box b { display: block; margin-bottom: 2px; color: {{ \App\Services\Theme\ThemeColors::brand() }}; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th { background: #FCEEF3; text-align: left; padding: 8px 10px; font-size: 13px; }
        td { border-bottom: 1px solid #EFE2E8; padding: 8px 10px; vertical-align: top; }
        .r { text-align: right; }
        .totals { width: 75mm; margin-left: auto; margin-top: 8px; }
        .totals td { border: 0; padding: 3px 8px; }
        .grand td { font-size: 16px; font-weight: 700; color: {{ \App\Services\Theme\ThemeColors::brand() }}; border-top: 2px solid {{ \App\Services\Theme\ThemeColors::brand() }}; }
        .cod { margin-top: 10px; padding: 8px 10px; background: #FCEEF3; border-radius: 8px; font-size: 15px; font-weight: 700; text-align: center; }
        .foot { margin-top: 14px; text-align: center; font-size: 11px; }
        .no-print { text-align: center; margin: 12px; }
        .no-print button { background: {{ \App\Services\Theme\ThemeColors::brand() }}; color: #fff; border: 0; border-radius: 999px; padding: 10px 24px; font: inherit; font-weight: 600; cursor: pointer; }
        @page { size: A4 portrait; margin: 12mm; }
        @media print { body { background: #fff; } .sheet { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; } .no-print { display: none; } }
    </style>
</head>
<body>
<div class="no-print"><button type="button" onclick="window.print()">Print</button></div>

@foreach ($orders as $o)
    <section class="sheet">
        <div class="top">
            <div>
                @if (! empty($site['logo']))<img src="{{ $site['logo'] }}" alt="{{ $site['name'] }}">@else<div style="font-size: 24px; font-weight: 800">{{ $site['name'] }}</div>@endif
                <div class="muted">{{ $site['address'] }}</div>
                <div class="muted">{{ $site['phone'] }} @if($site['email']) · {{ $site['email'] }} @endif</div>
            </div>
            <div style="text-align:right">
                <h1>{{ $slip ? 'PACKING SLIP' : 'INVOICE' }}</h1>
                <div><strong>{{ $o->order_no }}</strong></div>
                <div class="muted">{{ $o->created_at->format('d M Y, h:i A') }}</div>
            </div>
        </div>

        <div class="grid">
            <div class="box">
                <b>Deliver to</b>
                <strong>{{ $o->name }}</strong> · {{ $o->phone }}<br>
                {{ $o->address }}<br>
                @if($o->area || $o->upazila || $o->district)<span>{{ collect([$o->area, $o->upazila, $o->district])->filter()->implode(', ') }}</span><br>@endif
                <span class="muted">{{ $o->deliveryZone?->getTranslation('name', 'en') }}</span>
            </div>
            <div class="box">
                <b>Order</b>
                Payment: <strong>{{ strtoupper($o->payment_method) }}</strong> ({{ $o->payment_status }})<br>
                Status: {{ \App\Models\Order::STATUSES[$o->status] ?? $o->status }}<br>
                @if($o->customer_note)<span class="muted">Note: {{ $o->customer_note }}</span>@endif
            </div>
        </div>

        <table>
            <thead><tr><th>#</th><th>Product</th>@unless($slip)<th class="r">Price</th>@endunless<th class="r">Qty</th>@unless($slip)<th class="r">Total</th>@endunless</tr></thead>
            <tbody>
            @foreach ($o->items as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product_name }}@if($item->variant_label) <span class="muted">({{ $item->variant_label }})</span>@endif
                        @if($item->sku)<div class="muted" style="font-size:11px">SKU: {{ $item->sku }}</div>@endif</td>
                    @unless($slip)<td class="r">৳{{ number_format((float) $item->unit_price) }}</td>@endunless
                    <td class="r">{{ $item->qtyLabel() }}</td>
                    @unless($slip)<td class="r">৳{{ number_format((float) $item->line_total) }}</td>@endunless
                </tr>
            @endforeach
            </tbody>
        </table>

        @unless($slip)
        <table class="totals">
            <tr><td>Subtotal</td><td class="r">৳{{ number_format((float) $o->subtotal) }}</td></tr>
            @if((float) $o->vat_amount > 0)<tr><td>VAT</td><td class="r">৳{{ number_format((float) $o->vat_amount, 2) }}</td></tr>@endif
            @if((float) $o->discount > 0)<tr><td>Discount @if($o->coupon_code)({{ $o->coupon_code }})@endif</td><td class="r">−৳{{ number_format((float) $o->discount) }}</td></tr>@endif
            <tr><td>Delivery</td><td class="r">৳{{ number_format((float) $o->delivery_charge) }}</td></tr>
            @if((float) $o->advance_paid > 0)<tr><td>Paid in advance</td><td class="r">−৳{{ number_format((float) $o->advance_paid) }}</td></tr>@endif
            <tr class="grand"><td>Total</td><td class="r">৳{{ number_format((float) $o->total) }}</td></tr>
        </table>

        @endunless
        <div class="cod">Collect on delivery: ৳{{ number_format((float) $o->cod_amount) }}</div>
        <div class="foot muted">{{ $site['tagline'] }} — Thank you for shopping with {{ $site['name'] }}!</div>
        @include('print.powered')
    </section>
@endforeach

@if(request()->boolean('autoprint', true))
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
@endif
</body>
</html>
