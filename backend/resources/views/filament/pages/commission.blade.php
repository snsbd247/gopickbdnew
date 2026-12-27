@php
    use App\Filament\Support\Ui;
    use App\Models\CommissionRule;
    $rules = $this->ruleList();
    $rows = $this->rows();
    $edit = $this->editable();
    $label = \Illuminate\Support\Carbon::parse($month.'-01')->format('F Y');
@endphp
<x-filament-panels::page>
    @if (\App\Services\Hrm\Commissions::salesOn())
    <div class="nr-card">
        <div class="nr-card-head"><h3>Rules</h3><span class="muted">Every rule that covers a person is added together</span></div>
        @if ($rules->isEmpty())
            <p class="nr-empty">No rules yet. Add one, for example 2% of each person's POS sales, or ৳2,000 when sales reach ৳100,000.</p>
        @else
            <table class="nr-table nr-cm-table" style="width: 100%">
                <thead><tr><th>Rule</th><th>Pays</th><th>Sales counted</th><th>Who</th><th>Status</th>@if ($edit)<th></th>@endif</tr></thead>
                <tbody>
                    @foreach ($rules as $r)
                        <tr wire:key="rule-{{ $r->id }}">
                            <td><b>{{ $r->name }}</b></td>
                            <td data-l="Pays">{{ $r->summary() }}</td>
                            <td data-l="Sales counted">{{ collect($r->sourceKeys())->map(fn ($s) => CommissionRule::SOURCES[$s])->implode(', ') }}</td>
                            <td data-l="Who">{{ $this->who($r) }}</td>
                            <td data-l="Status">{!! Ui::pill($r->is_active ? 'In use' : 'Off', $r->is_active ? 'green' : 'gray')->toHtml() !!}</td>
                            @if ($edit)<td class="r" style="white-space: nowrap">{{ ($this->editRuleAction)(['id' => $r->id]) }} <span style="margin-left: 10px">{{ ($this->deleteRuleAction)(['id' => $r->id]) }}</span></td>@endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
    @endif

    <div class="nr-card">
        <div class="nr-card-head nr-rt-bar">
            <button type="button" wire:click="shiftMonth(-1)" class="nr-chip" aria-label="Previous month">‹</button>
            <h3 style="margin: 0">{{ $label }}</h3>
            <button type="button" wire:click="shiftMonth(1)" class="nr-chip" aria-label="Next month" @disabled($month >= now()->format('Y-m'))>›</button>
            <span class="muted" style="margin-left: auto">Total commission <b>{{ Ui::money($rows->sum('amount')) }}</b></span>
        </div>
        @if ($rows->isEmpty())
            <p class="nr-empty">No staff with a login. Link a login in HR → Employees → Edit → Admin login, so their sales can be counted.</p>
        @else
            <table class="nr-table nr-cm-table" style="width: 100%">
                <thead><tr><th>Employee</th><th class="r">Orders</th><th class="r">Sales</th><th class="r">Returned</th><th class="r">Counted</th><th class="r">Commission</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr wire:key="cm-{{ $r['employee']->id }}">
                            <td><b>{{ $r['employee']->name }}</b><span class="nr-sub-line muted">{{ $r['employee']->employee_code }}</span></td>
                            <td class="r" data-l="Orders">{{ $r['orders'] }}</td>
                            <td class="r" data-l="Sales">{{ Ui::money($r['sales']) }}</td>
                            <td class="r" data-l="Returned">{{ Ui::money($r['returns']) }}</td>
                            <td class="r" data-l="Counted">{{ Ui::money($r['net']) }}</td>
                            <td class="r" data-l="Commission"><b>{{ Ui::money($r['amount']) }}</b>
                                @foreach ($r['lines'] as [$name, $amount])<span class="nr-sub-line muted">{{ $name }} {{ Ui::money($amount) }}</span>@endforeach</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p class="nr-empty" style="margin-top: 10px">Sales are counted in the month they were delivered or handed over, after discount, without delivery charge and VAT. Returns come off in the month they came back. The commission goes into the payroll when you run or rebuild the month; you can still change it there while it is a draft.</p>
    </div>
</x-filament-panels::page>
