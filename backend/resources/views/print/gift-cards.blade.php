@php($brand = \App\Services\Theme\ThemeColors::brand())
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Gift cards</title>
    <link href="https://fonts.bunny.net/css?family=hind-siliguri:400,600,700|inter:400,600,700,800&display=swap" rel="stylesheet">
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Inter, 'Hind Siliguri', sans-serif; color: #1F1720; margin: 0; }
        .sheet { display: grid; grid-template-columns: 1fr 1fr; gap: 6mm; max-width: 190mm; margin: 0 auto; }
        .card { height: 62mm; border-radius: 4mm; padding: 6mm 7mm; color: #fff; position: relative; overflow: hidden; break-inside: avoid;
            background: linear-gradient(135deg, {{ $brand }}, color-mix(in srgb, {{ $brand }} 55%, #1F1720)); -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .card img { height: 11mm; max-width: 40mm; object-fit: contain; background: #fff; border-radius: 2mm; padding: 1mm 2mm; }
        .brand { font-size: 17px; font-weight: 800; }
        .kind { position: absolute; top: 6mm; right: 7mm; font-size: 11px; letter-spacing: .12em; text-transform: uppercase; opacity: .85; }
        .amt { font-size: 30px; font-weight: 800; margin-top: 5mm; }
        .code { font-family: ui-monospace, Menlo, Consolas, monospace; font-size: 17px; letter-spacing: .08em; background: rgba(255,255,255,.16); border-radius: 2mm; padding: 1.5mm 3mm; display: inline-block; margin-top: 2mm; }
        .meta { position: absolute; left: 7mm; right: 7mm; bottom: 5mm; font-size: 10.5px; opacity: .9; display: flex; justify-content: space-between; gap: 4mm; }
        .bar { text-align: center; margin: 12px 0; }
        @media print { .bar { display: none; } }
    </style>
</head>
<body>
<div class="bar"><button onclick="window.print()">Print</button></div>
<div class="sheet">
    @foreach ($cards as $c)
        <div class="card">
            @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandClass' => 'brand'])
            <div class="kind">{{ $c->is_paid ? 'Gift card' : 'Voucher' }}</div>
            <div class="amt">৳ {{ \App\Services\Report\DashboardData::bdt((float) $c->amount) }}</div>
            <div class="code">{{ $c->pretty() }}</div>
            <div class="meta">
                <span>@if ($c->recipient_name)For {{ $c->recipient_name }} · @endif{{ $c->expires_at ? 'Valid till '.$c->expires_at->format('d M Y') : 'No expiry' }}</span>
                <span>Add the code in your account wallet{{ $site['url'] ? ' at '.$site['url'] : '' }} or show it at the shop.</span>
            </div>
        </div>
    @endforeach
</div>
@if (request()->boolean('auto'))<script>window.addEventListener('load', () => window.print())</script>@endif
</body>
</html>
