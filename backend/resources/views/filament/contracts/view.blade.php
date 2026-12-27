@php
    use App\Filament\Support\Ui;
    use App\Models\Contract;
    $c = $this->record->loadMissing('customer', 'vehicles');
    $bills = $c->bills()->get();
    $due = $bills->sum(fn ($b) => $b->due());
@endphp
<x-filament-panels::page>
    @if ($c->endingSoon())<div class="nr-gr-alert">This contract ends on {{ $c->ends_on->format('d M Y') }}. Change the end date to renew it.</div>@endif
    <div class="nr-tk-grid">
        <div class="nr-card" style="min-width:0">
            <h3 class="nr-ap-h">Bills</h3>
            @if ($bills->isEmpty())
                <p class="nr-empty">No bill yet.{{ $c->next_bill_on ? ' The first one is made by itself on '.$c->next_bill_on->format('d M Y').'.' : '' }}</p>
            @else
                <table class="nr-table nr-cm-table" style="width:100%">
                    <thead><tr><th>Bill</th><th>Invoices</th><th class="r">Amount</th><th class="r">Due</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($bills as $b)
                            @php($d = $b->due())
                            <tr wire:key="b{{ $b->id }}">
                                <td><b>{{ $b->bill_no }}</b><span class="nr-sub-line muted">{{ $b->period() }}</span></td>
                                <td data-l="Invoices">{{ $c->kind === 'garage' ? count($b->order_ids).' job cards' : $b->orders()->pluck('order_no')->implode(', ') }}</td>
                                <td class="r" data-l="Amount">{{ Ui::money($b->amount) }}</td>
                                <td class="r" data-l="Due">{!! $d > 0 ? '<b>'.e(Ui::money($d)).'</b>' : Ui::pill('Paid', 'green')->toHtml() !!}</td>
                                <td class="r"><div style="display:flex;gap:.5rem;justify-content:flex-end;align-items:center"><a class="nr-link" href="{{ route('admin.contracts.bill', $b->id) }}" target="_blank" rel="noopener">Print</a>@if ($this->canPay($b)){{ ($this->payAction)(['id' => $b->id]) }}@endif</div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">{{ $c->title }}</h3><div>{!! Ui::pill(...Contract::STATES[$c->status])->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Customer</dt><dd>{{ $c->customer->name }}<br><a class="nr-link" href="tel:{{ $c->customer->phone }}">{{ $c->customer->phone }}</a></dd>
                    <dt>Billed</dt><dd>{{ $c->kind === 'garage' ? 'All job cards' : Ui::money($c->amount) }}, {{ lcfirst(Contract::EVERY[$c->every_months]) }}</dd>
                    <dt>Time</dt><dd>{{ $c->starts_on->format('d M Y') }} – {{ $c->ends_on?->format('d M Y') ?? 'no end' }}</dd>
                    <dt>Next bill</dt><dd>{{ $c->next_bill_on?->format('d M Y') ?? '—' }}</dd>
                    <dt>Due on bills</dt><dd>{{ Ui::money($due) }}</dd>
                </dl>
                @if ($c->note)<p class="muted" style="white-space:pre-line">{{ $c->note }}</p>@endif
            </div>
            @if ($c->kind === 'garage')
                <div class="nr-card"><h3 class="nr-ap-h">Vehicles</h3>
                    @forelse ($c->vehicles as $v)<p style="margin:.2rem 0"><a class="nr-link" href="{{ \App\Filament\Resources\VehicleResource::getUrl('view', ['record' => $v->id]) }}">{{ $v->plate }}</a> <span class="muted">{{ $v->title() }}</span></p>@empty<p class="nr-empty">No vehicle added. Press Edit to add.</p>@endforelse
                </div>
            @endif
        </aside>
    </div>
</x-filament-panels::page>
