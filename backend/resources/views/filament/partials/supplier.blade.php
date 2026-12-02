@php($money = fn ($v) => \App\Filament\Support\Ui::money($v))
<dl class="nr-od-dl">
    <div><dt>Contact</dt><dd>{{ $s->contact_person ?: '—' }}</dd></div>
    <div><dt>Phone</dt><dd>{{ $s->phone ?: '—' }}</dd></div>
    <div><dt>Email</dt><dd>{{ $s->email ?: '—' }}</dd></div>
    <div><dt>Address</dt><dd class="nr-bn">{{ $s->address ?: '—' }}</dd></div>
    <div><dt>Due</dt><dd><b class="nr-due">{{ $money($s->due()) }}</b></dd></div>
    @if ($s->notes)<div><dt>Notes</dt><dd class="nr-bn">{{ $s->notes }}</dd></div>@endif
</dl>
<h4 style="margin:.9rem 0 .4rem;font-weight:700">Recent purchases</h4>
<table class="nr-table">
    <thead><tr><th>PO</th><th>Date</th><th>Status</th><th class="r">Total</th><th class="r">Due</th></tr></thead>
    <tbody>
        @forelse ($purchases as $p)
            <tr><td>{{ $p->purchase_no }}</td><td>{{ $p->purchase_date?->format('M j, Y') }}</td><td>{{ \App\Models\Purchase::STATUSES[$p->status] ?? $p->status }}</td><td class="r">{{ $money($p->total) }}</td><td class="r">{{ $money($p->due()) }}</td></tr>
        @empty
            <tr><td colspan="5" class="nr-empty">No purchases yet.</td></tr>
        @endforelse
    </tbody>
</table>
