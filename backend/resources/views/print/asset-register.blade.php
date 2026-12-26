<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Asset register {{ $on->format('d M Y') }} — {{ $site['name'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Hind Siliguri", Arial, sans-serif; color: #111; font-size: 11.5px; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; display: flex; gap: 8px; justify-content: center; flex-wrap: wrap; align-items: center; }
        .bar button, .bar a, .bar input { padding: 8px 14px; font-size: 14px; }
        .sheet { max-width: 297mm; margin: 10px auto; background: #fff; padding: 10mm; overflow-x: auto; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 10px; }
        h1 { font-size: 18px; margin: 0; letter-spacing: 1px; }
        h2 { font-size: 14px; margin: 18px 0 6px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 4px 5px; text-align: left; vertical-align: top; }
        th { background: #f1f1f1; font-size: 10.5px; }
        td.r, th.r { text-align: right; white-space: nowrap; }
        tfoot td, tr.cat td { font-weight: 700; background: #f7f7f7; }
        .sign { display: flex; justify-content: space-between; margin-top: 46px; }
        .sign div { border-top: 1px solid #111; width: 28%; text-align: center; padding-top: 4px; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; max-width: none; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
    @php($m = fn ($v) => number_format((float) $v, 2))
    <form class="bar" method="get">
        <label>On <input type="date" name="on" value="{{ $on->toDateString() }}" max="{{ today()->toDateString() }}" onchange="this.form.submit()"></label>
        <button type="button" onclick="window.print()">🖨 Print / Save as PDF</button>
        <a href="{{ route('admin.assets.register', ['on' => $on->toDateString(), 'format' => 'xlsx']) }}">⬇ Excel</a>
    </form>
    <div class="sheet">
        <div class="head">
            <div>
                @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandTag' => 'b', 'brandStyle' => 'font-size: 18px'])
                <div class="muted">{{ $site['address'] }} @if ($site['phone']) · {{ $site['phone'] }}@endif</div>
            </div>
            <div style="text-align: right"><h1>ASSET REGISTER</h1><div>On {{ $on->format('d M Y') }} · {{ $owned->count() }} assets</div></div>
        </div>
        <table>
            <thead><tr><th>No.</th><th>Asset</th><th>With</th><th>Bought on</th><th class="r">Life</th><th class="r">Price</th><th class="r">Value at the end</th><th class="r">Depreciation so far</th><th class="r">Book value</th></tr></thead>
            <tbody>
                @forelse ($owned->groupBy(fn ($x) => $x->asset->category) as $cat => $list)
                    <tr class="cat"><td colspan="5">{{ \App\Models\FixedAsset::CATEGORIES[$cat] ?? $cat }}</td><td class="r">{{ $m($list->sum(fn ($x) => $x->asset->cost)) }}</td><td></td><td class="r">{{ $m($list->sum('accumulated')) }}</td><td class="r">{{ $m($list->sum('value')) }}</td></tr>
                    @foreach ($list as $x)
                        <tr>
                            <td>{{ $x->asset->asset_no }}</td>
                            <td><b>{{ $x->asset->name }}</b>@if ($x->asset->serial)<br><span class="muted">{{ $x->asset->serial }}</span>@endif</td>
                            <td>{{ $x->asset->employee?->name ?? '—' }}@if (\App\Support\Branches::enabled() && $x->asset->branch)<br><span class="muted">{{ $x->asset->branch->name }}</span>@endif</td>
                            <td>{{ $x->asset->purchase_date->format('d M Y') }}</td>
                            <td class="r">{{ $x->asset->life_years ? $x->asset->life_years.' y' : '—' }}</td>
                            <td class="r">{{ $m($x->asset->cost) }}</td><td class="r">{{ $m($x->asset->salvage) }}</td><td class="r">{{ $m($x->accumulated) }}</td><td class="r"><b>{{ $m($x->value) }}</b></td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td colspan="9" class="muted">No assets on this date.</td></tr>
                @endforelse
            </tbody>
            <tfoot><tr><td colspan="5">Total</td><td class="r">{{ $m($owned->sum(fn ($x) => $x->asset->cost)) }}</td><td></td><td class="r">{{ $m($owned->sum('accumulated')) }}</td><td class="r">{{ $m($owned->sum('value')) }}</td></tr></tfoot>
        </table>
        @if ($gone->isNotEmpty())
            <h2>Sold or written off since {{ $from->format('d M Y') }}</h2>
            <table>
                <thead><tr><th>No.</th><th>Asset</th><th>Date</th><th>What</th><th class="r">Price</th><th class="r">Received</th><th class="r">Gain / loss</th></tr></thead>
                <tbody>
                    @foreach ($gone as $x)
                        <tr><td>{{ $x->asset->asset_no }}</td><td>{{ $x->asset->name }}</td><td>{{ $x->asset->disposed_on->format('d M Y') }}</td><td>{{ \App\Models\FixedAsset::STATES[$x->asset->status][0] }}</td>
                            <td class="r">{{ $m($x->asset->cost) }}</td><td class="r">{{ $m($x->asset->disposal_amount) }}</td><td class="r">{{ $x->result < 0 ? '−'.$m(-$x->result) : $m($x->result) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <div class="sign"><div>Prepared by</div><div>Checked by</div><div>Approved by</div></div>
        @include('print.powered', ['gap' => '20px'])
    </div>
</body>
</html>
