<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shelf stickers</title>
    <style>
        @page { size: A4 portrait; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: Arial, sans-serif; color: #111; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; }
        .bar button { padding: 8px 18px; font-size: 15px; cursor: pointer; }
        .sheet { width: 194mm; margin: 10px auto; display: grid; grid-template-columns: repeat(3, 1fr); gap: 2mm; background: #fff; padding: 2mm; }
        .label { height: 34mm; border: 1px dashed #bbb; padding: 2mm 3mm; display: flex; flex-direction: column; justify-content: space-between; text-align: center; overflow: hidden; page-break-inside: avoid; }
        .code { font-size: 21pt; font-weight: 800; line-height: 1; letter-spacing: .5px; }
        .code.long { font-size: 14pt; }
        .place { font-size: 8.5pt; color: #444; }
        .label svg { width: 100%; height: 11mm; display: block; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; } .label { border-color: #eee; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">🖨 Print {{ $rows->count() }} stickers (A4)</button></div>
    <div class="sheet">
        @foreach ($rows as $r)
            <div class="label">
                <div class="code {{ mb_strlen($r->code) > 11 ? 'long' : '' }}">{{ $r->code }}</div>
                <div class="place">{{ $r->place() }}</div>
                <div>{!! \App\Support\Barcode128::svg($r->barcode()) !!}</div>
            </div>
        @endforeach
    </div>
</body>
</html>
