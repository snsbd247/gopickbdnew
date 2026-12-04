@php($types = \App\Models\WalletTransaction::TYPES)
<div class="space-y-3 text-sm">
    <p>Balance: <b>{{ \App\Filament\Support\Ui::money($w->balance) }}</b>
        @isset($statement)
            · <a href="{{ $statement }}" target="_blank" style="color: {{ \App\Services\Theme\ThemeColors::adminBrand() }}; text-decoration: underline">Print statement</a>
        @endisset
    </p>
    <table class="nr-table" style="width: 100%">
        <thead><tr><th>When</th><th>What</th><th class="r">Amount</th><th class="r">Balance</th></tr></thead>
        <tbody>
            @forelse ($tx as $t)
                <tr>
                    <td>{{ $t->created_at?->format('M j, Y h:i A') }}<span class="nr-sub-line muted">{{ $t->creator?->name ?? 'System' }}</span></td>
                    <td>{{ $types[$t->type] ?? $t->type }}@if ($t->note)<span class="nr-sub-line muted">{{ $t->note }}</span>@endif</td>
                    <td class="r"><b style="color: {{ $t->amount > 0 ? '#15803d' : '#b91c1c' }}">{{ $t->amount > 0 ? '+' : '−' }}৳{{ number_format(abs((float) $t->amount), 2) }}</b></td>
                    <td class="r">৳{{ number_format((float) $t->balance_after, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="nr-empty">No transactions yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
