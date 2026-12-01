@php
    $r = $this->report();
    $sum = $r->summary();
    $money = fn ($v) => '৳' . number_format((float) $v);
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.') . '%';
    $tables = [
        'By source' => [$r->bySource(), ['source' => 'Source', 'orders' => 'Orders', 'sales' => 'Sales', 'delivered' => 'Delivered', 'returned' => 'Returned', 'cancelled' => 'Cancelled', 'return_rate' => 'Return %']],
        'Landing pages' => [$r->byLanding(), ['landing' => 'Landing page', 'visits' => 'Visits', 'orders' => 'Orders', 'conversion' => 'Conversion', 'sales' => 'Sales', 'delivered' => 'Delivered']],
        'Top products' => [$r->byProduct(), ['product' => 'Product', 'qty' => 'Qty sold', 'orders' => 'Orders', 'sales' => 'Sales']],
        'Couriers (by send date)' => [$r->byCourier(), ['courier' => 'Courier', 'sent' => 'Sent', 'delivered' => 'Delivered', 'returned' => 'Returned', 'in_transit' => 'In transit', 'return_rate' => 'Return %', 'cod_due' => 'COD (delivered)', 'cod_received' => 'COD received', 'fees' => 'Courier fees']],
        'Staff' => [$r->byStaff(), ['staff' => 'Staff', 'manual_orders' => 'Manual orders', 'manual_sales' => 'Manual sales', 'calls' => 'Calls logged', 'confirmed' => 'Confirmed', 'cancelled' => 'Cancelled']],
    ];
    $moneyCols = ['sales', 'cod_due', 'cod_received', 'fees', 'manual_sales'];
    $pctCols = ['return_rate', 'conversion'];
    $profit = $r->profit();
    $tables['Expenses by category'] = [$r->expensesByCategory(), ['category' => 'Category', 'entries' => 'Entries', 'amount' => 'Amount']];
    $moneyCols[] = 'amount';
    $daily = $r->daily();
    $maxSales = max(1, $daily->max('sales'));
@endphp

<x-filament-panels::page>
    <div>{{ $this->form }}</div>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
        @foreach ([
            ['Orders', number_format($sum['orders']), $sum['cancelled'] . ' cancelled'],
            ['Sales', $money($sum['sales']), 'Avg order ' . $money($sum['avg_order'])],
            ['Delivered', number_format($sum['delivered']), $money($sum['delivered_sales'])],
            ['Return rate', $pct($sum['return_rate']), $sum['returned'] . ' returned'],
        ] as [$label, $value, $hint])
            <x-filament::section>
                <div style="font-size:.875rem;opacity:.7">{{ $label }}</div>
                <div style="margin-top:.25rem;font-size:1.5rem;font-weight:600">{{ $value }}</div>
                <div style="margin-top:.25rem;font-size:.75rem;opacity:.65">{{ $hint }}</div>
            </x-filament::section>
        @endforeach
    </div>

    <x-filament::section heading="Profit & expenses (delivered orders)">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:1rem">
            @foreach ([
                ['Revenue', $profit['revenue'], 'Delivered products + delivery charge'],
                ['Product cost', -$profit['cogs'], 'Current cost price × qty'],
                ['Courier fees', -$profit['courier_fees'], 'Delivered + returned parcels'],
                ['Gross profit', $profit['gross_profit'], 'Before expenses'],
                ['Expenses', -$profit['expenses'], 'From Expenses menu'],
                ['Net profit', $profit['net_profit'], 'Gross profit − expenses'],
                ['Stock purchased', $profit['purchases'], 'Received purchases (not an expense)'],
            ] as [$label, $value, $hint])
                <div>
                    <div style="font-size:.85rem;opacity:.7">{{ $label }}</div>
                    <div style="font-size:1.35rem;font-weight:600;color:{{ in_array($label, ['Gross profit', 'Net profit'], true) ? ($value >= 0 ? '#15803D' : '#B91C1C') : 'inherit' }}">{{ $value < 0 ? '−' : '' }}{{ $money(abs($value)) }}</div>
                    <div style="font-size:.75rem;opacity:.6">{{ $hint }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <x-filament::section heading="Daily sales">
        @if ($daily->sum('orders') === 0)
            <p style="font-size:.875rem;opacity:.65">No orders in this period.</p>
        @else
            <div style="display:flex;align-items:flex-end;gap:2px;height:160px" role="img" aria-label="Daily sales bar chart">
                @foreach ($daily as $d)
                    <div style="flex:1;border-radius:3px 3px 0 0;background:rgb(var(--primary-500));height:{{ max(1, round($d['sales'] / $maxSales * 100)) }}%"
                         title="{{ $d['date'] }}: {{ $money($d['sales']) }} · {{ $d['orders'] }} orders"></div>
                @endforeach
            </div>
            <div style="display:flex;justify-content:space-between;font-size:.75rem;opacity:.65;margin-top:.25rem">
                <span>{{ $daily->first()['date'] }}</span><span>{{ $daily->last()['date'] }}</span>
            </div>
        @endif
    </x-filament::section>

    @foreach ($tables as $title => [$rows, $cols])
        <x-filament::section :heading="$title" collapsible>
            @if ($rows->isEmpty())
                <p style="font-size:.875rem;opacity:.65">No data in this period.</p>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;font-size:.875rem;border-collapse:collapse">
                        <thead>
                            <tr style="border-bottom:1px solid rgba(127,127,127,.3);opacity:.75">
                                @foreach ($cols as $key => $label)
                                    <th style="padding:.5rem .75rem;font-weight:500;text-align:{{ $loop->first ? 'left' : 'right' }}">{{ $label }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr style="border-bottom:1px solid rgba(127,127,127,.15)">
                                    @foreach ($cols as $key => $label)
                                        <td style="padding:.5rem .75rem;{{ $loop->first ? 'font-weight:500' : 'text-align:right;font-variant-numeric:tabular-nums' }}">
                                            @if (in_array($key, $moneyCols, true))
                                                {{ $money($row[$key]) }}
                                            @elseif (in_array($key, $pctCols, true))
                                                {{ $pct($row[$key]) }}
                                            @else
                                                {{ is_numeric($row[$key]) ? number_format($row[$key]) : $row[$key] }}
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
