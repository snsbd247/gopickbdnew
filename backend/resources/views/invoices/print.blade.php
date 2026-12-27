<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $slip ? 'Packing slip' : 'Invoice' }} {{ $orders->count() === 1 ? $orders->first()->order_no : '('.$orders->count().')' }}</title>
    <link href="https://fonts.googleapis.com/css2?family=Hind+Siliguri:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'Hind Siliguri', sans-serif; color: #2A1A22; font-size: 14px; background: #f3f3f3; }
        /* হালকা রং দোকানের থিম থেকে (আগে গোলাপি hardcode ছিল) — A4 (মালিকের নির্দেশ) — প্রতিটা অর্ডার আলাদা A4 পাতায় */
        .sheet { width: 210mm; min-height: 297mm; margin: 10mm auto; padding: 14mm 15mm; background: #fff; page-break-after: always; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
        .sheet:last-child { page-break-after: auto; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid {{ \App\Services\Theme\ThemeColors::brand() }}; padding-bottom: 8px; }
        .top img { height: 68px; }
        .muted { color: #6E5A64; }
        h1 { margin: 0; font-size: 26px; color: {{ \App\Services\Theme\ThemeColors::brand() }}; letter-spacing: 1px; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin: 12px 0; }
        .box { border: 1px solid color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 16%, #fff); border-radius: 8px; padding: 8px 10px; }
        .box b { display: block; margin-bottom: 2px; color: {{ \App\Services\Theme\ThemeColors::brand() }}; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; }
        th { background: color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 9%, #fff); text-align: left; padding: 8px 10px; font-size: 13px; }
        td { border-bottom: 1px solid color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 16%, #fff); padding: 8px 10px; vertical-align: top; }
        .r { text-align: right; }
        .totals { width: 75mm; margin-left: auto; margin-top: 8px; }
        .totals td { border: 0; padding: 3px 8px; }
        .grand td { font-size: 16px; font-weight: 700; color: {{ \App\Services\Theme\ThemeColors::brand() }}; border-top: 2px solid {{ \App\Services\Theme\ThemeColors::brand() }}; }
        .cod { margin-top: 10px; padding: 8px 10px; background: color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 9%, #fff); border-radius: 8px; font-size: 15px; font-weight: 700; text-align: center; }
        .foot { margin-top: 14px; text-align: center; font-size: 11px; }
        .no-print { text-align: center; margin: 12px; }
        .no-print button { background: {{ \App\Services\Theme\ThemeColors::brand() }}; color: #fff; border: 0; border-radius: 999px; padding: 10px 24px; font: inherit; font-weight: 600; cursor: pointer; }
        @page { size: A4 portrait; margin: 12mm; }
        @media print { body { background: #fff; } .sheet { width: auto; min-height: auto; margin: 0; padding: 0; box-shadow: none; } .no-print { display: none; } }
    </style>
</head>
<body>
@php
    // ৳93.75 থাকলে পয়সাসহ, পূর্ণ টাকা হলে আগের মতো (POS-এ পয়সা থাকে)
    $m = fn ($v) => number_format((float) $v, fmod((float) $v, 1) == 0.0 ? 0 : 2);
@endphp
@unless (request()->boolean('auto') && ! request()->boolean('popup'))
<div class="no-print"><button type="button" onclick="window.print()">Print</button></div>
@endunless

@foreach ($orders as $o)
    @php
        // POS বিক্রি (মালিকের অনুরোধ 2026-12-04): A4 ইনভয়েসেও প্রিন্ট — ঠিকানা/ডেলিভারি/COD নয়, পেমেন্টের হিসাব
        $pos = $o->source === \App\Models\Order::SOURCE_POS;
        $walkIn = $pos && $o->phone === \App\Services\Pos\PosService::WALK_IN_PHONE;
    @endphp
    <section class="sheet">
        <div class="top">
            <div>
                @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandStyle' => 'font-size: 24px; font-weight: 800'])
                <div class="muted">{{ $site['address'] }}</div>
                <div class="muted">{{ $site['phone'] }} @if($site['email']) · {{ $site['email'] }} @endif</div>
                @if ($lic = app(\App\Services\Pharmacy\Pharmacy::class)->licence())<div class="muted">Drug licence: {{ $lic }}</div>@endif
            </div>
            <div style="text-align:right">
                <h1>{{ $slip ? 'PACKING SLIP' : 'INVOICE' }}</h1>
                <div><strong>{{ $o->order_no }}</strong></div>
                <div class="muted">{{ $o->created_at->format('d M Y, h:i A') }}</div>
            </div>
        </div>

        <div class="grid">
            @if ($pos)
            <div class="box">
                <b>Customer</b>
                @if ($walkIn)<strong>Walk-in customer</strong>@else<strong>{{ $o->name }}</strong> · {{ $o->phone }}@endif
            </div>
            <div class="box">
                <b>Sale</b>
                Counter: {{ $o->posSession?->terminal?->name ?? '—' }}<br>
                Cashier: {{ $o->creator?->name ?? '—' }}<br>
                @if($o->customer_note)<span class="muted">Note: {{ $o->customer_note }}</span>@endif
            </div>
            @else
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
            @endif
        </div>

        <table>
            <thead><tr><th>#</th><th>Product</th>@unless($slip)<th class="r">Price</th>@endunless<th class="r">Qty</th>@unless($slip)<th class="r">Total</th>@endunless</tr></thead>
            <tbody>
            {{-- প্যাকিং স্লিপ: র‍্যাকের ক্রমে, সাথে তাক (মডিউল locations) --}}
            @php([$lines, $places] = $slip && \App\Services\Inventory\Locations::on() ? app(\App\Services\Inventory\Locations::class)->pickOrder($o->items, $o->warehouse_id) : [$o->items, []])
            @php($rxLines = \App\Services\Pharmacy\Pharmacy::receiptLines($lines))
            @foreach ($lines as $i => $item)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $item->product_name }}@if($item->variant_label) <span class="muted">({{ $item->variant_label }})</span>@endif
                        @if($item->sku)<div class="muted" style="font-size:11px">SKU: {{ $item->sku }}</div>@endif
                        @if (! empty($rxLines[$item->id]))<div class="muted" style="font-size:11px">{{ $rxLines[$item->id] }}</div>@endif
                        @if (! empty($places[$item->id]))<div style="font-size:13px"><b>Shelf: {{ $places[$item->id] }}</b></div>@endif
                        @foreach (\App\Services\Serial\Serials::invoiceLines($item, $o) as $wl)<div style="font-size:11px">{{ $wl }}</div>@endforeach</td>
                    @unless($slip)<td class="r">৳{{ $m($item->unit_price) }}</td>@endunless
                    <td class="r">{{ $item->qtyLabel() }}</td>
                    @unless($slip)<td class="r">৳{{ $m($item->line_total) }}</td>@endunless
                </tr>
            @endforeach
            </tbody>
        </table>

        @unless($slip)
        <table class="totals">
            <tr><td>Subtotal</td><td class="r">৳{{ $m($o->subtotal) }}</td></tr>
            @if((float) $o->vat_amount > 0)<tr><td>VAT</td><td class="r">৳{{ number_format((float) $o->vat_amount, 2) }}</td></tr>@endif
            @if((float) $o->discount > 0)<tr><td>{{ (float) $o->member_discount > 0 ? 'Discount (with member discount)' : 'Discount' }} @if($o->coupon_code)({{ $o->coupon_code }})@endif</td><td class="r">−৳{{ $m($o->discount) }}</td></tr>@endif
            @unless ($pos)<tr><td>Delivery</td><td class="r">৳{{ number_format((float) $o->delivery_charge) }}</td></tr>@endunless
            @if((float) $o->advance_paid > 0)<tr><td>Paid in advance</td><td class="r">−৳{{ number_format((float) $o->advance_paid) }}</td></tr>@endif
            <tr class="grand"><td>Total</td><td class="r">৳{{ $m($o->total) }}</td></tr>
            @if ($pos)
                @if ((float) $o->wallet_used > 0)<tr><td>Wallet</td><td class="r">৳{{ $m($o->wallet_used) }}</td></tr>@endif
                @foreach ($o->orderPayments->where('is_due_collection', false)->where('method', '!=', 'wallet') as $p)
                    <tr><td>Paid · {{ \App\Models\OrderPayment::METHODS[$p->method] ?? $p->method }}{{ $p->reference ? ' ('.$p->reference.')' : '' }}</td><td class="r">৳{{ $m($p->amount) }}</td></tr>
                    @if ($p->tendered !== null)
                        <tr><td class="muted">Cash given / change</td><td class="r muted">৳{{ $m($p->tendered) }} / ৳{{ $m($p->change()) }}</td></tr>
                    @endif
                @endforeach
            @endif
        </table>

        @endunless
        @if ($pos)
            @if (($due = $o->posDue()) > 0)<div class="cod">Due: ৳{{ $m($due) }}</div>@else<div class="cod">Paid in full</div>@endif
        @else
        <div class="cod">Collect on delivery: ৳{{ number_format((float) $o->cod_amount) }}</div>
        @endif
        <div class="foot muted">{{ $site['tagline'] }} — Thank you for shopping with {{ $site['name'] }}!</div>
        @include('print.powered')
    </section>
@endforeach

@if(request()->boolean('autoprint', true))
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
@endif
@if(request()->boolean('popup'))
<script>window.addEventListener('afterprint', () => setTimeout(() => window.close(), 300));</script>
@endif
</body>
</html>
