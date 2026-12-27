@php
    use App\Filament\Support\Ui;
    use App\Models\Lead;
    $l = $this->record->loadMissing('owner', 'customer', 'quotation');
    $can = \App\Support\Permissions::can('crm', 'edit') && $l->isOpen();
    $kinds = ['call' => ['Call', 'blue'], 'note' => ['Note', 'amber'], 'stage' => ['Stage', 'gray']];
@endphp
<x-filament-panels::page>
    @if ($l->isOpen() && $l->next_call_at?->isPast())<div class="nr-gr-alert">The call planned for {{ $l->next_call_at->format('j M, g:i A') }} is not written yet.</div>@endif
    <div class="nr-tk-grid">
        <div style="min-width:0;display:grid;gap:1.2rem">
            @if ($l->isOpen())
                <div class="nr-card" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center"><span class="nr-empty">Stage</span>
                    @foreach (Lead::OPEN as $s)<button type="button" class="nr-chip {{ $l->stage === $s ? 'is-active' : '' }}" aria-pressed="{{ $l->stage === $s ? 'true' : 'false' }}" wire:click="stage('{{ $s }}')" @disabled(! $can || $l->stage === $s)>{{ Lead::STAGES[$s][0] }}</button>@endforeach
                </div>
            @endif
            <div class="nr-card" style="min-width:0">
                <h3 class="nr-ap-h">Calls and notes</h3>
                @forelse ($l->notes()->with('author')->limit(200)->get() as $n)
                    <div wire:key="n{{ $n->id }}" style="padding:.65rem 0;border-top:1px solid #EEE4EA">
                        <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">{!! Ui::pill(...$kinds[$n->kind])->toHtml() !!}<b>{{ $n->author?->name ?? 'System' }}</b><span class="muted">{{ $n->created_at->format('j M Y, g:i A') }}</span></div>
                        <p style="white-space:pre-line;margin-top:.3rem;overflow-wrap:anywhere">{{ $n->body }}</p>
                    </div>
                @empty<p class="nr-empty">Nothing written yet. Press "Write a call" after you talk.</p>@endforelse
            </div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Lead</h3><div>{!! Ui::pill(...Lead::STAGES[$l->stage])->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Mobile</dt><dd><a href="tel:{{ $l->phone }}">{{ $l->phone }}</a></dd>
                    @if ($l->company)<dt>Company</dt><dd>{{ $l->company }}</dd>@endif
                    @if ($l->email)<dt>Email</dt><dd>{{ $l->email }}</dd>@endif
                    @if ($l->address)<dt>Address</dt><dd>{{ $l->address }}</dd>@endif
                    <dt>Wants</dt><dd>{{ $l->interest ?: '—' }}</dd>
                    <dt>About</dt><dd>{{ $l->value > 0 ? Ui::money($l->value) : '—' }}</dd>
                    <dt>Came from</dt><dd>{{ Lead::SOURCES[$l->source] ?? $l->source }}</dd>
                    <dt>Next call</dt><dd>{{ $l->next_call_at?->format('j M Y, g:i A') ?? '—' }}</dd>
                    <dt>Who follows up</dt><dd>{{ $l->owner?->name ?? '—' }}</dd>
                    @if ($l->lost_reason)<dt>Why lost</dt><dd>{{ $l->lost_reason }}</dd>@endif
                    @if ($l->customer && \App\Filament\Resources\CustomerResource::canAccess())<dt>Customer</dt><dd><a href="{{ \App\Filament\Resources\CustomerResource::getUrl('view', ['record' => $l->customer_id]) }}">{{ $l->customer->name }}</a></dd>@endif
                    @if ($l->quotation)<dt>Quotation</dt><dd>@if (\App\Filament\Resources\QuotationResource::canAccess())<a href="{{ \App\Filament\Resources\QuotationResource::getUrl('index', ['q' => $l->quotation->quote_no]) }}">{{ $l->quotation->quote_no }}</a>@else{{ $l->quotation->quote_no }}@endif · {{ \App\Models\Quotation::STATES[$l->quotation->state()][0] }}</dd>@endif
                </dl>
            </div>
            @if ($l->note)<div class="nr-card"><h3 class="nr-ap-h">Note</h3><p style="white-space:pre-line">{{ $l->note }}</p></div>@endif
        </aside>
    </div>
</x-filament-panels::page>
