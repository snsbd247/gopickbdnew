<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Labels — {{ $shop }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Hind Siliguri", Arial, sans-serif; color: #111; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; }
        .bar button { padding: 8px 18px; font-size: 15px; cursor: pointer; }
        .sheet { width: 194mm; margin: 10px auto; display: grid; grid-template-columns: repeat(3, 1fr); gap: 2mm; background: #fff; padding: 2mm; }
        .label { height: 34mm; border: 1px dashed #bbb; padding: 2mm 3mm; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; page-break-inside: avoid; }
        .shop { font-size: 8pt; color: #555; }
        .name { font-size: 9pt; font-weight: 700; line-height: 1.15; max-height: 2.3em; overflow: hidden; }
        .row { display: flex; justify-content: space-between; align-items: baseline; font-size: 8pt; }
        .price { font-size: 12pt; font-weight: 800; }
        .code svg { width: 100%; height: 10mm; display: block; }
        .code small { display: block; text-align: center; font-family: monospace; font-size: 8pt; letter-spacing: 1px; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; } .label { border-color: #eee; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">🖨 Print {{ count($labels) }} labels (A4)</button></div>
    <div class="sheet">
        @foreach ($labels as $l)
            <div class="label">
                <div class="shop">{{ $shop }}</div>
                <div class="name">{{ $l['name'] }}@if ($l['variant']) — {{ $l['variant'] }}@endif</div>
                <div class="code">{!! $l['svg'] !!}<small>{{ $l['code'] }}</small></div>
                <div class="row"><span>MRP</span><span class="price">৳{{ number_format((float) $l['price']) }}</span></div>
            </div>
        @endforeach
    </div>
</body>
</html>
