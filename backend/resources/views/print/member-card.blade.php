@php($brand = \App\Services\Theme\ThemeColors::brand())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Member card {{ $m->member_no }}</title>
    <style>
        @page { size: 85.6mm 54mm; margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, 'Segoe UI', 'Hind Siliguri', sans-serif; color: #1F1720; }
        .bar { text-align: center; padding: 14px; } .bar button { min-height: 44px; padding: 0 22px; border: 0; border-radius: 8px; background: {{ $brand }}; color: #fff; font: inherit; font-weight: 700; cursor: pointer; }
        .card { width: 85.6mm; height: 54mm; margin: 0 auto; padding: 5mm; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; background: #fff; border-left: 3mm solid {{ $brand }}; }
        @media screen { body { background: #EFE9EC; } .card { border-radius: 3mm; } }
        .top { display: flex; justify-content: space-between; align-items: center; gap: 4mm; } .top img { max-height: 9mm; max-width: 44mm; object-fit: contain; } .top strong { font-size: 12pt; } .tier { font-size: 9pt; font-weight: 700; color: {{ $brand }}; text-align: right; }
        .mid { display: flex; justify-content: space-between; align-items: flex-end; gap: 4mm; } .who { min-width: 0; } .who b { display: block; font-size: 12pt; line-height: 1.25; max-height: 2.5em; overflow: hidden; overflow-wrap: anywhere; } .no { font-size: 11pt; letter-spacing: .06em; font-variant-numeric: tabular-nums; margin-top: 1mm; }
        .small { font-size: 7.5pt; color: #5F545B; margin-top: 1mm; } .qr { flex: none; width: 22mm; height: 22mm; } .qr svg { width: 100%; height: 100%; display: block; }
        @media print { .bar { display: none; } * { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    </style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print</button></div>
<div class="card">
    <div class="top">
        @if ($logo = \App\Support\Brand::logo())<img src="{{ $logo }}" alt="{{ \App\Support\Brand::name() }}">@else<strong>{{ \App\Support\Brand::name() }}</strong>@endif
        <span class="tier">{{ $m->tier?->name ?? 'Member' }}</span>
    </div>
    <div class="mid">
        <div class="who"><b>{{ $m->name }}</b><div class="no">{{ $m->member_no }}</div><div class="small">Member since {{ $m->member_since?->format('M Y') }}{{ $phone ? ' · '.$phone : '' }}</div></div>
        <div class="qr">{!! \App\Support\Qr::svg($m->member_no, 160) !!}</div>
    </div>
</div>
</body>
</html>
