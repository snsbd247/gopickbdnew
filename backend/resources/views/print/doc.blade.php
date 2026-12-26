<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} {{ $no }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,600,700|inter:400,600,700&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 14mm; }
        * { box-sizing: border-box; }
        body { font-family: Inter, 'Hind Siliguri', sans-serif; color: #1F1720; font-size: 13px; margin: 0; }
        .doc { max-width: 190mm; margin: 0 auto; padding: 8px; }
        .top { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 3px solid {{ \App\Services\Theme\ThemeColors::brand() }}; padding-bottom: 10px; }
        .top img { height: 56px; }
        .muted { color: #6B5E66; }
        h1 { margin: 0; color: {{ \App\Services\Theme\ThemeColors::brand() }}; font-size: 22px; letter-spacing: .04em; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin: 14px 0; }
        .box { border: 1px solid color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 18%, #fff); border-radius: 8px; padding: 10px 12px; }
        .box b.lbl { display: block; font-size: 11px; text-transform: uppercase; color: #8A7480; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 9%, #fff); text-align: left; padding: 8px; font-weight: 600; }
        td { padding: 8px; border-bottom: 1px solid color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 12%, #fff); }
        .r { text-align: right; }
        .totals { width: 70mm; margin: 10px 0 0 auto; }
        .totals td { border: 0; padding: 4px 8px; }
        .totals tr:last-child td { font-weight: 700; font-size: 15px; border-top: 2px solid {{ \App\Services\Theme\ThemeColors::brand() }}; }
        .note { margin-top: 12px; background: color-mix(in srgb, {{ \App\Services\Theme\ThemeColors::brand() }} 6%, #fff); border-radius: 6px; padding: 8px 10px; white-space: pre-line; overflow-wrap: anywhere; }
        .sign { display: flex; gap: 24px; margin-top: 60px; }
        .sign div { flex: 1; border-top: 1px solid #1F1720; text-align: center; padding-top: 4px; font-size: 12px; }
        .bar { text-align: center; margin: 16px 0; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
@isset($top)@include($top)@else<div class="bar"><button onclick="window.print()">Print</button></div>@endisset
<div class="doc">
    <div class="top">
        <div>
            @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandStyle' => 'font-size: 24px; font-weight: 800'])
            <div class="muted">{{ $site['address'] }}</div>
            <div class="muted">{{ $site['phone'] }} @if ($site['email']) · {{ $site['email'] }} @endif</div>
        </div>
        <div style="text-align:right">
            <h1>{{ $title }}</h1>
            <div><strong>{{ $no }}</strong></div>
            <div class="muted">{{ $date }}</div>
        </div>
    </div>

    <div class="grid">
        <div class="box">
            <b class="lbl">{{ $party[0] }}</b>
            <strong style="font-family:'Hind Siliguri',Inter,sans-serif">{{ $party[1] ?: '—' }}</strong>
            @if ($party[2])<div class="muted">{{ $party[2] }}</div>@endif
        </div>
        <div class="box">
            @foreach ($meta as $k => $v)
                <div><span class="muted">{{ $k }}:</span> {{ $v }}</div>
            @endforeach
        </div>
    </div>

    <table>
        <thead><tr>@foreach ($head as $i => $h)<th class="{{ $i >= count($head) - 2 && count($head) > 2 || ($i === count($head) - 1) ? 'r' : '' }}">{{ $h }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>@foreach ($row as $i => $c)<td class="{{ $i >= count($row) - 2 && count($row) > 2 || ($i === count($row) - 1) ? 'r' : '' }}" style="font-family:'Hind Siliguri',Inter,sans-serif">{{ $c }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        @foreach ($totals as $k => $v)
            <tr><td>{{ $k }}</td><td class="r">{{ $v }}</td></tr>
        @endforeach
    </table>

    @if ($note)<div class="note">{{ $note }}</div>@endif

    <div class="sign">@foreach ($sign as $s)<div>{{ $s }}</div>@endforeach</div>
    @include('print.powered', ['gap' => '28px'])
</div>
@if ($autoprint ?? request()->boolean('autoprint', true))
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 400));</script>
@endif
</body>
</html>
