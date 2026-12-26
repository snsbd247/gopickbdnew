@php
    use App\Filament\Support\Ui;
    use App\Models\RepairJob;
    use App\Models\RepairPayment;
    use App\Support\Qty;
    $j = $this->record->loadMissing(['parts', 'payments.receiver:id,name', 'events.user:id,name', 'technician:id,name', 'creator:id,name', 'order', 'soldPiece.product']);
    $b = $this->bill();
    $work = $this->canWork();
@endphp
<x-filament-panels::page>
    <div class="nr-tk-grid">
        <div style="display:grid;gap:1rem;min-width:0">
            <div class="nr-card">
                <h3 class="nr-ap-h">Problem</h3>
                <p style="white-space:pre-line;margin:0">{{ $j->problem }}</p>
                @if ($j->accessories)<p class="nr-empty" style="margin:.6rem 0 0">Received with it: {{ $j->accessories }}</p>@endif
                @if ($j->note)<p class="nr-empty" style="margin:.3rem 0 0">Private note: {{ $j->note }}</p>@endif
            </div>
            <div class="nr-card">
                <h3 class="nr-ap-h">Parts</h3>
                @if ($j->parts->isEmpty())
                    <p class="nr-empty">No parts used.</p>
                @else
                    <div style="overflow-x:auto"><table class="nr-table" style="width:100%">
                        <thead><tr><th>Part</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Total</th>@if ($work)<th></th>@endif</tr></thead>
                        <tbody>@foreach ($j->parts as $p)
                            <tr wire:key="p{{ $p->id }}"><td>{{ $p->name }}</td><td class="r">{{ Qty::label($p->qty, $p->unit) }}</td><td class="r">{{ Ui::money($p->unit_price) }}</td><td class="r">{{ Ui::money($p->total()) }}</td>
                                @if ($work)<td class="r"><button type="button" wire:click="removePart({{ $p->id }})" wire:confirm="Remove this part? It goes back to stock." style="color:#B3261E;font-weight:600;padding:.5rem">Remove</button></td>@endif</tr>
                        @endforeach</tbody>
                    </table></div>
                @endif
            </div>
            <div class="nr-card">
                <h3 class="nr-ap-h">History</h3>
                <div style="overflow-x:auto"><table class="nr-table" style="width:100%"><tbody>
                    @foreach ($j->events as $e)
                        <tr><td style="white-space:nowrap">{{ $e->created_at->format('M j, g:i A') }}</td>
                            <td>@if ($e->to_status && $e->to_status !== $e->from_status){!! Ui::pill(RepairJob::STATES[$e->to_status][0] ?? $e->to_status, RepairJob::STATES[$e->to_status][1] ?? 'gray') !!} @endif{{ $e->note }}</td>
                            <td class="nr-empty">{{ $e->user?->name }}</td></tr>
                    @endforeach
                </tbody></table></div>
            </div>
        </div>
        <aside class="nr-tk-side"><dl>
            <dt>Status</dt><dd>{!! Ui::pill(RepairJob::STATES[$j->status][0], RepairJob::STATES[$j->status][1]) !!} @if ($j->late()){!! Ui::pill('Late', 'red') !!}@endif</dd>
            <dt>Customer</dt><dd>{{ $j->name }}<br><a href="tel:{{ $j->phone }}">{{ $j->phone }}</a></dd>
            <dt>Item</dt><dd>{{ $j->device() }}@if ($j->serial)<br>S/N {{ $j->serial }}@endif @if ($j->in_warranty)<br>{!! Ui::pill('In warranty', 'green') !!}@endif</dd>
            @if ($j->soldPiece)<dt>Sold by us</dt><dd>{{ $j->soldPiece->product?->name }}@if ($j->soldPiece->sold_at)<br>{{ $j->soldPiece->sold_at->format('M j, Y') }}@endif</dd>@endif
            <dt>Technician</dt><dd>{{ $j->technician?->name ?? 'Not chosen' }}</dd>
            <dt>Received</dt><dd>{{ $j->created_at->format('M j, Y g:i A') }}@if ($j->creator) · {{ $j->creator->name }}@endif</dd>
            @if ($j->promised_on)<dt>Ready by</dt><dd>{{ $j->promised_on->format('M j, Y') }}</dd>@endif
            <dt>Estimated cost</dt><dd>{{ $j->estimate ? Ui::money($j->estimate) : '—' }}</dd>
            <dt>Advance</dt><dd>{{ $j->advance() > 0 ? Ui::money($j->advance()) : '—' }}@foreach ($j->payments as $p)<br><span class="nr-empty">{{ $p->created_at->format('M j') }} · {{ $p->amount < 0 ? 'returned ' : '' }}{{ Ui::money(abs($p->amount)) }} · {{ RepairPayment::METHODS[$p->method] ?? $p->method }}</span>@endforeach</dd>
            @if ($j->order)
                <dt>Bill</dt><dd>{{ $j->order->order_no }} · {{ Ui::money((float) $j->order->total) }}<br>{!! $j->order->posDue() > 0 ? Ui::pill('Due '.Ui::money($j->order->posDue()), 'red') : Ui::pill('Paid', 'green') !!}</dd>
            @elseif ($j->isOpen())
                <dt>Bill so far</dt><dd>{{ Ui::money($b['total']) }}</dd>
            @endif
        </dl></aside>
    </div>
</x-filament-panels::page>
