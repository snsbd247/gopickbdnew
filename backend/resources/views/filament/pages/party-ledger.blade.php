@php
    $d = $this->ledger();
    $m = fn ($v) => ($v < 0 ? '(' : '').'৳'.number_format(abs((float) $v), 2).($v < 0 ? ')' : '');
    $isCustomer = $this instanceof \App\Filament\Pages\Ledgers\CustomerLedger;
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
        .nr-acc tr.grand td { font-weight: 800; font-size: 15px; border-top: 2px solid #111; }
    </style>

    <div class="nr-acc-controls nr-card" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: end">
        @if ($isCustomer)
            <label class="nr-field" style="min-width: 200px">
                <span class="nr-empty">Find (phone or name)</span>
                <input type="search" wire:model.live.debounce.400ms="find" class="nr-select" placeholder="01XXXXXXXXX">
            </label>
        @endif
        <label class="nr-field" style="min-width: 260px">
            <span class="nr-empty">{{ $this->partyLabel() }}</span>
            <select wire:model.live="party" class="nr-select">
                <option value="">— Choose —</option>
                @foreach ($this->partyOptions() as $id => $label)
                    <option value="{{ $id }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="nr-field"><span class="nr-empty">From</span><input type="date" wire:model.live="from" class="nr-select"></label>
        <label class="nr-field"><span class="nr-empty">To</span><input type="date" wire:model.live="to" class="nr-select"></label>
        <div style="display: flex; gap: 6px; flex-wrap: wrap">
            @foreach (['month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year', 'all' => 'All time'] as $p => $label)
                <button type="button" wire:click="preset('{{ $p }}')" class="nr-chip">{{ $label }}</button>
            @endforeach
        </div>
        <button type="button" onclick="window.print()" class="nr-chip" style="margin-left: auto">🖨 Print</button>
    </div>

    <div class="nr-card nr-acc">
        <div class="nr-acc-print">
            @include('print.brand', ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'brandTag' => 'b', 'brandImgClass' => 'nr-print-logo'])
            {{ $this->getTitle() }}: {{ $this->partyName() }} ({{ $from }} to {{ $to }})
        </div>

        @if ($d)
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Date</th><th>{{ $isCustomer ? 'Order' : 'PO' }}</th><th>Details</th>
                    <th class="r">{{ $isCustomer ? 'Bill (Debit)' : 'Paid (Debit)' }}</th>
                    <th class="r">{{ $isCustomer ? 'Paid (Credit)' : 'Bill (Credit)' }}</th>
                    <th class="r">Balance</th></tr></thead>
                <tbody>
                    <tr><td colspan="5"><b>Opening balance</b></td><td class="r"><b>{{ $m($d['opening']) }}</b></td></tr>
                    @forelse ($d['rows'] as $x)
                        <tr>
                            <td>{{ $x->date->format('M j, Y') }}</td>
                            <td class="nr-mono">{{ $x->ref }}</td>
                            <td>{{ $x->text }}</td>
                            <td class="r">{{ $x->debit ? $m($x->debit) : '' }}</td>
                            <td class="r">{{ $x->credit ? $m($x->credit) : '' }}</td>
                            <td class="r">{{ $m($x->balance) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="nr-empty">No entries in this period.</td></tr>
                    @endforelse
                    <tr class="grand"><td colspan="3">Closing balance — {{ $this->balanceHint($d['closing']) }}</td>
                        <td class="r">{{ $m($d['debit']) }}</td><td class="r">{{ $m($d['credit']) }}</td><td class="r">{{ $m($d['closing']) }}</td></tr>
                </tbody>
            </table>
        @else
            <p class="nr-empty">Choose a {{ strtolower($this->partyLabel()) }}.</p>
        @endif
    </div>
</x-filament-panels::page>
