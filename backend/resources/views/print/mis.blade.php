@php
    use App\Services\Report\MisReport;
    $brand = \App\Services\Theme\ThemeColors::brand();
    $types = $t['types'];
    $cols = $t['cols'];
    // কলাম বেশি হলে পাশাপাশি (landscape) পাতা
    $landscape = count($cols) > 6;
    $kpis = empty($t['cards']) ? MisReport::kpis($t) : [];
    $period = $from->format('d M Y').($from->isSameDay($to) ? '' : ' – '.$to->format('d M Y'));
    $first = array_key_first($cols);
    $chartKey = collect(['total', 'net', 'sales', 'amount'])->first(fn ($k) => isset($cols[$k]));
    $timeSeries = in_array($types[$first] ?? null, ['date', 'month'], true) || $first === 'hour';
    $bars = ($timeSeries && $chartKey && count($t['rows']) > 1) ? array_map(fn ($r) => [(string) $r[$first], (float) $r[$chartKey]], $t['rows']) : [];
    $maxBar = $bars ? max(1, max(array_map(fn ($b) => abs($b[1]), $bars))) : 1;
    // CSS-এর ভেতরের লেখা: উদ্ধৃতি/ট্যাগ বাদ
    $cssText = fn (string $x) => str_replace(['\\', '"', '<', '>'], '', $x);
    $file = \Illuminate\Support\Str::slug($site['name'].' '.$title.' '.$from->format('Y-m-d').' '.$to->format('Y-m-d'));
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- "Save as PDF"-এ এটাই ফাইলের নাম হয় --}}
    <title>{{ $file }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,600,700|inter:400,600,700&display=swap" rel="stylesheet">
    <style>
        @page {
            size: A4 {{ $landscape ? 'landscape' : 'portrait' }};
            margin: 12mm 11mm 14mm;
            @bottom-left { content: "{!! $cssText($site['name'].' · '.$title) !!}"; font: 8px Inter, sans-serif; color: #888; }
            @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 8px Inter, sans-serif; color: #888; }
        }
        * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        html { background: #E9ECEA; }
        body { font-family: Inter, 'Hind Siliguri', sans-serif; color: #1F2420; font-size: 11px; margin: 0; }
        .sheet { background: #fff; width: {{ $landscape ? '297mm' : '210mm' }}; min-height: {{ $landscape ? '210mm' : '297mm' }}; margin: 70px auto 30px; padding: 12mm 11mm; box-shadow: 0 4px 24px rgba(0,0,0,.12); }
        .top { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; padding-bottom: 10px; border-bottom: 3px solid {{ $brand }}; }
        .top img { height: 46px; }
        .shop { font-size: 20px; font-weight: 800; color: {{ $brand }}; }
        .muted { color: #6B6F6C; }
        .right { text-align: right; }
        .eyebrow { font-size: 9px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: {{ $brand }}; }
        h1 { margin: 2px 0 3px; font-size: 18px; }
        .meta { display: flex; gap: 18px; margin: 10px 0 12px; font-size: 10px; }
        .meta b { display: block; font-size: 8.5px; text-transform: uppercase; letter-spacing: .06em; color: #8A8F8B; font-weight: 600; }
        .cards { display: grid; grid-template-columns: repeat({{ ! empty($t['cards']) ? ($landscape ? 5 : 4) : max(1, count($kpis)) }}, 1fr); gap: 7px; margin-bottom: 12px; }
        .card { border: 1px solid #E2E8E3; border-left: 3px solid {{ $brand }}; border-radius: 6px; padding: 6px 8px; break-inside: avoid; }
        .card span { display: block; font-size: 9px; color: #6B6F6C; }
        .card b { display: block; font-size: 13.5px; margin-top: 1px; }
        .card small { display: block; font-size: 8px; color: #8A8F8B; margin-top: 1px; }
        .neg { color: #C62832 !important; }
        .chart { border: 1px solid #E2E8E3; border-radius: 6px; padding: 8px 10px 6px; margin-bottom: 12px; break-inside: avoid; }
        .chart h3, .tbl-title { margin: 0 0 6px; font-size: 11.5px; }
        .bars { display: flex; align-items: flex-end; justify-content: space-around; gap: 2px; height: 80px; border-bottom: 1px solid #DDE3DE; }
        .bars i { flex: 1; max-width: 26px; background: {{ $brand }}; border-radius: 2px 2px 0 0; }
        .bars i.neg { background: #D9363E; }
        .axis { display: flex; justify-content: space-between; font-size: 8px; color: #8A8F8B; margin-top: 2px; }
        table { width: 100%; border-collapse: collapse; font-size: {{ count($cols) > 8 ? '9px' : '10px' }}; }
        thead { display: table-header-group; } /* প্রতি পাতায় কলামের নাম */
        tr { break-inside: avoid; }
        th { background: {{ $brand }}; color: #fff; text-align: left; padding: 5px 6px; font-weight: 600; white-space: nowrap; }
        td { padding: 4.5px 6px; border-bottom: 1px solid #E8ECE9; }
        tbody tr:nth-child(even) td { background: #F6F9F7; }
        td:first-child { font-weight: 600; }
        .num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tr.total td { font-weight: 700; background: #E7F1EA !important; border-top: 2px solid {{ $brand }}; border-bottom: 0; }
        .badge { display: inline-block; border-radius: 4px; padding: 1px 5px; font-size: 8.5px; font-weight: 700; }
        .b-red { background: #FDE1E3; color: #C62832; } .b-amber { background: #FFF1D6; color: #A86A00; }
        .b-green { background: #DFF5E6; color: #1B8A49; } .b-gray { background: #EFF1EF; color: #555; }
        .note { margin-top: 8px; font-size: 9px; color: #6B6F6C; }
        .empty { text-align: center; padding: 30px; color: #8A8F8B; border: 1px dashed #DDE3DE; border-radius: 6px; }
        .sign { display: flex; justify-content: space-between; gap: 40px; margin-top: 46px; break-inside: avoid; }
        .sign div { flex: 1; max-width: 55mm; border-top: 1px solid #333; text-align: center; padding-top: 3px; font-size: 9px; }
        .bar { position: fixed; top: 0; left: 0; right: 0; z-index: 5; display: flex; justify-content: center; align-items: center; gap: 10px; padding: 10px; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.1); font-size: 13px; }
        .bar button { background: {{ $brand }}; color: #fff; border: 0; border-radius: 8px; padding: 9px 18px; font-weight: 700; font-size: 14px; cursor: pointer; }
        .bar span { color: #6B6F6C; }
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
    <div class="top">
        <div>
            @if (! empty($site['logo']))<img src="{{ $site['logo'] }}" alt="{{ $site['name'] }}">@else<div class="shop">{{ $site['name'] }}</div>@endif
            @if ($site['address'])<div class="muted">{{ $site['address'] }}</div>@endif
            @if ($site['phone'])<div class="muted">{{ $site['phone'] }}</div>@endif
        </div>
        <div class="right">
            <div class="eyebrow">MIS Report · {{ $group }}</div>
            <h1>{{ $title }}</h1>
            <div class="muted">{{ $period }}</div>
        </div>
    </div>

    <div class="meta">
        <div><b>Period</b>{{ $period }}</div>
        <div><b>Printed</b>{{ now()->format('d M Y, h:i A') }}</div>
        <div><b>Printed by</b>{{ $by }}</div>
        @if ($own)<div><b>Scope</b>Own sales only ({{ $own }})</div>@endif
        <div><b>Rows</b>{{ number_format(count($t['rows'])) }}</div>
    </div>

    @if (! empty($t['cards']))
        <div class="cards">
            @foreach ($t['cards'] as [$label, $value, $type, $hint])
                <div class="card"><span>{{ $label }}</span><b @class(['neg' => $value < 0])>{{ MisReport::format($value, $type) }}</b><small>{{ $hint }}</small></div>
            @endforeach
        </div>
    @elseif ($kpis)
        <div class="cards">
            @foreach ($kpis as [$label, $value])
                <div class="card"><span>{{ $label }}</span><b>{{ $value }}</b></div>
            @endforeach
        </div>
    @endif

    @if ($bars)
        <div class="chart">
            <h3>{{ $cols[$chartKey] }} by {{ ($types[$first] ?? '') === 'month' ? 'month' : ($first === 'hour' ? 'hour' : 'day') }}</h3>
            <div class="bars">
                @foreach ($bars as [$label, $v])
                    <i @class(['neg' => $v < 0]) style="height: {{ max(2, round(abs($v) / $maxBar * 100)) }}%"></i>
                @endforeach
            </div>
            <div class="axis"><span>{{ MisReport::format($bars[0][0], $types[$first] ?? null) }}</span><span>{{ MisReport::format(end($bars)[0], $types[$first] ?? null) }}</span></div>
        </div>
    @endif

    <h3 class="tbl-title">{{ $t['subtitle'] ?? $title }}</h3>
    @if ($t['rows'] === [])
        <div class="empty">No data for this period.</div>
    @else
        <table>
            <thead><tr>
                @foreach ($cols as $k => $label)
                    <th @class(['num' => MisReport::isNumeric($types[$k] ?? null)])>{{ $label }}</th>
                @endforeach
            </tr></thead>
            <tbody>
                @foreach ($t['rows'] as $row)
                    <tr>
                        @foreach ($cols as $k => $label)
                            @php($v = $row[$k] ?? '')
                            <td @class(['num' => MisReport::isNumeric($types[$k] ?? null), 'neg' => MisReport::isNumeric($types[$k] ?? null) && is_numeric($v) && $v < 0])>
                                @if (($types[$k] ?? null) === 'badge' && $v !== '')<span class="badge b-{{ MisReport::badgeTone($v) }}">{{ $v }}</span>@else{{ MisReport::format($v, $types[$k] ?? null) }}@endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                {{-- মোট শুধু শেষে একবার (tfoot হলে প্রতি পাতায় আসত) --}}
                @if ($t['total'])
                    <tr class="total">
                        @foreach ($cols as $k => $label)
                            @php($v = $t['total'][$k] ?? '')
                            <td @class(['num' => MisReport::isNumeric($types[$k] ?? null), 'neg' => is_numeric($v) && $v < 0])>{{ $v === null ? '' : MisReport::format($v, in_array($types[$k] ?? null, ['date', 'month', 'badge'], true) ? null : ($types[$k] ?? null)) }}</td>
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
