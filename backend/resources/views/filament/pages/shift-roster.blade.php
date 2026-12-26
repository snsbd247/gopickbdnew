@php
    $employees = $this->employees();
    $days = $this->days();
    $shifts = $this->shifts();
    $byId = $shifts->keyBy('id');
    $edit = $this->editable();
    $off = $this->usualOff();
    $leave = $this->onLeave();
    $today = now()->toDateString();
    $tone = fn ($v) => $v === '' ? '' : ($v === 'off' ? 'is-off' : 'is-s'.(((int) $v) % 6));
@endphp
<x-filament-panels::page>
    <div class="nr-card nr-rt-bar">
        <button type="button" wire:click="shift(-1)" class="nr-chip" aria-label="Previous week">‹</button>
        <b>{{ $days[0]->format('M j') }} – {{ $days[6]->format('M j, Y') }}</b>
        <button type="button" wire:click="shift(1)" class="nr-chip" aria-label="Next week">›</button>
        <input type="date" wire:model.live="week" class="nr-select" aria-label="Go to week">
        <span class="nr-rt-keys">
            @foreach ($shifts as $s)<span class="nr-rt-key {{ $tone((string) $s->id) }}">{{ $s->name }} <small>{{ $s->hours() }}</small></span>@endforeach
        </span>
    </div>

    @if ($shifts->isEmpty())
        <div class="nr-card nr-empty">No shifts yet. @if (\App\Filament\Resources\ShiftResource::canAccess())<a class="nr-od-link" href="{{ \App\Filament\Resources\ShiftResource::getUrl() }}">Add your shifts first</a> (for example Morning 08:00–16:00).@else Ask a manager to add the shifts. @endif</div>
    @else
        <div class="nr-card nr-rt" wire:loading.class="is-busy" wire:target="fillWeek, shift">
            <table class="nr-table">
                <thead><tr><th>Employee</th>
                    @foreach ($days as $d)<th class="{{ $d->toDateString() === $today ? 'is-today' : '' }}">{{ $d->format('D') }} <small>{{ $d->format('M j') }}</small></th>@endforeach
                </tr></thead>
                <tbody>
                    @forelse ($employees as $e)
                        <tr wire:key="rt-{{ $e->id }}-{{ $week }}">
                            <td class="who"><b>{{ $e->name }}</b><span class="nr-sub-line muted">{{ $e->designation?->name ?? $e->employee_code }}</span>
                                @if ($edit)
                                    <select class="nr-select fill" x-data x-on:change="if ($el.value) { $wire.fillWeek({{ $e->id }}, $el.value); $el.value = '' }" aria-label="Fill the week for {{ $e->name }}">
                                        <option value="">Fill the week…</option>
                                        @foreach ($shifts->where('is_active', true) as $s)<option value="{{ $s->id }}">{{ $s->name }} (off days stay off)</option>@endforeach
                                        <option value="off">All days off</option>
                                        <option value="clear">Clear the week</option>
                                    </select>
                                @endif
                            </td>
                            @foreach ($days as $d)
                                @php
                                    $k = $d->toDateString();
                                    $v = (string) ($grid[$e->id][$k] ?? '');
                                    $lv = $leave[$e->id.'|'.$k] ?? null;
                                @endphp
                                <td data-day="{{ $d->format('D, M j') }}" class="{{ $k === $today ? 'is-today' : '' }}">
                                    @if ($edit)
                                        <select wire:model.live="grid.{{ $e->id }}.{{ $k }}" class="nr-select {{ $tone($v) }}" aria-label="{{ $e->name }}, {{ $d->format('D M j') }}">
                                            <option value="">{{ $off[$k] ? 'Usual (off)' : 'Usual' }}</option>
                                            @foreach ($shifts as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                                            <option value="off">Off</option>
                                        </select>
                                    @else
                                        <span class="nr-rt-key {{ $tone($v) }}">{{ $v === '' ? ($off[$k] ? 'Usual (off)' : 'Usual') : ($v === 'off' ? 'Off' : ($byId[(int) $v]->name ?? '—')) }}</span>
                                    @endif
                                    @if ($lv)<span class="nr-sub-line" style="color: #1d4ed8">{{ $lv }}</span>@endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr><td colspan="8" class="nr-empty">No employees yet. Add them in HR → Employees.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p class="nr-empty" style="margin-top: 10px">@if ($edit)Changes save by themselves. @endif Usual = the office hours and weekly day off from Settings → General → HR. On a day with a shift, late in, early out and overtime follow that shift. A day marked Off is not a working day for that person.</p>
        </div>
    @endif
</x-filament-panels::page>
