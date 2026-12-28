@php $m = fn ($v) => number_format((float) $v, 2); $w = $shop['paper']; @endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Shift #{{ $s->id }}</title>
    <style>
        @page { size: {{ $w }}mm auto; margin: 0; }
        body { margin: 0; font-family: Arial, sans-serif; color: #000; }
        html, body { width: {{ $w }}mm; }
        .r { width: {{ $w === 58 ? 48 : 72 }}mm; margin: 0 auto; padding: 2mm 0 4mm; font-size: {{ $w === 58 ? 11 : 12 }}px; }
        .c { text-align: center; }
        h1 { font-size: 16px; margin: 2px 0; }
        img.logo { display: block; margin: 0 auto 2px; max-height: 14mm; max-width: 40mm; filter: grayscale(1) contrast(1.4); }
        hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 1px 0; }
        td.n { text-align: right; white-space: nowrap; }
        tr.t td { font-weight: 700; border-top: 1px solid #000; }
        .noprint { margin: 10px; text-align: center; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
<div class="r">
    <div class="c">@include('print.brand', ['name' => $shop['name'], 'logo' => $shop['logo'], 'brandImgClass' => 'logo', 'brandTag' => 'h1'])<b>{{ $s->closed_at ? 'SHIFT REPORT (Z)' : 'SHIFT REPORT (X — still open)' }}</b></div>
    <hr>
    <table>
        <tr><td>Shift</td><td class="n">#{{ $s->id }}</td></tr>
        <tr><td>Counter</td><td class="n">{{ $s->terminal?->name }}</td></tr>
        <tr><td>Shop</td><td class="n">{{ $s->terminal?->warehouse?->name }}</td></tr>
        <tr><td>Cashier</td><td class="n">{{ $s->user?->name }}</td></tr>
        <tr><td>Opened</td><td class="n">{{ $s->opened_at->format('d M Y, h:i A') }}</td></tr>
        @if ($s->closed_at)<tr><td>Closed</td><td class="n">{{ $s->closed_at->format('d M Y, h:i A') }}</td></tr>@endif
    </table>
    <hr>
    <table>
        <tr><td>Bills</td><td class="n">{{ $x['orders'] }}</td></tr>
        <tr><td>Sales</td><td class="n">{{ $m($x['sales']) }}</td></tr>
        <tr><td>Discount given</td><td class="n">{{ $m($x['discount']) }}</td></tr>
        <tr><td>Given on credit (due)</td><td class="n">{{ $m($x['due']) }}</td></tr>
        <tr><td>Old due collected</td><td class="n">{{ $m($x['due_collected']) }}</td></tr>
    </table>
    <hr>
    <b>Money taken</b>
    <table>
        @forelse ($x['by_method'] as $k => $v)
            <tr><td>{{ \App\Models\OrderPayment::METHODS[$k] ?? $k }}</td><td class="n">{{ $m($v) }}</td></tr>
        @empty
            <tr><td>None</td><td></td></tr>
        @endforelse
    </table>
    <hr>
    <b>Cash drawer</b>
    <table>
        <tr><td>Opening cash</td><td class="n">{{ $m($x['opening']) }}</td></tr>
        <tr><td>+ Cash sales</td><td class="n">{{ $m($x['cash_sales']) }}</td></tr>
        <tr><td>+ Cash in</td><td class="n">{{ $m($x['cash_in']) }}</td></tr>
        <tr><td>− Cash out</td><td class="n">{{ $m($x['cash_out']) }}</td></tr>
        @if ($x['cash_refunds'] > 0)
            <tr><td>− Cash refunds</td><td class="n">{{ $m($x['cash_refunds']) }}</td></tr>
        @endif
        <tr class="t"><td>Expected</td><td class="n">{{ $m($s->expected_cash ?? $x['expected']) }}</td></tr>
        @if ($s->closed_at)
            <tr><td>Counted</td><td class="n">{{ $m($s->closing_cash) }}</td></tr>
            <tr class="t"><td>Difference</td><td class="n">{{ (float) $s->difference > 0 ? '+' : '' }}{{ $m($s->difference) }}</td></tr>
        @endif
    </table>
    @if ($s->cashMovements->isNotEmpty())
        <hr>
        <b>Cash in / out</b>
        <table>
            @foreach ($s->cashMovements as $c)
                <tr><td>{{ $c->type === 'in' ? '+' : '−' }} {{ collect([$c->purposeLabel(), $c->expense?->category?->name, $c->reason])->filter()->implode(' · ') }}</td><td class="n">{{ $m($c->amount) }}</td></tr>
            @endforeach
        </table>
    @endif
    @if ($s->note)<hr><div>Note: {{ $s->note }}</div>@endif
    <hr>
    <div class="c">Printed {{ now()->format('d M Y, h:i A') }}</div>
    @include('print.powered', ['size' => '10px', 'gap' => '6px'])
</div>
<div class="noprint"><button onclick="window.print()">🖨 Print</button></div>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 250));</script>
</body>
</html>
