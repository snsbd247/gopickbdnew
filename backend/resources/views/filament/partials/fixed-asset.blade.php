@php
    use App\Filament\Support\Ui;
    use App\Models\FixedAsset;
@endphp
<dl class="nr-od-dl">
    <div><dt>Type</dt><dd>{{ FixedAsset::CATEGORIES[$a->category] ?? $a->category }}</dd></div>
    @if ($a->serial)<div><dt>Serial</dt><dd>{{ $a->serial }}</dd></div>@endif
    <div><dt>With</dt><dd class="nr-bn">{{ $a->employee?->name ?? 'Shop' }}@if (\App\Support\Branches::enabled() && $a->branch) · {{ $a->branch->name }}@endif</dd></div>
    <div><dt>Bought</dt><dd>{{ $a->purchase_date->format('M j, Y') }} — {{ match ($a->bought_with) { FixedAsset::MONEY => 'paid from '.($a->account?->name ?? '—'), FixedAsset::SUPPLIER => 'on credit from '.($a->supplier?->name ?? '—'), default => 'before using this system' } }}</dd></div>
    <div><dt>Price</dt><dd>{{ Ui::money($a->cost) }}</dd></div>
    <div><dt>Life</dt><dd>{{ $a->life_years ? $a->life_years.' years, '.Ui::money($a->salvage).' at the end' : 'No depreciation' }}</dd></div>
    <div><dt>Depreciation</dt><dd>{{ Ui::money($a->accumulated) }}</dd></div>
    @if ($a->isActive())
        <div><dt>Book value</dt><dd><b>{{ Ui::money($a->bookValue()) }}</b></dd></div>
    @else
        <div><dt>{{ FixedAsset::STATES[$a->status][0] }}</dt><dd>{{ $a->disposed_on?->format('M j, Y') }}@if ($a->disposal_amount > 0) for {{ Ui::money($a->disposal_amount) }}@endif
            — {{ ($g = round((float) $a->disposal_amount - $a->bookValue(), 2)) >= 0 ? 'gain' : 'loss' }} {{ Ui::money(abs($g)) }}</dd></div>
    @endif
    @if ($a->due() > 0)<div><dt>Supplier due</dt><dd><b class="nr-due">{{ Ui::money($a->due()) }}</b></dd></div>@endif
    @if ($a->note)<div><dt>Note</dt><dd class="nr-bn" style="white-space:pre-line">{{ $a->note }}</dd></div>@endif
</dl>
@if ($a->payments->isNotEmpty())
    <h4 style="margin:.9rem 0 .4rem;font-weight:700">Paid to supplier</h4>
    <table class="nr-table"><tbody>
        @foreach ($a->payments as $p)<tr><td>{{ $p->paid_on->format('M j, Y') }}</td><td>{{ $p->account?->name }}</td><td class="r">{{ Ui::money($p->amount) }}</td></tr>@endforeach
    </tbody></table>
@endif
@if ($a->depreciations->isNotEmpty() || $a->opening_depreciation > 0)
    <h4 style="margin:.9rem 0 .4rem;font-weight:700">Depreciation in the books</h4>
    <div style="max-height:260px;overflow:auto"><table class="nr-table"><thead><tr><th>Month</th><th class="r">Amount</th></tr></thead><tbody>
        @foreach ($a->depreciations->reverse() as $d)<tr><td>{{ $d->month->format('F Y') }}</td><td class="r">{{ Ui::money($d->amount) }}</td></tr>@endforeach
        @if ($a->opening_depreciation > 0)<tr><td>Before {{ $a->book_date->format('M j, Y') }}</td><td class="r">{{ Ui::money($a->opening_depreciation) }}</td></tr>@endif
    </tbody></table></div>
@endif
