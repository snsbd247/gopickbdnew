@php
    use App\Filament\Support\Ui;
    [$from, $to] = $this->range();
    $sum = $this->summary();
@endphp
<x-filament-panels::page>
    <div class="nr-card nr-vm-bar">
        <label>Month <input type="month" wire:model.live="month" class="nr-vm-month"></label>
        <span class="nr-empty">{{ $from->format('M j') }} – {{ $to->format('M j, Y') }} · Seller BIN: <b>{{ $this->bin() ?? 'not set (Settings → General → VAT Mushak)' }}</b></span>
        <button type="button" class="nr-ol-btn" onclick="window.print()" style="margin-left:auto"><x-filament::icon icon="heroicon-o-printer" />Print</button>
    </div>
    @unless ($this->vatOn())
        <div class="nr-card nr-vm-warn">VAT is off (Accounting → Accounting settings → VAT). Sales show 0 VAT until it is turned on.</div>
    @endunless

    <div class="nr-rd-stats">
        <div class="nr-card"><span>Sales (excl. VAT) · {{ $sum['sales_count'] }}</span><b>{{ Ui::money($sum['sales_value']) }}</b></div>
        <div class="nr-card"><span>VAT on sales (output)</span><b>{{ Ui::money($sum['output_vat']) }}</b></div>
        <div class="nr-card"><span>VAT on purchases (input) · {{ $sum['purchase_count'] }}</span><b>{{ Ui::money($sum['input_vat']) }}</b></div>
        <div class="nr-card"><span>{{ $sum['payable'] >= 0 ? 'VAT to pay' : 'Extra input VAT (carry forward)' }}</span><b>{{ Ui::money(abs($sum['payable'])) }}</b></div>
    </div>

    <div class="nr-vm-tabs">
        @foreach (['summary' => 'Return figures (Mushak 9.1)', 'sales' => 'Sales register (Mushak 6.2)', 'purchases' => 'Purchase register (Mushak 6.1)'] as $k => $label)
            <button type="button" wire:click="$set('tab', '{{ $k }}')" @class(['nr-vm-tab', 'is-on' => $tab === $k])>{{ $label }}</button>
        @endforeach
    </div>

    <div class="nr-card">
        @if ($tab === 'summary')
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Mushak 9.1</th><th class="r">Value</th><th class="r">VAT</th></tr></thead>
                <tbody>
                    <tr><td>Part 3 — Supplies (sales), standard rate</td><td class="r">{{ Ui::money($sum['sales_value']) }}</td><td class="r">{{ Ui::money($sum['output_vat']) }}</td></tr>
                    <tr><td>Part 4 — Purchases with input VAT</td><td class="r">{{ Ui::money($sum['purchase_value']) }}</td><td class="r">{{ Ui::money($sum['input_vat']) }}</td></tr>
                    <tr><td><b>Net VAT {{ $sum['payable'] >= 0 ? 'payable' : '(input more than output)' }}</b></td><td></td><td class="r"><b>{{ Ui::money($sum['payable']) }}</b></td></tr>
                </tbody>
            </table>
            <p class="nr-empty" style="margin-top:.7rem">Figures to fill in the monthly return on the NBR VAT portal. Sales = orders delivered this month; purchases = purchases received this month (enter the VAT and supplier invoice on each purchase).</p>
        @elseif ($tab === 'sales')
            <div class="nr-card-head"><h3>Sales register</h3><button type="button" class="nr-ol-btn" wire:click="csv('sales')"><x-filament::icon icon="heroicon-o-arrow-down-tray" />CSV</button></div>
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Date</th><th>Invoice</th><th>Buyer</th><th>BIN</th><th class="r">Value</th><th class="r">VAT</th><th class="r">Delivery</th><th class="r">Total</th></tr></thead>
                <tbody>
                    @forelse ($this->sales() as $r)
                        <tr><td>{{ $r['date']?->format('M j') }}</td><td>{{ $r['no'] }}</td><td>{{ $r['buyer'] }}</td><td>{{ $r['bin'] ?? '—' }}</td>
                            <td class="r">{{ Ui::money($r['value']) }}</td><td class="r">{{ Ui::money($r['vat']) }}</td><td class="r">{{ Ui::money($r['delivery']) }}</td><td class="r">{{ Ui::money($r['total']) }}</td></tr>
                    @empty
                        <tr><td colspan="8" class="nr-empty">No delivered sales this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @else
            <div class="nr-card-head"><h3>Purchase register</h3><button type="button" class="nr-ol-btn" wire:click="csv('purchases')"><x-filament::icon icon="heroicon-o-arrow-down-tray" />CSV</button></div>
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Date</th><th>Purchase</th><th>Supplier invoice</th><th>Supplier</th><th>BIN</th><th class="r">Value</th><th class="r">VAT</th><th class="r">Total</th></tr></thead>
                <tbody>
                    @forelse ($this->purchases() as $r)
                        <tr><td>{{ $r['date']?->format('M j') }}</td><td>{{ $r['no'] }}</td><td>{{ $r['invoice'] ?? '—' }}</td><td>{{ $r['supplier'] }}</td><td>{{ $r['bin'] ?? '—' }}</td>
                            <td class="r">{{ Ui::money($r['value']) }}</td><td class="r">{{ Ui::money($r['vat']) }}</td><td class="r">{{ Ui::money($r['total']) }}</td></tr>
                    @empty
                        <tr><td colspan="8" class="nr-empty">No purchases received this month.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
    </div>
</x-filament-panels::page>
