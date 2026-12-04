@php($m = fn ($v) => (float) $v ? '৳'.number_format((float) $v, 2) : '')
<div class="space-y-3 text-sm">
    <div class="flex flex-wrap gap-x-6 gap-y-1">
        <span><b>Date:</b> {{ $e->entry_date->format('M j, Y') }}</span>
        <span><b>Type:</b> {{ \App\Models\JournalEntry::TYPES[$e->type] ?? $e->type }}</span>
        @if ($e->creator)<span><b>By:</b> {{ $e->creator->name }}</span>@endif
        @if ($e->source_type)<span><b>From:</b> {{ class_basename($e->source_type) }} #{{ $e->source_id }}</span>@endif
    </div>
    @if ($e->narration)<p>{{ $e->narration }}</p>@endif
    <table class="nr-table" style="width: 100%">
        <thead><tr><th>Account</th><th>Memo</th><th class="r">Debit</th><th class="r">Credit</th></tr></thead>
        <tbody>
            @foreach ($e->lines as $l)
                <tr>
                    <td>{{ $l->account?->label() }}@if ($l->supplier)<span class="nr-sub-line muted">{{ $l->supplier->name }}</span>@endif</td>
                    <td>{{ $l->memo }}</td>
                    {{-- টাকার নিচে সহজ ভাষা: ক্যাশে In/Out, আয়ে Earned, খরচে Spent --}}
                    <td class="r">{{ $m($l->debit) }}@if ((float) $l->debit && $l->account)<span class="nr-sub-line muted">{{ $l->account->sideWords()['debit'] }}</span>@endif</td>
                    <td class="r">{{ $m($l->credit) }}@if ((float) $l->credit && $l->account)<span class="nr-sub-line muted">{{ $l->account->sideWords()['credit'] }}</span>@endif</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot><tr><th colspan="2">Total</th><th class="r">{{ $m($e->lines->sum('debit')) }}</th><th class="r">{{ $m($e->lines->sum('credit')) }}</th></tr></tfoot>
    </table>
</div>
