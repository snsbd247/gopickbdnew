@php
    use App\Filament\Support\StockItemSelect;
    use App\Filament\Support\Ui;
    $l = $this->location();
@endphp
<x-filament-panels::page>
    <form wire:submit="search" class="nr-card nr-wc-bar">
        <input type="search" wire:model="q" class="nr-wc-input" autocomplete="off" @if (! $l) autofocus @endif
            placeholder="Product name, SKU or barcode — or scan the sticker of a shelf">
        <button type="submit" class="nr-ol-btn solid"><x-filament::icon icon="heroicon-o-magnifying-glass" />Find</button>
    </form>

    @if ($l)
        <div class="nr-card">
            <div class="nr-loc-head">
                <span class="nr-loc-code">{{ $l->code }}</span>
                <span><b>{{ $l->place() }}</b><small>{{ $l->warehouse?->name }}{{ $l->note ? ' · '.$l->note : '' }}</small></span>
            </div>
            @if ($this->canPlace())
                <form wire:submit="placeProduct" class="nr-wc-bar" style="margin: .9rem 0">
                    <input type="text" wire:model="add" class="nr-wc-input" autofocus autocomplete="off" data-loc-add placeholder="Scan products to put them on this shelf">
                    <button type="submit" class="nr-ol-btn"><x-filament::icon icon="heroicon-o-plus" />Put here</button>
                </form>
            @endif
            @php($rows = $this->onShelf($l))
            @forelse ($rows as $r)
                <div class="nr-loc-row" wire:key="pl-{{ $r->id }}">
                    <div>{!! Ui::thumb($r->product->mainImage?->path, $r->product->name, $r->variant ? StockItemSelect::variantLabel($r->variant) : $r->product->sku) !!}</div>
                    @unless ($r->is_main)<span class="nr-pill nr-pill-gray">Extra place</span>@endunless
                    @if ($this->canPlace())
                        <button type="button" class="nr-chip" wire:click="removeProduct({{ $r->id }})" wire:confirm="Take this product off the shelf list? The stock does not change.">Remove</button>
                    @endif
                </div>
            @empty
                <p class="nr-empty">Nothing is kept here yet.</p>
            @endforelse
        </div>
    @elseif ($q !== '')
        @php($found = $this->results())
        @forelse ($found as $i => $r)
            <div class="nr-card nr-loc-hit" wire:key="hit-{{ $r['product']->id }}-{{ $i }}">
                <div>{!! Ui::thumb($r['product']->mainImage?->path, $r['product']->name, $r['variant'] ?: $r['product']->sku) !!}</div>
                <div class="nr-loc-places">
                    @forelse ($r['places'] as $p)
                        <div>
                            @if ($p['warehouse'])<small class="wh">{{ $p['warehouse'] }}</small>@endif
                            @forelse ($p['locs'] as $loc)
                                <button type="button" class="nr-loc-tag {{ $loop->first ? 'main' : '' }}" wire:click="openShelf({{ $loc->id }})"><b>{{ $loc->code }}</b><small>{{ $loc->place() }}</small></button>
                            @empty
                                <span class="nr-pill st-pending">No shelf set</span>
                            @endforelse
                            <span class="stk">Stock: <b>{{ $p['stock'] }}</b></span>
                        </div>
                    @empty
                        <span class="nr-pill nr-pill-gray">Not in stock, no shelf set</span>
                    @endforelse
                </div>
            </div>
        @empty
            <div class="nr-card"><p class="nr-empty">Nothing found for “{{ $q }}”.</p></div>
        @endforelse
    @else
        <div class="nr-card"><p class="nr-empty">Type a product name to see its room, rack and shelf. Scan the sticker of a shelf to see what is kept there{{ $this->canPlace() ? ' and to add products to it' : '' }}.</p></div>
    @endif
</x-filament-panels::page>
