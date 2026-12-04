@php
    use App\Services\Report\MisReport;
    // ক্লাসিক রিপোর্ট (মালিকের নির্দেশ 2026-12-04): সাদা-কালো, পুরো বর্ডারের টেবিল, মাঝখানে শিরোনাম
    $types = $t['types'];
    $cols = $t['cols'];
    $landscape = count($cols) > 6; // কলাম বেশি হলে পাশাপাশি পাতা
    $period = $from->format('d M Y').($from->isSameDay($to) ? '' : ' to '.$to->format('d M Y'));
    // টাকা: ৳ চিহ্ন ছাড়া দুই দশমিক, কলামের নামে (৳)
    $cell = function ($v, ?string $type) {
        if ($type === 'money' && is_numeric($v)) {
            return ($v < 0 ? '-' : '').number_format(abs((float) $v), 2);
        }

        return MisReport::format($v, $type);
    };
    $head = fn (string $label, ?string $type) => $type === 'money' ? $label.' (৳)' : $label;
    $cssText = fn (string $x) => str_replace(['\\', '"', '<', '>'], '', $x); // CSS-এর ভেতরের লেখা
    $file = \Illuminate\Support\Str::slug($site['name'].' '.$title.' '.$from->format('Y-m-d').' '.$to->format('Y-m-d'));
    $printed = now()->format('d-m-Y, g:i:s A');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- "Save as PDF"-এ এটাই ফাইলের নাম হয় --}}
    <title>{{ $file }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,600,700&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 {{ $landscape ? 'landscape' : 'portrait' }};
            margin: 12mm 12mm 15mm;
            @bottom-left { content: "{!! $cssText($site['name'].' — '.$title.' — Printed '.$printed) !!}"; font: 8px Arial, sans-serif; color: #444; }
            @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 8px Arial, sans-serif; color: #444; }
        }
        * { box-sizing: border-box; }
        html { background: #E5E5E5; }
        body { font-family: Arial, Helvetica, 'Hind Siliguri', sans-serif; color: #000; font-size: 11px; margin: 0; }
        .sheet { background: #fff; width: {{ $landscape ? '297mm' : '210mm' }}; min-height: {{ $landscape ? '210mm' : '297mm' }}; margin: 70px auto 30px; padding: 12mm; box-shadow: 0 2px 12px rgba(0,0,0,.15); }
        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
        .co { flex: 1; font-size: 10px; color: #333; }
        .co div { line-height: 1.45; margin-top: 2px; }
        .co img { max-height: 46px; max-width: 70mm; display: block; margin-bottom: 3px; }
        .shop { font-size: 22px; font-weight: 700; color: #000 !important; margin: 0 0 3px !important; }
        table.dates { width: auto; border-collapse: collapse; font-size: 10.5px; white-space: nowrap; }
        table.dates th, table.dates td { border: 0; background: none; padding: 1px 0 1px 6px; text-align: right; }
        table.dates th { font-weight: 700; }
        .title { text-align: center; font-size: 17px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; margin: 16px 0 10px; }
        .period { text-align: center; margin: 4px 0 10px; font-size: 11px; }
        .info { display: flex; justify-content: space-between; font-size: 10px; margin-bottom: 5px; }
        h3 { font-size: 11.5px; margin: 12px 0 5px; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; font-size: {{ count($cols) > 8 ? '9.5px' : '10.5px' }}; }
        thead { display: table-header-group; } /* প্রতি পাতায় কলামের নাম */
        tr { break-inside: avoid; }
        th, td { border: 1px solid #000; padding: 4px 5px; vertical-align: top; }
        th { background: #E6E6E6; font-weight: 700; text-align: center; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .sl { width: 28px; text-align: center; }
        tr.total td { font-weight: 700; border-top: 2px solid #000; }
        .note { margin-top: 6px; font-size: 9.5px; font-style: italic; }
        .empty { text-align: center; padding: 24px; border: 1px solid #000; }
        .sign { display: flex; justify-content: space-between; gap: 40px; margin-top: 55px; break-inside: avoid; }
        .sign div { flex: 1; max-width: 50mm; border-top: 1px solid #000; text-align: center; padding-top: 3px; font-size: 10px; }
        .bar { position: fixed; top: 0; left: 0; right: 0; z-index: 5; display: flex; justify-content: center; align-items: center; gap: 10px; padding: 10px; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.1); font-size: 13px; }
        .bar button { background: #222; color: #fff; border: 0; border-radius: 6px; padding: 9px 18px; font-weight: 700; font-size: 14px; cursor: pointer; }
        .bar span { color: #555; }
        @media print {
            html { background: #fff; }
            .bar { display: none; }
            .sheet { width: auto; min-height: 0; margin: 0; padding: 0; box-shadow: none; }
        }
        @media (max-width: 800px) { .sheet { width: auto; margin: 60px 6px 20px; padding: 14px; } .bar span { display: none; } }
    </style>
</head>
<body>
<div class="bar">
    <button type="button" onclick="window.print()">Print / Save as PDF</button>
    <span>A4 {{ $landscape ? 'landscape' : 'portrait' }} · choose "Save as PDF" as the printer to get a PDF file</span>
</div>

<div class="sheet">
    {{-- মালিকের নমুনা (2026-12-04): বাঁয়ে লোগো বা নাম (একটাই), ঠিকানা, ফোন/ইমেইল; ডানে তারিখ, প্রিন্টের সময়, ইউজার --}}
    <div class="head">
        <div class="co">
            @if (! empty($site['logo']))<img src="{{ $site['logo'] }}" alt="{{ $site['name'] }}">@else<div class="shop">{{ $site['name'] }}</div>@endif
            @if ($site['address'])<div>{{ $site['address'] }}</div>@endif
            @php($contact = array_filter([$site['phone'] ? 'Phone: '.$site['phone'] : null, $site['email'] ? 'Email: '.$site['email'] : null]))
            @if ($contact)<div>{{ implode(' | ', $contact) }}</div>@endif
        </div>
        <table class="dates">
            <tr><th>From Date:</th><td>{{ $from->format('d-m-Y') }}</td></tr>
            <tr><th>To Date:</th><td>{{ $to->format('d-m-Y') }}</td></tr>
            <tr><th>Print Time:</th><td>{{ $printed }}</td></tr>
            <tr><th>Printed User:</th><td>{{ $by }}</td></tr>
        </table>
    </div>
    <h1 class="title">{{ $title }}</h1>
    @if ($own)<div class="period">Cashier: {{ $own }} (own sales only)</div>@endif

    @if (! empty($t['cards']))
        <table>
            <thead><tr><th class="sl">SL</th><th>Particulars</th><th class="num">Amount</th><th>Remarks</th></tr></thead>
            <tbody>
                @foreach ($t['cards'] as $i => [$label, $value, $type, $hint])
                    <tr><td class="sl">{{ $i + 1 }}</td><td>{{ $label }}</td><td class="num">{{ $type === 'money' ? '৳ '.$cell($value, $type) : MisReport::format($value, $type) }}</td><td>{{ $hint }}</td></tr>
                @endforeach
            </tbody>
        </table>
        @if ($t['rows'] !== [])<h3>{{ $t['subtitle'] ?? $title }}</h3>@endif
    @endif

    @if ($t['rows'] === [])
        @if (empty($t['cards']))<div class="empty">No data for this period.</div>@endif
    @else
        <table>
            <thead><tr>
                <th class="sl">SL</th>
                @foreach ($cols as $k => $label)
                    <th @class(['num' => MisReport::isNumeric($types[$k] ?? null)])>{{ $head($label, $types[$k] ?? null) }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach ($t['rows'] as $i => $row)
                    <tr>
                        <td class="sl">{{ $i + 1 }}</td>
                        @foreach ($cols as $k => $label)
                            <td @class(['num' => MisReport::isNumeric($types[$k] ?? null)])>{{ $cell($row[$k] ?? '', $types[$k] ?? null) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                {{-- মোট শুধু শেষে একবার --}}
                @if ($t['total'])
                    <tr class="total">
                        <td></td>
                        @foreach ($cols as $k => $label)
                            @php($v = $t['total'][$k] ?? '')
                            <td @class(['num' => MisReport::isNumeric($types[$k] ?? null)])>{{ $v === null ? '' : $cell($v, in_array($types[$k] ?? null, ['date', 'month', 'badge'], true) ? null : ($types[$k] ?? null)) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endif
    @if ($t['note'])<p class="note">Note: {{ $t['note'] }}</p>@endif

    <div class="sign"><div>Prepared by</div><div>Checked by</div><div>Approved by</div></div>
    @include('print.powered', ['size' => '9px', 'gap' => '14px'])
</div>

@if ($auto)
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
@endif
</body>
</html>
