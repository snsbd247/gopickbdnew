@php
    use App\Filament\Support\Ui;
    use App\Models\ProductSerial;
    $rows = $this->results();
@endphp
<x-filament-panels::page>
    <form wire:submit="search" class="nr-card nr-wc-bar">
        <input type="search" wire:model="term" class="nr-wc-input" autofocus autocomplete="off"
            placeholder="Scan or type a serial number, the customer's phone, or the invoice (order) number">
        <button type="submit" class="nr-ol-btn solid"><x-filament::icon icon="heroicon-o-magnifying-glass" />Check</button>
    </form>

    @if ($q !== '')
        <div class="nr-card">
            @if ($rows->isEmpty())
                <p class="nr-empty">Nothing found for “{{ $q }}”. Only products with a warranty (or a serial number) are shown.</p>
            @else
                <div style="overflow-x:auto">
                <table class="nr-table" style="width:100%">
                    <thead><tr><th>Product</th><th>Serial</th><th>Invoice</th><th>Customer</th><th>Sold</th><th>Warranty</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        @php
                            $s = $r['serial']; $o = $r['order'];
                            $open = $s ? $s->claims()->whereIn('status', App\Models\WarrantyClaim::OPEN)->first()
                                : ($r['item'] ? App\Models\WarrantyClaim::where('order_item_id', $r['item']->id)->whereIn('status', App\Models\WarrantyClaim::OPEN)->first() : null);
                        @endphp
                        <tr>
                            <td><b>{{ $r['name'] }}</b></td>
                            <td class="nr-mono">{!! $s ? e($s->serial).'<br>'.Ui::pill(ProductSerial::STATUSES[$s->status] ?? $s->status, ProductSerial::TONES[$s->status] ?? 'gray')->toHtml() : '—' !!}</td>
                            <td>@if ($o)<a href="{{ App\Filament\Resources\OrderResource::getUrl('view', ['record' => $o]) }}">{{ $o->order_no }}</a>@else — @endif</td>
                            <td>{{ $o?->name ?? '—' }}<br><span class="nr-empty">{{ $o?->phone }}</span></td>
                            <td style="white-space:nowrap">{{ ($s?->sold_at ?? $o?->created_at)?->format('j M Y') ?? '—' }}</td>
                            <td>{!! Ui::pill($r['state'][0], $r['state'][1])->toHtml() !!}</td>
                            <td style="white-space:nowrap">
                                @if ($open)
                                    <a class="nr-chip" href="{{ App\Filament\Resources\WarrantyClaimResource::getUrl() }}">{{ $open->claim_no }}: {{ App\Models\WarrantyClaim::STATUSES[$open->status] }}</a>
                                @elseif ((! $s || $s->status === ProductSerial::SOLD) && $o && App\Support\Permissions::can('warranty', 'create'))
                                    <button type="button" class="nr-chip" wire:click="mountAction('claim', {{ json_encode($s ? ['serial' => $s->id] : ['item' => $r['item']->id]) }})">New claim</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
            @endif
        </div>
    @else
        <div class="nr-card"><p class="nr-empty">Warranty starts on the delivery day (shop sale: the sale day). Products without a serial number are checked by the invoice date.</p></div>
    @endif
</x-filament-panels::page>
