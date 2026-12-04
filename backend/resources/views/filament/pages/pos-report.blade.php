@php
    $d = $this->data();
    $m = fn ($v) => '৳'.number_format((float) $v, 2);
@endphp
<x-filament-panels::page>
    <style>
        .pr-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; }
        .pr-k { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; }
        .pr-k div b { display: block; font-size: 22px; font-weight: 800; }
        .pr td.r, .pr th.r { text-align: right; white-space: nowrap; }
        .pr h4 { font-weight: 700; margin-bottom: 8px; }
    </style>
    {{-- প্রিন্টে উপরে লোগো (না থাকলে নাম), রিপোর্ট আর তারিখ --}}
    <div class="nr-print-only">
        @include('print.brand', ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'brandTag' => 'b', 'brandImgClass' => 'nr-print-logo'])
        <div>POS report · {{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}</div>
    </div>
    <div class="nr-card nr-noprint" style="display: flex; flex-wrap: wrap; gap: 12px; align-items: end">
        <label class="nr-field"><span class="nr-empty">From</span><input type="date" wire:model.live="from" class="nr-select"></label>
        <label class="nr-field"><span class="nr-empty">To</span><input type="date" wire:model.live="to" class="nr-select"></label>
        @foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'month' => 'This month', 'last_month' => 'Last month'] as $p => $label)
            <button type="button" wire:click="preset('{{ $p }}')" class="nr-chip">{{ $label }}</button>
        @endforeach
        <button type="button" onclick="window.print()" class="nr-chip" style="margin-left: auto">🖨 Print</button>
    </div>
    <div class="nr-card pr-k">
        <div><span class="nr-empty">Shop sales</span><b>{{ $m($d['sales']) }}</b><span class="nr-empty">{{ $d['count'] }} bills</span></div>
        <div><span class="nr-empty">Average bill</span><b>{{ $m($d['count'] ? $d['sales'] / $d['count'] : 0) }}</b></div>
        <div><span class="nr-empty">Discount given</span><b>{{ $m($d['discount']) }}</b></div>
        <div><span class="nr-empty">Still due (credit)</span><b style="color: #b91c1c">{{ $m($d['due']) }}</b></div>
        <div><span class="nr-empty">Online (delivered)</span><b>{{ $m($d['online']['sales']) }}</b><span class="nr-empty">{{ $d['online']['count'] }} orders</span></div>
    </div>
    <div class="pr-grid pr">
        <div class="nr-card"><h4>By payment method</h4>
            <table class="nr-table" style="width: 100%"><tbody>
                @forelse ($d['methods'] as $x)
                    <tr><td>{{ \App\Models\OrderPayment::METHODS[$x->method] ?? $x->method }} <span class="nr-empty">({{ $x->n }})</span></td><td class="r">{{ $m($x->total) }}</td></tr>
                @empty <tr><td class="nr-empty">No payments.</td></tr> @endforelse
            </tbody></table></div>
        <div class="nr-card"><h4>By cashier</h4>
            <table class="nr-table" style="width: 100%"><tbody>
                @forelse ($d['cashiers'] as $x)
                    <tr><td>{{ $x->name }} <span class="nr-empty">({{ $x->n }})</span></td><td class="r">{{ $m($x->total) }}</td></tr>
                @empty <tr><td class="nr-empty">No sales.</td></tr> @endforelse
            </tbody></table></div>
        <div class="nr-card"><h4>By counter</h4>
            <table class="nr-table" style="width: 100%"><tbody>
                @forelse ($d['counters'] as $x)
                    <tr><td>{{ $x->name }} <span class="nr-empty">({{ $x->n }})</span></td><td class="r">{{ $m($x->total) }}</td></tr>
                @empty <tr><td class="nr-empty">No sales.</td></tr> @endforelse
            </tbody></table></div>
        <div class="nr-card"><h4>Best sellers in the shop</h4>
            <table class="nr-table" style="width: 100%"><thead><tr><th>Product</th><th class="r">Qty</th><th class="r">Sales</th></tr></thead><tbody>
                @forelse ($d['top'] as $x)
                    <tr><td>{{ $x->product_name }}@if ($x->variant_label)<span class="nr-sub-line muted">{{ $x->variant_label }}</span>@endif</td><td class="r">{{ (int) $x->qty }}</td><td class="r">{{ $m($x->total) }}</td></tr>
                @empty <tr><td colspan="3" class="nr-empty">No sales.</td></tr> @endforelse
            </tbody></table></div>
    </div>
</x-filament-panels::page>
