@php($am = \App\Services\Hrm\AttendanceMonth::class)
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Attendance {{ $label }} — {{ $site['name'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 8mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Hind Siliguri", Arial, sans-serif; color: #111; font-size: 10px; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; }
        .bar button, .bar a { padding: 8px 18px; font-size: 14px; cursor: pointer; margin: 0 4px; }
        .sheet { width: 297mm; margin: 10px auto; background: #fff; padding: 8mm; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
        h1 { font-size: 17px; margin: 0; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 3px 1px; text-align: center; }
        th { background: #f1f1f1; font-size: 9px; }
        th:first-child, td:first-child { text-align: left; padding: 3px 5px; width: 40mm; }
        td b { font-size: 10.5px; }
        td.t { font-weight: 700; background: #f7f7f7; }
        .off { background: #ececec; }
        .late { background: #fdeec2; } .absent { background: #f9d3d3; } .leave { background: #dbe8fb; }
        .keys { margin-top: 8px; }
        .sign { display: flex; justify-content: space-between; margin-top: 40px; }
        .sign div { border-top: 1px solid #111; width: 22%; text-align: center; padding-top: 4px; }
        @media print { body { background: #fff; -webkit-print-color-adjust: exact; print-color-adjust: exact; } .bar { display: none; } .sheet { margin: 0; padding: 0; width: auto; } tr { page-break-inside: avoid; } thead { display: table-header-group; } }
    </style>
</head>
<body>
    <div class="bar">
        <button onclick="window.print()">🖨 Print / Save as PDF</button>
        <a href="{{ $xlsx }}">⬇ Excel</a>
    </div>
    <div class="sheet">
        <div class="head">
            <div>
                @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandTag' => 'b', 'brandStyle' => 'font-size: 17px'])
                <div class="muted">{{ $site['address'] }} @if ($site['phone']) · {{ $site['phone'] }}@endif</div>
            </div>
            <div style="text-align: right"><h1>Attendance</h1><div>{{ $label }} · {{ count($rows) }} staff</div></div>
        </div>
        <table>
            <thead><tr>
                <th>Employee</th>
                @foreach ($days as $d)<th @class(['off' => $d['off']])>{{ $d['d'] }}<br>{{ substr($d['dow'], 0, 2) }}</th>@endforeach
                <th>Present</th><th>Late</th><th>Early</th><th>Absent</th><th>Leave</th><th>Hours</th>
            </tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    <tr>
                        <td><b>{{ $r['employee']->name }}</b><br><span class="muted">{{ $r['employee']->employee_code }}@if ($r['employee']->designation) · {{ $r['employee']->designation->name }}@endif</span></td>
                        @foreach ($r['cells'] as $c)<td class="{{ in_array($c['code'], ['off', 'holiday']) ? 'off' : $c['code'] }}">{{ $am::CODES[$c['code']][0] }}</td>@endforeach
                        <td class="t">{{ $r['sum']['present'] }}</td><td class="t">{{ $r['sum']['late'] }}</td><td class="t">{{ $r['sum']['early'] }}</td><td class="t">{{ $r['sum']['absent'] }}</td><td class="t">{{ $r['sum']['leave'] }}</td><td class="t">{{ $am::hours($r['sum']['minutes']) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ count($days) + 7 }}">No staff match.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="keys muted">@foreach ($am::CODES as $k => [$c, $n])@if ($c !== ''){{ $c }} = {{ $n }}&nbsp;&nbsp; @endif @endforeach</div>
        <div class="sign"><div>Prepared by</div><div>HR</div><div>Approved by</div></div>
    </div>
</body>
</html>
