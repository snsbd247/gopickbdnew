@php
    use App\Filament\Support\Ui;
    use App\Services\Emi\Emi;
    $r = $this->record->loadMissing('customer', 'order', 'fines.order');
    $s = $this->status();
    $tone = ['paid' => ['Paid', 'green'], 'partial' => ['Part paid', 'amber'], 'overdue' => ['Late', 'red'], 'due_today' => ['Today', 'amber'], 'upcoming' => ['Coming', 'gray']];
    $fines = $r->fines->keyBy('seq');
    $orderUrl = $r->order && \App\Filament\Resources\OrderResource::canAccess() ? \App\Filament\Resources\OrderResource::getUrl('view', ['record' => $r->order]) : null;
@endphp
<x-filament-panels::page>
    <div class="nr-tk-grid">
        <div style="min-width:0;display:grid;gap:1.2rem">
            <div class="nr-rd-stats">
                <div class="nr-card"><span>Down payment</span><b>{{ Ui::money($r->down_payment) }}</b></div>
                <div class="nr-card"><span>On EMI</span><b>{{ Ui::money($r->financed) }}</b></div>
                <div class="nr-card"><span>Left</span><b>{{ Ui::money($s['due']) }}</b></div>
                <div class="nr-card"><span>Late</span><b>{{ Ui::money($s['overdue']) }}</b></div>
            </div>
            <div class="nr-card" style="min-width:0">
                <table class="nr-table nr-cm-table" style="width:100%">
                    <thead><tr><th>Instalment</th><th class="r">Amount</th><th class="r">Paid</th><th>Status</th><th>Fine</th></tr></thead>
                    <tbody>
                    @forelse ($s['rows'] as $x)
                        @php($f = $fines->get($x['i']->seq))
                        <tr>
                            <td><b>{{ $x['i']->seq }}. {{ $x['i']->due_date->format('d M Y') }}</b></td>
                            <td class="r" data-l="Amount">{{ Ui::money($x['i']->amount) }}</td>
                            <td class="r" data-l="Paid">{{ $x['paid'] > 0 ? Ui::money($x['paid']) : '—' }}</td>
                            <td data-l="Status"><span>{!! Ui::pill(...$tone[$x['state']])->toHtml() !!}</span></td>
                            <td data-l="Fine">
                                @if (! $f)<span>—</span>
                                @elseif ($f->status === 'due')
                                    <span style="display:inline-flex;gap:.4rem;align-items:center;flex-wrap:wrap"><b>{{ Ui::money($f->amount) }}</b>
                                    @if ($this->allowed('edit')){{ ($this->fineAction)(['id' => $f->id]) }}@endif
                                    @if ($this->allowed('delete')){{ ($this->waiveAction)(['id' => $f->id]) }}@endif</span>
                                @else<span>{{ Ui::money($f->amount) }} {{ $f->status === 'paid' ? 'taken ('.$f->order?->order_no.')' : 'forgiven' }}</span>@endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><p class="nr-empty">{{ $s['state'] === 'cancelled' ? 'The bill was cancelled or returned.' : 'No instalments.' }}</p></td></tr>
                    @endforelse
                    </tbody>
                </table>
                <p class="nr-empty" style="margin-top:10px">Money taken from the Due book or the bill also counts here. Payments fill the oldest instalment first.</p>
            </div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Customer</h3><div>{!! Ui::pill(...Emi::STATES[$s['state']])->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Name</dt><dd>{{ $r->customer->name }}</dd>
                    <dt>Mobile</dt><dd><a href="tel:{{ $r->customer->phone }}">{{ $r->customer->phone }}</a></dd>
                    @if ($r->customer_nid)<dt>NID</dt><dd>{{ $r->customer_nid }}</dd>@endif
                    <dt>Bill</dt><dd>@if ($orderUrl)<a href="{{ $orderUrl }}">#{{ $r->order?->order_no }}</a>@else#{{ $r->order?->order_no }}@endif</dd>
                    <dt>Late fine</dt><dd>{{ $r->late_fee > 0 ? Ui::money($r->late_fee).' after '.$r->grace_days.' days' : 'No fine' }}</dd>
                </dl>
            </div>
            <div class="nr-card">
                <h3 class="nr-ap-h">Guarantor</h3>
                @if ($r->guarantor_name)
                    <dl class="nr-gr-dl">
                        <dt>Name</dt><dd>{{ $r->guarantor_name }}{{ $r->guarantor_relation ? ' ('.$r->guarantor_relation.')' : '' }}</dd>
                        @if ($r->guarantor_phone)<dt>Mobile</dt><dd><a href="tel:{{ $r->guarantor_phone }}">{{ $r->guarantor_phone }}</a></dd>@endif
                        @if ($r->guarantor_nid)<dt>NID</dt><dd>{{ $r->guarantor_nid }}</dd>@endif
                        @if ($r->guarantor_address)<dt>Address</dt><dd>{{ $r->guarantor_address }}</dd>@endif
                    </dl>
                @else<p class="nr-empty">No guarantor written.</p>@endif
            </div>
            @if ($r->photos)
                <div class="nr-card"><h3 class="nr-ap-h">Papers</h3>
                    <ul style="display:grid;gap:.4rem">@foreach ($r->photos as $i => $p)<li><a href="{{ route('admin.emi.file', [$r->id, $i]) }}" target="_blank" rel="noopener">Paper {{ $i + 1 }} ({{ strtoupper(pathinfo($p, PATHINFO_EXTENSION)) }})</a></li>@endforeach</ul>
                </div>
            @endif
            @if ($r->note)<div class="nr-card"><h3 class="nr-ap-h">Note</h3><p style="white-space:pre-line">{{ $r->note }}</p></div>@endif
        </aside>
    </div>
</x-filament-panels::page>
