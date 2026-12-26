{{-- একটা কাজের বিস্তারিত + ইতিহাস (অ্যাডমিনের Task পেজ আর My HR-এর মডাল দুটোতেই) --}}
@php
    use App\Filament\Support\Ui;
    use App\Models\StaffTask;
    $wire ??= null;
@endphp
<div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 12px 22px; align-items: center">
    {!! Ui::pill(StaffTask::STATUSES[$t->status] ?? $t->status, StaffTask::tone($t->status))->toHtml() !!}
    {!! Ui::pill(StaffTask::PRIORITIES[$t->priority] ?? $t->priority, StaffTask::priorityTone($t->priority))->toHtml() !!}
    <span>Given to <b>{{ $t->employee?->name }}</b> <span class="muted">{{ $t->employee?->employee_code }}</span></span>
    <span class="muted">by {{ $t->assigner?->name ?? '—' }} · {{ $t->created_at->format('M j, Y g:i A') }}</span>
    <span style="{{ $t->isOverdue() ? 'color: #b91c1c; font-weight: 700' : '' }}">Finish by {{ $t->due_date?->format('M j, Y') ?? '—' }}@if ($t->isOverdue()) · Overdue @endif</span>
    @if ($t->completed_at)<span style="color: #15803d">Done {{ $t->completed_at->format('M j, Y g:i A') }}</span>@endif
</div>

@if ($wire && $canEdit)
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 8px; align-items: center">
        <span class="muted" style="margin-right: 6px">Change status:</span>
        @foreach (StaffTask::STATUSES as $k => $label)
            <button type="button" wire:click="{{ $wire }}('{{ $k }}')" @disabled($t->status === $k)
                class="nr-ol-btn {{ $t->status === $k ? 'solid' : '' }}" style="padding: 6px 14px">{{ $label }}</button>
        @endforeach
    </div>
@endif

<div class="nr-grid-2">
    <div class="nr-card">
        <div class="nr-card-head"><h3>Details</h3></div>
        <div style="white-space: pre-line; line-height: 1.6">{{ $t->description ?: 'No details.' }}</div>
        @if ($t->attachments)
            <div style="margin-top: 12px; display: flex; flex-wrap: wrap; gap: 8px">
                @foreach ($t->attachments as $f)
                    <a class="nr-od-link" href="{{ \Storage::disk('public')->url($f) }}" target="_blank">📎 {{ basename($f) }}</a>
                @endforeach
            </div>
        @endif
    </div>
    <div class="nr-card">
        <div class="nr-card-head"><h3>History</h3></div>
        <ol style="list-style: none; margin: 0; padding: 0">
            @foreach ($t->events->sortByDesc('id') as $ev)
                <li style="padding: 8px 0; border-bottom: 1px solid rgba(0,0,0,.06)">
                    <div style="font-size: 12px" class="muted">{{ $ev->created_at?->format('M j, Y g:i A') }} · {{ $ev->user?->name ?? 'System' }}</div>
                    <div>
                        @switch($ev->type)
                            @case('created') Gave this task @break
                            @case('status') Status <b>{{ StaffTask::STATUSES[$ev->from_status] ?? $ev->from_status }}</b> → <b>{{ StaffTask::STATUSES[$ev->to_status] ?? $ev->to_status }}</b> @break
                            @case('reassigned') Gave it to someone else @break
                            @case('edited') Edited the task @break
                            @default 💬
                        @endswitch
                        @if ($ev->body)<div style="white-space: pre-line; margin-top: 2px">{{ $ev->body }}</div>@endif
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</div>
