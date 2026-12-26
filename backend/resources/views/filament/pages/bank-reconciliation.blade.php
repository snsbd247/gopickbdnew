@php
    use Illuminate\Support\Carbon;
    $s = $this->summary();
    $work = $this->canWork();
    $p = $this->preview();
    $d = fn ($v) => Carbon::parse($v)->format('d M Y');
    $sg = fn ($v) => \App\Filament\Pages\BankReconciliation::signed((float) $v);
    $m = fn ($v) => \App\Filament\Pages\BankReconciliation::money((float) $v);
    $accounts = $this->accounts();
    $pick = fn (string $k, string $label, string $none = 'Not in the file') => new \Illuminate\Support\HtmlString('<label class="nr-field"><span class="nr-empty">'.e($label).'</span><select wire:model.live="map.'.$k.'" class="nr-select"><option value="">'.e($none).'</option>'
        .collect($p['cols'])->map(fn ($c, $i) => '<option value="'.$i.'">'.e($c).'</option>')->implode('').'</select></label>');
@endphp
<x-filament-panels::page>
    <div class="nr-br">
        <div class="nr-card nr-br-bar">
            <label class="nr-field"><span class="nr-empty">Account</span>
                <select wire:model.live="account" class="nr-select">@foreach ($accounts as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></label>
            <div class="nr-br-btns">
                @if ($work && $s['to'])<button type="button" wire:click="auto" wire:loading.attr="disabled" class="nr-chip">Match again</button>@endif
                @if ($s['to'])<button type="button" onclick="window.print()" class="nr-chip">🖨 Print</button>@endif
                @if ($work && ! $p)
                    <label class="nr-br-up"><x-filament::icon icon="heroicon-o-arrow-up-tray" /><span wire:loading.remove wire:target="file">Upload statement</span><span wire:loading wire:target="file">Reading…</span>
                        <input type="file" wire:model="file" accept=".csv,.txt,.xlsx" aria-label="Upload statement"></label>
                @endif
            </div>
            @error('file')<p class="nr-br-err" role="alert">{{ $message }}</p>@enderror
        </div>

        <div class="nr-br-print"><b>{{ \App\Support\Brand::name() }}</b><br>Bank reconciliation — {{ $accounts[$this->account] ?? '' }}@if ($s['to']), {{ $d($s['to']) }}@endif</div>

        @if ($p)
            <form wire:submit="import" class="nr-card nr-br-map">
                <h3>Which column is which?</h3>
                <p class="nr-empty">{{ $p['name'] }}. Next time this is remembered for this account.</p>
                <div class="nr-br-grid">
                    {{ $pick('date', 'Date', 'Choose…') }}
                    <label class="nr-field"><span class="nr-empty">Date is written as</span><select wire:model.live="map.order" class="nr-select"><option value="dmy">Day / month / year</option><option value="mdy">Month / day / year</option></select></label>
                    {{ $pick('desc', 'Description') }}
                    <label class="nr-field"><span class="nr-empty">Amount is in</span><select wire:model.live="map.mode" class="nr-select"><option value="two">Two columns (out and in)</option><option value="one">One column</option></select></label>
                    @if (($this->map['mode'] ?? 'two') === 'two')
                        {{ $pick('out', 'Money out (withdrawal, debit)') }}
                        {{ $pick('in', 'Money in (deposit, credit)') }}
                    @else
                        {{ $pick('amount', 'Amount', 'Choose…') }}
                        {{ $pick('type', 'In or out (Dr/Cr)', 'Minus sign shows it') }}
                    @endif
                    {{ $pick('balance', 'Balance') }}
                    <label class="nr-field"><span class="nr-empty">Balance at the end</span><input type="number" step="0.01" wire:model="closing" class="nr-select" placeholder="From the statement"></label>
                </div>
                @if ($p['count'])
                    <p class="nr-br-found"><b>{{ number_format($p['count']) }} lines</b>, {{ $d($p['from']) }} to {{ $d($p['to']) }}. In {{ $m($p['in']) }}, out {{ $m($p['out']) }}.</p>
                    <div class="nr-table-wrap"><table class="nr-table nr-br-t"><thead><tr><th>Date</th><th>Description</th><th class="r">Amount</th></tr></thead><tbody>
                        @foreach ($p['lines'] as $l)<tr><td>{{ $d($l['date']) }}</td><td class="tx">{{ $l['desc'] }}</td><td class="r">{{ $sg($l['amount']) }}</td></tr>@endforeach
                    </tbody></table></div>
                    @if ($p['full'])<p class="nr-br-err">Only the first 5,000 rows are read. Upload the rest as another file.</p>@endif
                @else
                    <p class="nr-br-err" role="alert">No transaction found with these columns. Check the date and amount.</p>
                @endif
                <div class="nr-br-btns" style="margin-top:14px">
                    <x-filament::button type="submit" :disabled="! $p['count']" wire:target="import">Add and match</x-filament::button>
                    <x-filament::button color="gray" type="button" wire:click="cancelUpload">Cancel</x-filament::button>
                </div>
            </form>
        @endif

        @if (! $s['to'])
            @if (! $p)
                <div class="nr-card">
                    <h3>No statement yet</h3>
                    <p class="nr-empty">Download the statement from your bank's website or app as CSV or Excel, then upload it here. Lines that are already in your books match by themselves: same amount, up to 3 days apart.</p>
                    <p class="nr-empty">Balance in your books today: <b>{{ $m($s['book']) }}</b></p>
                </div>
            @endif
        @else
            <div class="nr-stats nr-stats-4">
                @foreach ([
                    ['Bank says', $s['bank'] === null ? '—' : $m($s['bank']), $s['bank'] === null ? 'no balance in the statement' : 'on '.$d($s['to']), 'blue'],
                    ['Books say', $m($s['book']), 'on '.$d($s['to']), 'purple'],
                    ['Not in books', number_format($s['bank_open']->count()), $sg($s['bank_open']->sum('amount')), $s['bank_open']->count() ? 'yellow' : 'green'],
                    ['Not in bank', number_format($s['book_open']->count()), $sg($s['book_open']->sum('amount')), $s['book_open']->count() ? 'yellow' : 'green'],
                ] as [$label, $value, $hint, $tone])
                    <div class="nr-stat nr-tone-{{ $tone }}"><div class="nr-stat-body"><div class="nr-stat-label">{{ $label }}</div><div class="nr-stat-value">{{ $value }}</div><div class="nr-stat-hint">{{ $hint }}</div></div></div>
                @endforeach
            </div>

            @if ($s['bank'] !== null)
                <div class="nr-card">
                    <table class="nr-table nr-br-sum">
                        <tbody>
                            <tr><td>Balance in your books</td><td class="r">{{ $m($s['book']) }}</td></tr>
                            <tr><td>In the bank, not in your books</td><td class="r">{{ $sg($s['bank_open']->sum('amount')) }}</td></tr>
                            <tr><td>In your books, not in the bank</td><td class="r">{{ $sg(-$s['book_open']->sum('amount')) }}</td></tr>
                            @if (abs($s['gap']) > 0.009)<tr><td>Difference from before {{ $d($s['from']) }}</td><td class="r">{{ $sg($s['gap']) }}</td></tr>@endif
                            <tr class="end"><td>Bank balance</td><td class="r">{{ $m($s['bank']) }}</td></tr>
                        </tbody>
                    </table>
                    @if (abs($s['gap']) > 0.009)
                        <p class="nr-br-note">The two balances were already different when your first statement starts. Correct the opening balance of this account, or upload older statements.</p>
                    @elseif ($s['bank_open']->isEmpty() && $s['book_open']->isEmpty())
                        <p class="nr-br-ok">Everything matches.</p>
                    @endif
                </div>
            @endif

            <div class="nr-card">
                <h3>In the bank, not in your books ({{ $s['bank_open']->count() }})</h3>
                @if ($s['bank_open']->isEmpty())
                    <p class="nr-empty">Nothing left.</p>
                @else
                    <table class="nr-table nr-br-t">
                        <thead><tr><th>Date</th><th>Description</th><th class="r">Amount</th>@if ($work)<th class="act"></th>@endif</tr></thead>
                        <tbody>
                            @foreach ($s['bank_open']->take(200) as $b)
                                <tr wire:key="b{{ $b->id }}">
                                    <td>{{ $b->line_date->format('d M Y') }}</td><td class="tx">{{ $b->description ?: '—' }}</td><td class="r"><b>{{ $sg($b->amount) }}</b></td>
                                    @if ($work)
                                        <td class="act">
                                            <button type="button" class="nr-chip" wire:click="mountAction('match', { line: {{ $b->id }} })">Match</button>
                                            <button type="button" class="nr-chip" wire:click="quick({{ $b->id }})" wire:loading.attr="disabled" wire:confirm="Save {{ $sg($b->amount) }} as {{ $b->amount < 0 ? 'a bank charge' : 'bank interest' }}?">{{ $b->amount < 0 ? 'Bank charge' : 'Interest' }}</button>
                                            <button type="button" class="nr-chip" wire:click="mountAction('entry', { line: {{ $b->id }} })">Other…</button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @if ($s['bank_open']->count() > 200)<p class="nr-empty">Showing the first 200.</p>@endif
                @endif
            </div>

            <div class="nr-card">
                <h3>In your books, not in the bank ({{ $s['book_open']->count() }})</h3>
                <p class="nr-empty">Cheques not cashed yet, money still on the way, or an entry in the wrong account.</p>
                @if ($s['book_open']->isNotEmpty())
                    <table class="nr-table nr-br-t">
                        <thead><tr><th>Date</th><th>Entry</th><th class="r">Amount</th></tr></thead>
                        <tbody>@foreach ($s['book_open']->take(200) as $l)<tr wire:key="l{{ $l->id }}"><td>{{ $d($l->date) }}</td><td class="tx">{{ $l->text ?: '—' }}<span class="sub">{{ $l->entry_no }}</span></td><td class="r"><b>{{ $sg($l->amount) }}</b></td></tr>@endforeach</tbody>
                    </table>
                    @if ($s['book_open']->count() > 200)<p class="nr-empty">Showing the first 200.</p>@endif
                @endif
            </div>

            <details class="nr-card nr-br-more" wire:ignore.self>
                <summary>Matched lines</summary>
                <table class="nr-table nr-br-t">
                    <thead><tr><th>Date</th><th>Bank and books</th><th class="r">Amount</th>@if ($work)<th class="act"></th>@endif</tr></thead>
                    <tbody>
                        @forelse ($this->matched() as $b)
                            <tr wire:key="m{{ $b->id }}"><td>{{ $b->line_date->format('d M Y') }}</td>
                                <td class="tx">{{ $b->description ?: '—' }}<span class="sub">{{ $b->matches->map(fn ($x) => $x->journalLine?->entry?->entry_no.' '.mb_strimwidth((string) $x->journalLine?->entry?->narration, 0, 60, '…'))->implode(' + ') }}{{ $b->matches->first()?->is_auto ? ' · automatic' : '' }}</span></td>
                                <td class="r">{{ $sg($b->amount) }}</td>@if ($work)<td class="act"><button type="button" class="nr-chip" wire:click="unmatch({{ $b->id }})">Undo</button></td>@endif</tr>
                        @empty
                            <tr><td colspan="4" class="nr-empty">No matched lines.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </details>

            <details class="nr-card nr-br-more" wire:ignore.self>
                <summary>Uploaded statements</summary>
                <table class="nr-table nr-br-t">
                    <thead><tr><th>Period</th><th>File</th><th class="r">Balance</th>@if ($work)<th class="act"></th>@endif</tr></thead>
                    <tbody>
                        @foreach ($this->statements() as $st)
                            <tr wire:key="s{{ $st->id }}"><td>{{ $st->date_from->format('d M Y') }} – {{ $st->date_to->format('d M Y') }}</td><td class="tx">{{ $st->file_name }}<span class="sub">{{ $st->lines_count }} lines · {{ $st->creator?->name }}, {{ $st->created_at->format('d M Y') }}</span></td>
                                <td class="r">{{ $st->closing_balance === null ? '—' : $m($st->closing_balance) }}</td>@if ($work)<td class="act"><button type="button" class="nr-chip" wire:click="mountAction('deleteStatement', { id: {{ $st->id }} })">Delete</button></td>@endif</tr>
                        @endforeach
                    </tbody>
                </table>
            </details>
        @endif
    </div>
</x-filament-panels::page>
