{{--
    Sales-এর A4 ইনভয়েস (মডিউল store_sales)। মালিকের দেয়া নমুনার ধাঁচে (v1.34.1):
    ওপরে লোগো + দোকানের নাম/ঠিকানা/হটলাইন, বাঁয়ে Invoice/Sold to, ডানে তারিখ/বিক্রেতা/পেমেন্ট, টেবিলে S/N আর ওয়ারেন্টির দিন,
    কথায় টাকা + Grand total, "system generated" লাইন, শর্তের তালিকা, প্রিন্টের তথ্য, নিচে রঙিন পট্টি। সব তথ্য সেটিং থেকে।
--}}
@php($brand = \App\Services\Theme\ThemeColors::brand())
@php($payTerms = $o->sale_type ? (\App\Models\Order::SALE_TYPES[$o->sale_type] ?? $o->sale_type).($o->sale_type === 'cheque' && $due > 0 ? ' (pending)' : '') : ($paid <= 0 ? 'Credit' : ($due > 0 ? 'Partly paid' : 'Cash')))
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Invoice {{ $o->order_no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,600,700|inter:400,600,700,800&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 0; }
        * { box-sizing: border-box; }
        html, body { margin: 0; }
        body { font-family: Inter, 'Hind Siliguri', sans-serif; color: #1F1720; font-size: 12.5px; background: #eee; }
        .page { position: relative; width: 210mm; min-height: 297mm; margin: 0 auto; background: #fff; display: flex; flex-direction: column; overflow: hidden; }
        .in { padding: 10mm 12mm 0; flex: 1; position: relative; z-index: 1; }
        .bn { font-family: 'Hind Siliguri', Inter, sans-serif; }

        .head { display: flex; gap: 18px; align-items: flex-start; }
        .head .logo img { max-height: 62px; max-width: 190px; }
        .head .info { flex: 1; text-align: right; }
        .head .name { font-size: 26px; font-weight: 800; color: {{ $brand }}; letter-spacing: .02em; border-bottom: 2px solid {{ $brand }}; padding-bottom: 3px; margin-bottom: 5px; }
        .head .row { display: flex; justify-content: flex-end; gap: 6px; font-size: 12px; line-height: 1.5; }
        .head .row b { color: {{ $brand }}; white-space: nowrap; }
        .arc { position: absolute; z-index: 0; top: -62mm; left: 22mm; width: 150mm; height: 110mm; border-radius: 50%; border: 14mm solid color-mix(in srgb, {{ $brand }} 7%, #fff); pointer-events: none; }

        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 0 28px; margin: 18px 0 12px; }
        .kv { display: grid; grid-template-columns: 104px 10px 1fr; font-size: 13px; line-height: 1.75; }
        .gap { height: 10px; }

        table.items { width: 100%; border-collapse: collapse; }
        .items th { border: 1.2px solid #1F1720; padding: 6px 7px; font-size: 13px; font-weight: 700; text-align: center; }
        .items td { border: 1.2px solid #1F1720; padding: 5px 7px; vertical-align: middle; }
        .items .pn { font-weight: 700; }
        .items .sn { font-size: 11.5px; margin-top: 4px; }
        .r { text-align: right; } .c { text-align: center; }
        .items tr.sum td { border: 0; }
        .items tr.sum td.box { border: 1.2px solid #1F1720; font-weight: 700; padding: 8px 7px; }
        .words { font-weight: 700; padding: 8px 7px 8px 18px !important; }

        .watermark { position: absolute; z-index: 0; left: 50%; top: 50%; transform: translate(-50%, -50%); opacity: .07; pointer-events: none; text-align: center; }
        .watermark img { width: 120mm; max-height: 70mm; object-fit: contain; }
        .watermark span { font-size: 80px; font-weight: 800; color: {{ $brand }}; white-space: nowrap; }

        .sys { margin-top: 46px; border-top: 3px double #1F1720; border-bottom: 3px double #1F1720; text-align: center; font-weight: 700; font-size: 15px; padding: 3px 0; font-family: Arial, Inter, sans-serif; }
        .terms { display: flex; gap: 16px; margin-top: 14px; font-size: 11.5px; }
        .terms ol { margin: 0; padding: 0; list-style: none; flex: 1; line-height: 1.95; }
        .hours { flex: 0 0 64mm; align-self: flex-start; border: 2px solid #1F1720; text-align: center; font-weight: 700; padding: 6px; line-height: 1.7; }
        .contact { display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; margin-top: 14px; font-size: 12px; border-bottom: 1px solid #1F1720; padding-bottom: 3px; }
        .printed { display: flex; justify-content: space-around; font-size: 12px; margin: 14px 0 6px; font-family: Arial, Inter, sans-serif; }
        .band { background: {{ $brand }}; color: #fff; text-align: center; font-weight: 700; font-size: 18px; padding: 11px 10px; margin-top: 10px; font-family: Arial, Inter, sans-serif; min-height: 42px; }

        .bar { text-align: center; padding: 12px; }
        .bar button { padding: 8px 22px; border-radius: 999px; border: 0; background: {{ $brand }}; color: #fff; font-weight: 600; cursor: pointer; }
        @media print {
            body { background: #fff; }
            .bar { display: none; }
            .page { margin: 0; min-height: 296mm; }
            * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
    </style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Print invoice</button></div>
<div class="page">
    <div class="arc"></div>
    <div class="watermark">
        @if (! empty($site['logo']))<img src="{{ $site['logo'] }}" alt="">@else<span>{{ $site['name'] }}</span>@endif
    </div>

    <div class="in">
        <div class="head">
            @if (! empty($site['logo']))<div class="logo"><img src="{{ $site['logo'] }}" alt="{{ $site['name'] }}"></div>@endif
            <div class="info">
                <div class="name">{{ $site['name'] }}</div>
                @if ($site['address'])<div class="row bn"><b>{{ $service ? 'Head office' : 'Address' }} :</b><span>{{ $site['address'] }}</span></div>@endif
                @if ($service)<div class="row bn"><b>Service center :</b><span>{{ $service }}</span></div>@endif
                @if ($site['phone'])<div class="row"><b>Hot line :</b><span style="color:{{ $brand }}">{{ $site['phone'] }}</span></div>@endif
                @if ($lic = app(\App\Services\Pharmacy\Pharmacy::class)->licence())<div class="row"><b>Drug licence :</b><span>{{ $lic }}</span></div>@endif
                @if ($site['bin'])<div class="row"><b>BIN :</b><span>{{ $site['bin'] }}</span></div>@endif
            </div>
        </div>

        <div class="meta">
            <div>
                <div class="kv"><span>Invoice No</span><span>:</span><b>{{ $o->order_no }}</b></div>
                <div class="gap"></div>
                <div class="kv"><span>Sold To</span><span>:</span><span class="bn">{{ $o->name }}</span></div>
                @if ($o->address && ! str_starts_with($o->address, 'In-store'))
                    <div class="kv"><span>Address</span><span>:</span><span class="bn">{{ $o->address }}</span></div>
                @endif
                <div class="kv"><span>Phone No</span><span>:</span><span>{{ $o->phone }}</span></div>
                @if ($o->email)<div class="kv"><span>Email</span><span>:</span><span>{{ $o->email }}</span></div>@endif
                <div class="gap"></div>
                <div class="kv"><span>Remark</span><span>:</span><span class="bn">{{ $o->customer_note }}</span></div>
            </div>
            <div>
                @if ($location)<div class="kv"><span>Stock Location</span><span>:</span><span>{{ $location }}</span></div>@endif
                <div class="kv"><span>Date</span><span>:</span><b>{{ strtoupper($o->created_at->format('d-M-Y')) }}</b></div>
                <div class="kv"><span>Sales Person</span><span>:</span><span>{{ $o->creator?->name ?? '—' }}</span></div>
                <div class="kv"><span>Payment Terms</span><span>:</span><span>{{ $payTerms }}</span></div>
                @foreach ($o->orderPayments as $p)
                    <div class="kv"><span>{{ $loop->first ? 'Paid by' : '' }}</span><span>{{ $loop->first ? ':' : '' }}</span>
                        <span>{{ \App\Models\OrderPayment::METHODS[$p->method] ?? $p->method }} {{ number_format((float) $p->amount, 2) }}@if ($p->reference) ({{ $p->reference }})@endif</span></div>
                @endforeach
            </div>
        </div>

        <table class="items">
            <thead>
                <tr>
                    <th style="width:52px">SL No</th>
                    <th>Product Description</th>
                    <th style="width:62px">W. Days</th>
                    <th style="width:76px">Quantity</th>
                    <th style="width:92px">Unit Price</th>
                    <th style="width:108px">Total Price</th>
                </tr>
            </thead>
            <tbody>
            @php($rxLines = \App\Services\Pharmacy\Pharmacy::receiptLines($o->items))
            @foreach ($o->items as $i => $it)
                @php($sns = $serials[$it->id] ?? collect())
                @php($wd = (int) ($wdays[$it->product_id] ?? 0))
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>
                        <div class="pn bn">{{ $it->product_name }}@if ($it->variant_label) — {{ $it->variant_label }}@endif</div>
                        @if (! empty($rxLines[$it->id]))<div class="sn">{{ $rxLines[$it->id] }}</div>@endif
                        @if ($sns->isNotEmpty() || $wd > 0)
                            <div class="sn">S/N: {{ $sns->pluck('serial')->implode(', ') }}</div>
                        @endif
                    </td>
                    <td class="c">{{ $wd }}</td>
                    <td class="c">{{ number_format((float) $it->qty, 2) }}@if ($it->unit && ! in_array($it->unit, ['pcs', 'pc', 'piece'], true)) {{ $it->unit }}@endif</td>
                    <td class="r">{{ number_format((float) $it->unit_price, 2) }}</td>
                    <td class="r">{{ number_format((float) $it->line_total, 2) }}</td>
                </tr>
            @endforeach
            @php($rowsBelow = array_filter([
                'Sub Total' => (float) $o->discount > 0 || (float) $o->vat_amount > 0 ? number_format((float) $o->subtotal, 2) : null,
                'Discount' => (float) $o->discount > 0 ? '−'.number_format((float) $o->discount, 2) : null,
                'VAT' => (float) $o->vat_amount > 0 ? number_format((float) $o->vat_amount, 2) : null,
            ]))
            @foreach ($rowsBelow as $label => $amt)
                <tr class="sum">
                    <td colspan="4"></td>
                    <td class="box r" style="font-weight:600">{{ $label }}</td>
                    <td class="box r" style="font-weight:600">{{ $amt }}</td>
                </tr>
            @endforeach
                <tr class="sum">
                    <td colspan="4" class="words">In Word:&nbsp;&nbsp; {{ $words }}</td>
                    <td class="box r">Grand Total</td>
                    <td class="box r">{{ number_format((float) $o->total, 2) }}</td>
                </tr>
            @if ($due > 0)
                <tr class="sum"><td colspan="4"></td><td class="box r">Paid</td><td class="box r">{{ number_format($paid, 2) }}</td></tr>
                <tr class="sum"><td colspan="4"></td><td class="box r" style="color:#B3261E">Due</td><td class="box r" style="color:#B3261E">{{ number_format($due, 2) }}</td></tr>
            @endif
            </tbody>
        </table>

        <div class="sys bn">{{ $footer ?: "It's a system generated invoice, signature not required" }}</div>

        @if ($terms || $hours)
            <div class="terms bn">
                <ol>
                    @foreach ($terms as $n => $t)
                        <li>{{ $n + 1 }}. {{ $t }}</li>
                    @endforeach
                </ol>
                @if ($hours)
                    <div class="hours">Warranty complaint receiving hour<br>{{ $hours }}</div>
                @endif
            </div>
        @endif

        <div class="contact">
            <div>
                @if ($website)<div><b>Website:</b> {{ $website }}</div>@endif
                @if ($site['email'])<div><b>Email:</b> {{ $site['email'] }}</div>@endif
            </div>
            <div>{!! $barcode !!}</div>
        </div>

        <div class="printed">
            <span>Page: 1 of 1</span>
            <span>Time of Printing: {{ now()->format('g:i:s A') }}</span>
            <span>Date of Printing: {{ now()->format('d-M-Y') }}</span>
            <span>Printed By: {{ $printedBy }}</span>
        </div>
        @include('print.powered', ['gap' => '6px'])
    </div>

    <div class="band">
        {{ implode(', ', array_filter([$site['email'] ? 'Email: '.$site['email'] : null, $website])) }}
    </div>
</div>
</body>
</html>
