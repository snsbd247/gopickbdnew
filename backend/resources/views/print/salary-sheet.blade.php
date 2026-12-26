<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Salary sheet {{ $run->label() }} — {{ $site['name'] }}</title>
    <style>
        @page { size: A4 landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Hind Siliguri", Arial, sans-serif; color: #111; font-size: 11.5px; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; }
        .bar button, .bar a { padding: 8px 18px; font-size: 14px; cursor: pointer; margin: 0 4px; }
        .sheet { width: 297mm; margin: 10px auto; background: #fff; padding: 10mm; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 10px; }
        h1 { font-size: 18px; margin: 0; letter-spacing: 1px; }
        h2 { font-size: 14px; margin: 16px 0 6px; }
        .muted { color: #555; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #bbb; padding: 4px 5px; text-align: left; vertical-align: top; }
        th { background: #f1f1f1; font-size: 10.5px; }
        td.r, th.r { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: 700; background: #f7f7f7; }
        .sig { width: 70px; }
        .sign { display: flex; justify-content: space-between; margin-top: 46px; }
        .sign div { border-top: 1px solid #111; width: 22%; text-align: center; padding-top: 4px; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; width: auto; } tr { page-break-inside: avoid; } }
    </style>
</head>
<body>
    @php($m = fn ($v) => number_format((float) $v, 2))
    <div class="bar">
        <button onclick="window.print()">🖨 Print / Save as PDF</button>
        <a href="{{ route('admin.salary-sheet', ['run' => $run->id, 'format' => 'xlsx']) }}">⬇ Excel</a>
    </div>
    <div class="sheet">
        <div class="head">
            <div>
                @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandTag' => 'b', 'brandStyle' => 'font-size: 18px'])
                <div class="muted">{{ $site['address'] }} @if ($site['phone']) · {{ $site['phone'] }}@endif</div>
            </div>
            <div style="text-align: right"><h1>SALARY SHEET</h1><div>{{ $run->label() }} · {{ $run->working_days }} working days</div>
                <div class="muted">Status: {{ \App\Models\PayrollRun::STATUSES[$run->status] ?? $run->status }}</div></div>
        </div>
        <table>
            <thead><tr>
                <th>#</th><th>Employee</th><th class="r">Present / absent</th><th class="r">Basic + allow.</th><th class="r">Overtime</th><th class="r">Bonus</th>@if ($com)<th class="r">Commission</th>@endif

                <th class="r">Gross</th><th class="r">Deductions</th><th class="r">Net pay</th><th class="r">Paid</th><th class="r">Due</th><th>Paid by</th><th class="sig">Signature</th>
            </tr></thead>
            <tbody>
                @foreach ($slips as $i => $p)
                    @php($e = $p->employee)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td><b>{{ $e?->name }}</b><br><span class="muted">{{ $e?->employee_code }}@if ($e?->designation) · {{ $e->designation->name }}@endif</span></td>
                        <td class="r">{{ (float) $p->present_days }} / {{ (float) $p->absent_days }}</td>
                        <td class="r">{{ $m((float) $p->basic + (float) $p->allowances) }}</td>
                        <td class="r">{{ $m($p->overtime_amount) }}@if ((float) $p->overtime_hours)<br><span class="muted">{{ (float) $p->overtime_hours }} h</span>@endif</td>
                        <td class="r">{{ $m($p->bonus) }}</td>
                        @if ($com)<td class="r">{{ $m($p->commission) }}</td>@endif

                        <td class="r">{{ $m($p->gross) }}</td>
                        <td class="r">{{ $m($cut($p)) }}</td>
                        <td class="r"><b>{{ $m($p->net) }}</b></td>
                        <td class="r">{{ $m($p->paid_amount) }}</td>
                        <td class="r">{{ $m($p->due()) }}</td>
                        <td>{{ \App\Models\SalaryPayment::METHODS[$e?->salary_method ?? 'cash'] ?? 'Cash' }}@if ($e?->salary_account)<br><span class="muted">{{ $e->salary_account }}</span>@endif</td>
                        <td></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr>
                <td></td><td>Total ({{ $slips->count() }} staff)</td><td></td>
                <td class="r">{{ $m($slips->sum(fn ($p) => (float) $p->basic + (float) $p->allowances)) }}</td>
                <td class="r">{{ $m($slips->sum('overtime_amount')) }}</td><td class="r">{{ $m($slips->sum('bonus')) }}</td>
                @if ($com)<td class="r">{{ $m($slips->sum('commission')) }}</td>@endif

                <td class="r">{{ $m($slips->sum('gross')) }}</td><td class="r">{{ $m($slips->sum($cut)) }}</td>
                <td class="r">{{ $m($slips->sum('net')) }}</td><td class="r">{{ $m($slips->sum('paid_amount')) }}</td>
                <td class="r">{{ $m($slips->sum(fn ($p) => $p->due())) }}</td><td></td><td></td>
            </tr></tfoot>
        </table>

        @foreach (['bkash' => 'bKash payment list', 'bank' => 'Bank payment list'] as $k => $title)
            @if (($list = $byMethod->get($k)) && $list->isNotEmpty())
                <h2>{{ $title }}</h2>
                <table style="width: 60%">
                    <thead><tr><th>#</th><th>Name</th><th>{{ $k === 'bkash' ? 'bKash number' : 'Bank account' }}</th><th class="r">Amount (due)</th></tr></thead>
                    <tbody>
                        @foreach ($list->values() as $i => $p)
                            <tr><td>{{ $i + 1 }}</td><td>{{ $p->employee?->name }}</td><td>{{ $p->employee?->salary_account ?: '—' }}</td><td class="r">{{ $m($p->due()) }}</td></tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr><td></td><td colspan="2">Total</td><td class="r">{{ $m($list->sum(fn ($p) => $p->due())) }}</td></tr></tfoot>
                </table>
            @endif
        @endforeach

        <div class="sign"><div>Prepared by</div><div>Checked by</div><div>Approved by</div><div>Accounts</div></div>
        @include('print.powered', ['gap' => '18px'])
    </div>
</body>
</html>
