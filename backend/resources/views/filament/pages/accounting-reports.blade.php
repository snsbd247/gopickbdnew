@php
    $d = $this->data();
    $m = fn ($v) => ($v < 0 ? '(' : '').'৳'.number_format(abs((float) $v), 2).($v < 0 ? ')' : '');
    $asOfOnly = in_array($r, ['bs', 'tb'], true);
@endphp
<x-filament-panels::page>
    <style>
        .nr-acc-print { display: none; }
        @media print {
            .fi-sidebar, .fi-topbar, .nr-acc-controls, .fi-header { display: none !important; }
            .fi-main { padding: 0 !important; }
            .nr-acc-print { display: block; margin-bottom: 8px; }
        }
        .nr-acc td.r, .nr-acc th.r { text-align: right; white-space: nowrap; }
        .nr-acc tr.sum td { font-weight: 700; border-top: 2px solid #e5e7eb; }
        .nr-acc tr.grand td { font-weight: 800; font-size: 15px; border-top: 2px solid #111; }
        .nr-acc h4 { font-weight: 700; margin: 14px 0 6px; }
    </style>

    <div class="nr-acc-controls nr-toolbar" style="flex-wrap: wrap; gap: 8px">
        @foreach (\App\Filament\Pages\AccountingReports::REPORTS as $k => $label)
            <button type="button" wire:click="$set('r', '{{ $k }}')" class="nr-chip {{ $r === $k ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($r !== 'aging')
        <div class="nr-acc-controls nr-card" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: end">
            @if (in_array($r, ['ledger', 'cash'], true))
                <label class="nr-field" style="min-width: 260px">
                    <span class="nr-empty">Account</span>
                    <select wire:model.live="account" class="nr-select">
                        @foreach ($this->accountOptions() as $id => $label)
                            <option value="{{ $id }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @unless ($asOfOnly)
                <label class="nr-field"><span class="nr-empty">From</span><input type="date" wire:model.live="from" class="nr-select"></label>
            @endunless
            <label class="nr-field"><span class="nr-empty">{{ $asOfOnly ? 'As of' : 'To' }}</span><input type="date" wire:model.live="to" class="nr-select"></label>
            @unless ($asOfOnly)
                <div style="display: flex; gap: 6px; flex-wrap: wrap">
                    @foreach (['month' => 'This month', 'last_month' => 'Last month', 'fy' => 'This financial year', 'last_fy' => 'Last financial year'] as $p => $label)
                        <button type="button" wire:click="preset('{{ $p }}')" class="nr-chip">{{ $label }}</button>
                    @endforeach
                </div>
            @endunless
            <button type="button" onclick="window.print()" class="nr-chip" style="margin-left: auto">🖨 Print</button>
        </div>
    @endif

    <div class="nr-card nr-acc">
        <div class="nr-acc-print">
            @include('print.brand', ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'brandTag' => 'b', 'brandImgClass' => 'nr-print-logo'])
            {{ \App\Filament\Pages\AccountingReports::REPORTS[$r] }}
            ({{ $asOfOnly ? 'as of '.$to : $from.' to '.$to }})
        </div>

        @switch($r)
            @case('pl')
                <table class="nr-table" style="width: 100%">
                    <tbody>
                        <tr><td colspan="2"><h4>Income</h4></td></tr>
                        @forelse ($d['income'] as $x)
                            <tr><td>{{ $x->account->name }}</td><td class="r">{{ $m($x->amount) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="nr-empty">No income in this period.</td></tr>
                        @endforelse
                        <tr class="sum"><td>Total income</td><td class="r">{{ $m($d['total_income']) }}</td></tr>
                        <tr><td colspan="2"><h4>Cost of goods sold</h4></td></tr>
                        @foreach ($d['cogs'] as $x)
                            <tr><td>{{ $x->account->name }}</td><td class="r">{{ $m($x->amount) }}</td></tr>
                        @endforeach
                        <tr class="sum"><td>Gross profit</td><td class="r">{{ $m($d['gross']) }}</td></tr>
                        <tr><td colspan="2"><h4>Operating expenses</h4></td></tr>
                        @forelse ($d['expenses'] as $x)
                            <tr><td>{{ $x->account->name }}</td><td class="r">{{ $m($x->amount) }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="nr-empty">No expenses in this period.</td></tr>
                        @endforelse
                        <tr class="sum"><td>Total expenses</td><td class="r">{{ $m($d['total_expenses']) }}</td></tr>
                        <tr class="grand"><td>Net {{ $d['net'] >= 0 ? 'profit' : 'loss' }}</td><td class="r">{{ $m($d['net']) }}</td></tr>
                    </tbody>
                </table>
                @break

            @case('bs')
                <div class="nr-grid-2">
                    <table class="nr-table" style="width: 100%">
                        <tbody>
                            <tr><td colspan="2"><h4>Assets</h4></td></tr>
                            @foreach ($d['assets'] as $x)
                                <tr><td>{{ $x->account->name }}</td><td class="r">{{ $m($x->amount) }}</td></tr>
                            @endforeach
                            <tr class="grand"><td>Total assets</td><td class="r">{{ $m($d['total_assets']) }}</td></tr>
                        </tbody>
                    </table>
                    <table class="nr-table" style="width: 100%">
                        <tbody>
                            <tr><td colspan="2"><h4>Liabilities</h4></td></tr>
                            @foreach ($d['liabilities'] as $x)
                                <tr><td>{{ $x->account->name }}</td><td class="r">{{ $m($x->amount) }}</td></tr>
                            @endforeach
                            <tr class="sum"><td>Total liabilities</td><td class="r">{{ $m($d['total_liabilities']) }}</td></tr>
                            <tr><td colspan="2"><h4>Equity</h4></td></tr>
                            @foreach ($d['equity'] as $x)
                                <tr><td>{{ $x->account->name }}</td><td class="r">{{ $m($x->amount) }}</td></tr>
                            @endforeach
                            <tr><td>Profit / loss not yet closed</td><td class="r">{{ $m($d['earnings']) }}</td></tr>
                            <tr class="sum"><td>Total equity</td><td class="r">{{ $m($d['total_equity']) }}</td></tr>
                            <tr class="grand"><td>Liabilities + equity</td><td class="r">{{ $m($d['total_liabilities'] + $d['total_equity']) }}</td></tr>
                        </tbody>
                    </table>
                </div>
                @if (abs($d['total_assets'] - $d['total_liabilities'] - $d['total_equity']) > 0.01)
                    <p class="nr-empty" style="color: #b91c1c">The two sides differ — check opening balances.</p>
                @endif
                @break

            @case('tb')
                <p class="nr-empty" style="margin-bottom: 8px">Accountant's view. In plain words: <b>Debit</b> = money into cash/bank, money spent (expenses), payments to suppliers · <b>Credit</b> = money out of cash/bank, income earned (sales), amounts owed.</p>
                <table class="nr-table" style="width: 100%">
                    <thead><tr><th>Code</th><th>Account</th><th class="r">Debit</th><th class="r">Credit</th></tr></thead>
                    <tbody>
                        @forelse ($d['rows'] as $x)
                            <tr><td class="nr-mono">{{ $x->account->code }}</td><td>{{ $x->account->name }}</td>
                                <td class="r">{{ $x->debit ? $m($x->debit) : '' }}</td><td class="r">{{ $x->credit ? $m($x->credit) : '' }}</td></tr>
                        @empty
                            <tr><td colspan="4" class="nr-empty">No entries yet.</td></tr>
                        @endforelse
                        <tr class="grand"><td colspan="2">Total {!! abs($d['debit'] - $d['credit']) < 0.01 ? \App\Filament\Support\Ui::pill('Balanced', 'green')->toHtml() : \App\Filament\Support\Ui::pill('Not balanced', 'red')->toHtml() !!}</td>
                            <td class="r">{{ $m($d['debit']) }}</td><td class="r">{{ $m($d['credit']) }}</td></tr>
                    </tbody>
                </table>
                @break

            @case('ledger')
            @case('cash')
                @if ($d)
                    @php
                        // সহজ ভাষা (মালিক 2026-12-04): ক্যাশ/ব্যাংকে In (জমা) / Out (খরচ), আয়ে Earned, খরচে Spent।
                        // যেদিকে ব্যালেন্স বাড়ে সেই কলাম আগে; নিচে ছোট করে হিসাবের শব্দ (Debit/Credit)।
                        $w = $d['acc']->sideWords();
                        $sides = $d['acc']->isDebitNature() ? ['debit', 'credit'] : ['credit', 'debit'];
                    @endphp
                    <table class="nr-table" style="width: 100%">
                        <thead><tr><th>Date</th><th>Voucher</th><th>Details</th>
                            @foreach ($sides as $sd)<th class="r">{{ $w[$sd] }}<span class="nr-sub-line muted" style="font-weight: 400">{{ ucfirst($sd) }}</span></th>@endforeach
                            <th class="r">Balance</th></tr></thead>
                        <tbody>
                            <tr><td colspan="5"><b>Opening balance</b></td><td class="r"><b>{{ $m($d['opening']) }}</b></td></tr>
                            @forelse ($d['rows'] as $x)
                                <tr>
                                    <td>{{ \Carbon\Carbon::parse($x->entry_date)->format('M j, Y') }}</td>
                                    <td class="nr-mono">{{ $x->entry_no }}</td>
                                    <td>{{ $x->narration }}@if ($x->memo)<span class="nr-sub-line muted">{{ $x->memo }}</span>@endif</td>
                                    @foreach ($sides as $sd)<td class="r">{{ (float) $x->{$sd} ? $m($x->{$sd}) : '' }}</td>@endforeach
                                    <td class="r">{{ $m($x->balance) }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="nr-empty">No entries in this period.</td></tr>
                            @endforelse
                            <tr class="grand"><td colspan="3">Closing balance</td>@foreach ($sides as $sd)<td class="r">{{ $m($d[$sd]) }}</td>@endforeach<td class="r">{{ $m($d['closing']) }}</td></tr>
                        </tbody>
                    </table>
                @else
                    <p class="nr-empty">Choose an account.</p>
                @endif
                @break

            @case('aging')
                @foreach (['receivable' => 'COD due from couriers (delivered, money not received)', 'payable' => 'Due to suppliers (received purchases not fully paid)'] as $k => $title)
                    <h4>{{ $title }}</h4>
                    <table class="nr-table" style="width: 100%; margin-bottom: 18px">
                        <thead><tr><th>{{ $k === 'receivable' ? 'Courier' : 'Supplier' }}</th>
                            @foreach (\App\Services\Accounting\AccountingReports::BUCKETS as $b)<th class="r">{{ $b }}</th>@endforeach
                            <th class="r">Total</th></tr></thead>
                        <tbody>
                            @forelse ($d[$k] as $x)
                                <tr><td>{{ $x->name }}@isset($x->count)<span class="nr-sub-line muted">{{ $x->count }} parcels</span>@endisset</td>
                                    @foreach ($x->buckets as $v)<td class="r">{{ $v ? $m($v) : '' }}</td>@endforeach
                                    <td class="r"><b>{{ $m($x->total) }}</b></td></tr>
                            @empty
                                <tr><td colspan="6" class="nr-empty">Nothing due.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                @endforeach
                @break
        @endswitch
    </div>
</x-filament-panels::page>
