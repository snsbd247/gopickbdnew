<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Payslip — {{ $site['name'] }}</title>
    <style>
        @page { size: A4 portrait; margin: 14mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "Hind Siliguri", Arial, sans-serif; color: #111; font-size: 13px; background: #eee; }
        .bar { padding: 10px; text-align: center; background: #fff; border-bottom: 1px solid #ddd; }
        .bar button { padding: 8px 18px; font-size: 15px; cursor: pointer; }
        .sheet { width: 210mm; min-height: 297mm; margin: 10px auto; background: #fff; padding: 16mm; page-break-after: always; }
        .head { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #111; padding-bottom: 10px; margin-bottom: 14px; }
        .head img { height: 48px; }
        h1 { font-size: 20px; margin: 0; letter-spacing: 1px; }
        .muted { color: #555; }
        .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 4px 24px; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th, td { border: 1px solid #ccc; padding: 6px 8px; text-align: left; }
        th { background: #f3f3f3; }
        td.r, th.r { text-align: right; }
        .net { font-size: 18px; font-weight: 800; text-align: right; margin: 10px 0 40px; }
        .sign { display: flex; justify-content: space-between; margin-top: 50px; }
        .sign div { border-top: 1px solid #111; width: 30%; text-align: center; padding-top: 4px; }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; min-height: auto; } }
    </style>
</head>
<body>
    <div class="bar"><button onclick="window.print()">🖨 Print {{ $slips->count() }} payslip(s)</button></div>
    @php($m = fn ($v) => '৳'.number_format((float) $v, 2))
    @foreach ($slips as $p)
        @php($e = $p->employee)
        <div class="sheet">
            <div class="head">
                <div>
                    @include('print.brand', ['name' => $site['name'], 'logo' => $site['logo'] ?? null, 'brandTag' => 'b', 'brandStyle' => 'font-size: 20px'])
                    <div class="muted">{{ $site['address'] }} @if ($site['phone']) · {{ $site['phone'] }}@endif</div>
                </div>
                <div style="text-align: right"><h1>PAYSLIP</h1><div>{{ $p->run->label() }}</div></div>
            </div>
            <div class="grid">
                <div><b>Name:</b> {{ $e?->name }}</div><div><b>Employee ID:</b> {{ $e?->employee_code }}</div>
                <div><b>Designation:</b> {{ $e?->designation?->name ?? '—' }}</div><div><b>Department:</b> {{ $e?->department?->name ?? '—' }}</div>
                <div><b>Working days:</b> {{ $p->working_days }}</div><div><b>Present:</b> {{ (float) $p->present_days }} · <b>Paid leave:</b> {{ (float) $p->paid_leave_days }} · <b>Absent:</b> {{ (float) $p->absent_days }}</div>
                <div><b>Paid by:</b> {{ ucfirst($e?->salary_method ?? 'cash') }} {{ $e?->salary_account }}</div><div><b>Status:</b> {{ \App\Models\Payslip::PAY_STATES[$p->payState()][0] }}</div>
            </div>
            <table>
                <thead><tr><th>Earnings</th><th class="r">Amount</th><th>Deductions</th><th class="r">Amount</th></tr></thead>
                <tbody>
                    <tr><td>Basic salary</td><td class="r">{{ $m($p->basic) }}</td><td>Absence ({{ (float) $p->absent_days }} days)</td><td class="r">{{ $m($p->absence_deduction) }}</td></tr>
                    <tr><td>Allowances</td><td class="r">{{ $m($p->allowances) }}</td><td>Advance / loan installment</td><td class="r">{{ $m($p->advance_deduction) }}</td></tr>
                    <tr><td>Overtime ({{ (float) $p->overtime_hours }} h)</td><td class="r">{{ $m($p->overtime_amount) }}</td><td>Other</td><td class="r">{{ $m($p->other_deduction) }}</td></tr>
                    <tr><td>Bonus @if ($p->bonus_note)<span class="muted">— {{ $p->bonus_note }}</span>@endif</td><td class="r">{{ $m($p->bonus) }}</td>
                        @if ((float) $p->late_deduction)<td>Late ({{ $p->late_count }} days)</td><td class="r">{{ $m($p->late_deduction) }}</td>@else<td></td><td></td>@endif</tr>
                    @if ((float) $p->commission)<tr><td>Commission @if ($p->commission_note)<span class="muted">— {{ $p->commission_note }}</span>@endif</td><td class="r">{{ $m($p->commission) }}</td><td></td><td></td></tr>@endif
                    <tr><th>Gross</th><th class="r">{{ $m($p->gross) }}</th><th>Total deductions</th><th class="r">{{ $m($p->deductions()) }}</th></tr>
                </tbody>
            </table>
            <div class="net">Net pay: {{ $m($p->net) }}</div>
            @if ($p->payments->isNotEmpty())
                <table>
                    <thead><tr><th>Paid on</th><th>Paid by</th><th>Reference</th><th class="r">Amount</th></tr></thead>
                    <tbody>
                        @foreach ($p->payments as $pay)
                            <tr><td>{{ $pay->paid_on->format('d M Y') }}</td><td>{{ \App\Models\SalaryPayment::METHODS[$pay->method] ?? $pay->method }}</td><td>{{ $pay->reference ?: '—' }}</td><td class="r">{{ $m($pay->amount) }}</td></tr>
                        @endforeach
                        <tr><th colspan="3">Paid {{ $p->due() > 0 ? '· still due '.$m($p->due()) : 'in full' }}</th><th class="r">{{ $m($p->paid_amount) }}</th></tr>
                    </tbody>
                </table>
            @endif
            @if ($p->note)<p><b>Note:</b> {{ $p->note }}</p>@endif
            <div class="sign"><div>Prepared by</div><div>Approved by</div><div>Received by</div></div>
            @include('print.powered', ['gap' => '24px'])
        </div>
    @endforeach
</body>
</html>
