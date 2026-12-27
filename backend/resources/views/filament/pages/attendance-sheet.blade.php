@php
    $am = \App\Services\Hrm\AttendanceMonth::class;
    $departments = $this->departments();
@endphp
<x-filament-panels::page>
<div class="nr-at">
    <div class="nr-at-bar">
        <div class="nr-seg" role="group" aria-label="Report">
            <button type="button" wire:click="open('day')" @class(['is-on' => $tab === 'day']) aria-pressed="{{ $tab === 'day' ? 'true' : 'false' }}">Daily</button>
            <button type="button" wire:click="open('month')" @class(['is-on' => $tab === 'month']) aria-pressed="{{ $tab === 'month' ? 'true' : 'false' }}">Monthly report</button>
        </div>
        <div class="nr-at-move">
            @if ($tab === 'day')
                <button type="button" wire:click="shift(-1)" class="nr-chip" aria-label="Previous day">‹</button>
                <input type="date" wire:model.live="date" class="nr-at-in" aria-label="Date">
                <button type="button" wire:click="shift(1)" class="nr-chip" aria-label="Next day">›</button>
            @else
                <button type="button" wire:click="moveMonth(-1)" class="nr-chip" aria-label="Previous month">‹</button>
                <input type="month" wire:model.live="month" class="nr-at-in" aria-label="Month">
                <button type="button" wire:click="moveMonth(1)" class="nr-chip" aria-label="Next month">›</button>
            @endif
        </div>
        <input type="search" wire:model.live.debounce.400ms="q" class="nr-at-in nr-at-q" placeholder="Name, ID or mobile" aria-label="Find staff">
        @if ($departments)
            <select wire:model.live="dept" class="nr-at-in" aria-label="Department">
                <option value="">All departments</option>
                @foreach ($departments as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
            </select>
        @endif
        @if ($q !== '' || $dept !== '' || ($tab === 'day' && $show !== ''))<button type="button" class="nr-chip" wire:click="clearFilters">Clear</button>@endif
    </div>
@if ($tab === 'month')
    @include('filament.pages.attendance-month')
@else
@php
    $inList = $this->filtered();
    $employees = $this->shown();
    $tagCount = $inList->flatMap(fn ($e) => $this->tags($e->id))->countBy();
    $statuses = \App\Models\Attendance::STATUSES;
    $hr = \App\Services\Hrm\HrService::class;
    $roster = app(\App\Services\Hrm\Roster::class);
    $roster->load(array_keys($rows), $date, $date);
    $sh = collect($rows)->map(fn ($r, $id) => $hr::shiftOf($id, $date))->all();
    $bio = \App\Services\Hrm\Biometric::class;
@endphp
    <div class="nr-at-day">
        <b>{{ \Illuminate\Support\Carbon::parse($date)->format('l, F j, Y') }}</b>
        @if ($this->isOffDay())<span class="nr-pill nr-pill-amber">Weekly off / holiday</span>@endif
        <div class="nr-at-chips" role="group" aria-label="Show">
            @foreach (['' => 'All', 'present' => 'Present', 'late' => 'Late in', 'early' => 'Early out', 'half_day' => 'Half day', 'absent' => 'Absent', 'leave' => 'On leave', 'holiday' => 'Holiday', 'none' => 'Not marked'] as $k => $label)
                @if ($k === '' || in_array($k, ['present', 'late', 'early', 'absent', 'leave', 'none'], true) || ($tagCount[$k] ?? 0) || $show === $k)
                    <button type="button" wire:click="$set('show', '{{ $k }}')" @class(['nr-chip', 'is-active' => $show === $k]) aria-pressed="{{ $show === $k ? 'true' : 'false' }}">{{ $label }} <b>{{ $k === '' ? $inList->count() : ($tagCount[$k] ?? 0) }}</b></button>
                @endif
            @endforeach
        </div>
    </div>

    <div class="nr-card">
        <div class="nr-table-wrap"><table class="nr-table nr-at-t">
            <thead><tr><th>Employee</th><th style="width: 180px">Status</th><th style="width: 130px">In</th><th style="width: 130px">Out</th><th style="width: 110px">Late in</th><th style="width: 110px">Early out</th></tr></thead>
            <tbody>
                @forelse ($employees as $e)
                    <tr wire:key="att-{{ $e->id }}">
                        <td>{!! \App\Filament\Support\Ui::thumb($e->photo, $e->name, $e->employee_code.($e->designation ? ' · '.$e->designation->name : '')) !!}
                            @if ($sh[$e->id] ?? null)<div style="margin-top: 4px">{!! \App\Filament\Support\Ui::pill($sh[$e->id]->label(), $sh[$e->id]->off ? 'gray' : 'blue')->toHtml() !!}</div>@endif
                            @if (count($punches[$e->id] ?? []) > 2)
                                @php
                                    $away = $bio::awayMinutes($punches[$e->id]);
                                @endphp
                                <div class="nr-empty" style="font-size: .75rem; margin-top: 4px">Punches {{ implode(' · ', $punches[$e->id]) }}{{ $away === null ? ' · odd punches' : ' · Out of office '.$hr::minutesLabel($away) }}</div>
                            @endif
                        </td>
                        <td>
                            <select wire:model.live="rows.{{ $e->id }}.status" class="nr-select" style="min-width: 8.5rem; width: 100%">
                                <option value="">— not marked —</option>
                                @foreach ($statuses as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                            </select>
                        </td>
                        <td data-l="In"><input type="time" wire:model.blur="rows.{{ $e->id }}.in" class="nr-select" style="min-width: 0; width: 100%; background-image: none; padding-right: .6rem"></td>
                        <td data-l="Out"><input type="time" wire:model.blur="rows.{{ $e->id }}.out" class="nr-select" style="min-width: 0; width: 100%; background-image: none; padding-right: .6rem"></td>
                        @php
                            $half = ($rows[$e->id]['status'] ?? '') === 'half_day';
                            $lm = $half ? 0 : $hr::lateMinutes($rows[$e->id]['in'] ?? null, $sh[$e->id] ?? null);
                            $em = $half ? 0 : $hr::earlyMinutes($rows[$e->id]['out'] ?? null, $date, $sh[$e->id] ?? null);
                        @endphp
                        <td data-l="Late in" @class(['is-empty' => ! $lm])>@if ($lm)<span class="nr-pill" style="background:#fef3c7;color:#92400e">{{ $hr::minutesLabel($lm) }}</span>@else<span class="nr-empty">—</span>@endif</td>
                        <td data-l="Early out" @class(['is-empty' => ! $em])>@if ($em)<span class="nr-pill" style="background:#fee2e2;color:#991b1b">{{ $hr::minutesLabel($em) }}</span>@else<span class="nr-empty">—</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="nr-empty">{{ $rows ? 'No staff match this filter.' : 'No employees yet. Add them in HR → Employees.' }}</td></tr>
                @endforelse
            </tbody>
        </table></div>
        <p class="nr-empty" style="margin-top: 10px">Changes save by themselves. Choose a status before times. Late in = after {{ $hr::officeStart() }} + {{ $hr::lateGrace() }} min · Early out = before {{ $hr::officeEnd() }}{{ $hr::earlyGrace() ? ' − '.$hr::earlyGrace().' min' : '' }} (Settings → General → HR){{ $roster->enabled() ? '; people with a shift in the roster follow their shift' : '' }}. Staff linked to a login can also check in from "My HR".</p>
    </div>
@endif
</div>
</x-filament-panels::page>
