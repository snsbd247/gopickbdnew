{{-- প্রোডাক্টের ডিটেইলস: ছবি + পরিচয় + দাম, সারাংশের কার্ড, গুদাম ধরে স্টক (v1.35.0) --}}
@php
    $money = fn ($v) => '৳ '.\App\Services\Report\DashboardData::bdt((float) $v);
    $unit = $p->unitLabel();
    $q = fn ($v) => \App\Support\Qty::label((float) $v, $unit);
    $img = $p->mainImage ? \Illuminate\Support\Facades\Storage::disk('public')->url($p->mainImage->path) : asset('images/logo-round.png');
@endphp
<style>
    .np-top { display: grid; grid-template-columns: 120px 1fr; gap: 18px; align-items: start; }
    .np-top img { width: 120px; height: 120px; object-fit: cover; border-radius: 12px; border: 1px solid #efe5ea; background: #fff; }
    .np-name { font-size: 1.25rem; font-weight: 700; line-height: 1.3; }
    .np-sub { color: #6b6470; font-size: .85rem; margin-top: 2px; }
    .np-tags { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; align-items: center; }
    .np-kv { display: flex; flex-wrap: wrap; gap: 4px 18px; margin-top: 10px; font-size: .85rem; }
    .np-kv span b { font-weight: 600; }
    .np-cards { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 12px; margin-top: 16px; }
    .np-card { border: 1px solid #efe5ea; border-radius: 12px; padding: 12px 14px; background: #fff; }
    .np-card .l { font-size: .75rem; color: #6b6470; text-transform: uppercase; letter-spacing: .04em; }
    .np-card .v { font-size: 1.25rem; font-weight: 700; margin-top: 2px; }
    .np-card .s { font-size: .78rem; color: #6b6470; margin-top: 2px; }
    .np-card.green { background: #E6F6EC; border-color: #cdebd8; }
    .np-card.pink { background: #FDECEF; border-color: #f6d5dc; }
    .np-card.violet { background: #EFEBFB; border-color: #ddd5f5; }
    .np-card.blue { background: #E7F1FC; border-color: #cfe2f7; }
    .np-stock { margin-top: 14px; }
    .np-stock table { width: 100%; border-collapse: collapse; font-size: .85rem; }
    .np-stock th { text-align: left; font-size: .72rem; text-transform: uppercase; color: #6b6470; padding: 6px 10px; background: #faf6f8; }
    .np-stock td { padding: 6px 10px; border-top: 1px solid #f1eaee; }
    .np-stock td.n, .np-stock th.n { text-align: right; }
    .dark .np-card, .dark .np-top img { background: #1f1f23; border-color: #3a3a40; }
    .dark .np-stock th { background: #26262b; }
    @media (max-width: 900px) { .np-cards { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (max-width: 520px) { .np-top { grid-template-columns: 80px 1fr; } .np-top img { width: 80px; height: 80px; } }
</style>

<div>
    <div class="np-top">
        <img src="{{ $img }}" alt="">
        <div>
            <div class="np-name nr-bn">{{ $p->getTranslation('name', 'en') }}</div>
            @if ($bn = $p->getTranslation('name', 'bn', false))
                @if ($bn !== $p->getTranslation('name', 'en'))<div class="np-sub nr-bn">{{ $bn }}</div>@endif
            @endif
            <div class="np-tags">
                {!! \App\Filament\Resources\ProductResource::statusPill($p, $x['on_hand']) !!}
                {!! \App\Filament\Resources\ProductResource::categoryPill($p) !!}
                @if ($p->brand)<span class="nr-pill">{{ $p->brand->name }}</span>@endif
                @if ($p->track_serial)<span class="nr-pill nr-pill-violet">Serial numbers</span>@endif
                @if ((int) $p->warranty_months > 0)<span class="nr-pill">Warranty {{ $p->warranty_months }} months</span>@endif
            </div>
            <div class="np-kv">
                <span>Price: {!! \App\Filament\Resources\ProductResource::priceHtml($p) !!}</span>
                @if ($showCost && $p->cost_price !== null)<span>Cost: <b>{{ $money($p->cost_price) }}</b></span>@endif
                @if ($p->sku)<span>SKU: <b>{{ $p->sku }}</b></span>@endif
                @if ($p->barcode)<span>Barcode: <b>{{ $p->barcode }}</b></span>@endif
                @if ($p->variants->isNotEmpty())<span>Variants: <b>{{ $p->variants->count() }}</b></span>@endif
            </div>
        </div>
    </div>

    <div class="np-cards">
        <div class="np-card green">
            <div class="l">In stock</div>
            <div class="v">{{ $q($x['on_hand']) }}</div>
            <div class="s">@if ($showCost && $x['stock_value'] > 0)Worth {{ $money($x['stock_value']) }} at cost @else {{ number_format($x['movements']) }} stock movements @endif</div>
        </div>
        <div class="np-card pink">
            <div class="l">Sold</div>
            <div class="v">{{ $q($x['sold_qty']) }}</div>
            <div class="s">{{ $money($x['sold_amount']) }} · {{ number_format($x['sold_orders']) }} orders
                @if ($x['sold_qty'] > 0)<br>Online {{ $q($x['online_qty']) }} · Shop {{ $q($x['shop_qty']) }}@endif</div>
        </div>
        <div class="np-card violet">
            <div class="l">Last 30 days</div>
            <div class="v">{{ $q($x['sold_30_qty']) }}</div>
            <div class="s">{{ $money($x['sold_30_amount']) }}@if ($x['last_sale']) · last sold {{ $x['last_sale']->diffForHumans() }}@endif</div>
        </div>
        <div class="np-card blue">
            @if ($showCost)
                <div class="l">Bought</div>
                <div class="v">{{ $q($x['bought_qty']) }}</div>
                <div class="s">{{ $money($x['bought_amount']) }} · {{ number_format($x['bought_bills']) }} purchases
                    @if ($x['avg_cost'] !== null)<br>Avg cost {{ $money($x['avg_cost']) }}@endif
                    @if ($x['profit'] !== null) · Profit {{ $money($x['profit']) }}@endif</div>
            @else
                <div class="l">Last sold</div>
                <div class="v" style="font-size:1rem">{{ $x['last_sale']?->format('d M Y') ?? '—' }}</div>
            @endif
        </div>
    </div>

    @if (count($x['stock']) > 0)
        <div class="np-stock">
            <table>
                <thead><tr><th>Warehouse</th>@if ($p->variants->isNotEmpty())<th>Variant</th>@endif<th class="n">Stock</th>@if ($x['track_serial'])<th class="n">Serials in stock</th>@endif</tr></thead>
                <tbody>
                    @foreach ($x['stock'] as $s)
                        <tr><td>{{ $s['warehouse'] }}</td>@if ($p->variants->isNotEmpty())<td>{{ $s['variant'] ?? '—' }}</td>@endif<td class="n"><b>{{ $q($s['qty']) }}</b></td>@if ($x['track_serial'])<td class="n">{{ number_format($s['serials']) }}</td>@endif</tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
