@php
    use App\Filament\Support\Ui;
    use App\Models\Loan;
    $l = $this->record->loadMissing('instalments.account', 'account');
    $paid = $l->instalments->whereNotNull('paid_on');
    $next = $l->next();
@endphp
<x-filament-panels::page>
    <div class="nr-tk-grid">
        <div style="min-width:0;display:grid;gap:1.2rem">
            <div class="nr-rd-stats">
                <div class="nr-card"><span>Loan left</span><b>{{ Ui::money($l->left()) }}</b></div>
                <div class="nr-card"><span>Loan paid back</span><b>{{ Ui::money($paid->sum('principal')) }}</b></div>
                <div class="nr-card"><span>Interest paid</span><b>{{ Ui::money($paid->sum('interest')) }}</b></div>
                <div class="nr-card"><span>Interest to come</span><b>{{ Ui::money($l->instalments->whereNull('paid_on')->sum('interest')) }}</b></div>
            </div>
            <div class="nr-card" style="min-width:0">
                <table class="nr-table nr-cm-table" style="width:100%">
                    <thead><tr><th>Instalment</th><th class="r">Loan part</th><th class="r">Interest</th><th class="r">Total</th><th>Status</th></tr></thead>
                    <tbody>
                    @foreach ($l->instalments as $i)
                        <tr wire:key="i{{ $i->id }}">
                            <td><b>{{ $i->seq }}. {{ $i->due_on->format('d M Y') }}</b></td>
                            <td class="r" data-l="Loan part"><span>{{ Ui::money($i->principal) }}</span></td>
                            <td class="r" data-l="Interest"><span>{{ Ui::money($i->interest) }}</span></td>
                            <td class="r" data-l="Total"><span><b>{{ Ui::money($i->total()) }}</b>@if ($i->extra > 0) <span class="muted">with {{ Ui::money($i->extra) }} charge</span>@endif</span></td>
                            <td data-l="Status"><span>{!! ($i->paid_on ? Ui::pill('Paid '.$i->paid_on->format('d M Y'), 'green') : ($i->due_on->lt(today()) ? Ui::pill('Late', 'red') : Ui::pill($i->is($next) ? 'Next' : 'Coming', $i->is($next) ? 'amber' : 'gray')))->toHtml() !!}@if ($i->paid_on && $i->account) <span class="muted">{{ $i->account->name }}</span>@endif</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Loan</h3><div>{!! Ui::pill(...$l->state())->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>{{ $l->is_opening ? 'Left at start' : 'Amount' }}</dt><dd>{{ Ui::money($l->principal) }}</dd>
                    <dt>Interest</dt><dd>{{ rtrim(rtrim(number_format($l->rate, 3), '0'), '.') }}% a year<br><span class="muted">{{ Loan::METHODS[$l->method] }}</span></dd>
                    <dt>{{ $l->is_opening ? 'Counted from' : 'Received' }}</dt><dd>{{ $l->starts_on->format('d M Y') }}@if ($l->account)<br><span class="muted">{{ $l->account->name }}</span>@endif</dd>
                    @if ($l->fee > 0)<dt>Fee</dt><dd>{{ Ui::money($l->fee) }}</dd>@endif
                    @if ($l->reference)<dt>Account no.</dt><dd>{{ $l->reference }}</dd>@endif
                </dl>
            </div>
            @if ($l->note)<div class="nr-card"><h3 class="nr-ap-h">Note</h3><p style="white-space:pre-line">{{ $l->note }}</p></div>@endif
        </aside>
    </div>
</x-filament-panels::page>
