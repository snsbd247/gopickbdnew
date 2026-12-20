<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Serial stickers — {{ $shop }}</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Hind Siliguri", Arial, sans-serif; color: #111; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; }
        .bar button { padding: 8px 18px; font-size: 15px; cursor: pointer; }
        .sheet { width: 194mm; margin: 10px auto; display: grid; grid-template-columns: repeat(4, 1fr); gap: 2mm; background: #fff; padding: 2mm; }
        .label { height: 26mm; border: 1px dashed #bbb; padding: 1.5mm 2mm; display: flex; flex-direction: column; justify-content: space-between; overflow: hidden; page-break-inside: avoid; }
        .top { display: flex; justify-content: space-between; gap: 2mm; font-size: 6.5pt; color: #555; }
        .name { font-size: 7.5pt; font-weight: 700; line-height: 1.1; max-height: 2.2em; overflow: hidden; }
        .code svg { width: 100%; height: 8mm; display: block; }
        .code small { display: block; text-align: center; font-family: monospace; font-size: 7.5pt; letter-spacing: .5px; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; } .label { border-color: #eee; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">🖨 Print {{ count($labels) }} stickers (A4)</button></div>
    <div class="sheet">
        @foreach ($labels as $l)
            <div class="label">
                <div class="top"><span>{{ $shop }}</span>@if ($l['warranty'])<span>{{ $l['warranty'] }}</span>@endif</div>
                <div class="name">{{ $l['name'] }}</div>
                <div class="code">{!! $l['svg'] !!}<small>S/N {{ $l['code'] }}</small></div>
            </div>
        @endforeach
    </div>
</body>
</html>
