@php
    use App\Filament\Support\Ui;
    $parcels = $this->parcels();
    $today = $this->today();
@endphp
<x-filament-panels::page>
    <div class="nr-rd-stats">
        <div class="nr-card"><span>On hand</span><b>{{ $parcels->count() }}</b></div>
        <div class="nr-card"><span>Delivered today</span><b>{{ $today['delivered'] }}</b></div>
        <div class="nr-card"><span>Cash to give the office</span><b>{{ Ui::money($this->cash()) }}</b></div>
        <div class="nr-card"><span>My fee this month</span><b>{{ Ui::money($this->feeThisMonth()) }}</b></div>
    </div>

    <div class="nr-rd-list">
        @forelse ($parcels as $s)
            @php $o = $s->order; @endphp
            <div class="nr-card nr-rd-item">
                <div class="nr-rd-top">
                    <b>{{ $o?->order_no }}</b>
                    @if ($s->attempts > 0)
                        {!! Ui::pill('Tried '.$s->attempts.'×', 'amber')->toHtml() !!}
                    @endif
                    <span class="nr-rd-cod">{{ (float) $s->cod_amount > 0 ? 'Collect '.Ui::money((float) $s->cod_amount) : 'Paid' }}</span>
                </div>
                <div class="nr-rd-name">{{ $o?->name }} · <a href="tel:{{ $o?->phone }}">{{ $o?->phone }}</a></div>
                <div class="nr-rd-addr">{{ $o?->address }}</div>
                <div class="nr-rd-items">{{ $o?->items->map(fn ($i) => $i->product_name.($i->variant_label ? ' ('.$i->variant_label.')' : '').' × '.\App\Support\Qty::fmt($i->qty))->implode(', ') }}</div>
                @if ($s->rider_note)
                    <div class="nr-rd-note">{{ $s->rider_note }}</div>
                @endif
                <div class="nr-rd-actions">
                    {{ ($this->deliveredAction)(['id' => $s->id]) }}
                    {{ ($this->failedAction)(['id' => $s->id]) }}
                    {{ ($this->returnedAction)(['id' => $s->id]) }}
                </div>
            </div>
        @empty
            <div class="nr-card nr-empty">No parcels with you right now.</div>
        @endforelse
    </div>
</x-filament-panels::page>
