<x-filament-panels::page>
    @if (! $vendor)
        <div class="rounded-xl bg-white p-6 shadow-sm">This login is not linked to a shop.</div>
    @else
        @if ($vendor->status !== 'approved')
            <div class="rounded-xl p-4 text-sm" style="background:#FEF3C7;color:#78350F">
                <b>Your shop is waiting for approval.</b> You can fill in your shop profile now. Products can be added once the shop approves you.
                @if ($vendor->admin_note)<br>Note from the shop: {{ $vendor->admin_note }}@endif
            </div>
        @endif

        <div class="grid gap-4" style="grid-template-columns: repeat(auto-fill, minmax(210px, 1fr))">
            @foreach ($cards as [$label, $value, $hint])
                <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5">
                    <div class="text-xs font-medium text-gray-500">{{ $label }}</div>
                    <div class="mt-1 text-2xl font-bold" style="color:{{ \App\Services\Theme\ThemeColors::brand() }}">{{ $value }}</div>
                    <div class="mt-1 text-xs text-gray-400">{{ $hint }}</div>
                </div>
            @endforeach
        </div>

        <div class="rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold">Recent orders</h2>
                <a href="{{ \App\Filament\Vendor\Resources\OrderItemResource::getUrl() }}" class="text-sm" style="color:{{ \App\Services\Theme\ThemeColors::brand() }}">All orders →</a>
            </div>
            <table class="nr-table" style="width:100%">
                <thead><tr><th>Order</th><th>Item</th><th class="r">Qty</th><th class="r">Amount</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($recent as $i)
                        <tr>
                            <td>{{ $i->order?->order_no }}<span class="nr-sub-line muted">{{ $i->created_at?->format('d M Y') }}</span></td>
                            <td>{{ $i->product_name }}@if ($i->variant_label)<span class="nr-sub-line muted">{{ $i->variant_label }}</span>@endif</td>
                            <td class="r">{{ method_exists($i, 'qtyLabel') ? $i->qtyLabel() : $i->qty }}</td>
                            <td class="r">{{ \App\Filament\Support\Ui::money($i->line_total) }}</td>
                            <td>{{ $statuses[$i->order?->status] ?? $i->order?->status }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="nr-empty">No orders yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
