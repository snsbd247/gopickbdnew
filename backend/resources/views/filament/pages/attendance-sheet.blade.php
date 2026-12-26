@php
    $employees = $this->employees();
    $statuses = \App\Models\Attendance::STATUSES;
    $counts = collect($rows)->countBy('status');
    $hr = \App\Services\Hrm\HrService::class;
    $roster = app(\App\Services\Hrm\Roster::class);
    $roster->load(array_keys($rows), $date, $date);
    $sh = collect($rows)->map(fn ($r, $id) => $hr::shiftOf($id, $date))->all();
    $lateN = collect($rows)->filter(fn ($r, $id) => $hr::lateMinutes($r['in'] ?? null, $sh[$id]) > 0)->count();
    $earlyN = collect($rows)->filter(fn ($r, $id) => $hr::earlyMinutes($r['out'] ?? null, $date, $sh[$id]) > 0)->count();
    $bio = \App\Services\Hrm\Biometric::class;
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center">
        <button type="button" wire:click="shift(-1)" class="nr-chip">‹ Previous day</button>
        <input type="date" wire:model.live="date" class="nr-select" style="background-image: none; padding-right: .9rem">
        <button type="button" wire:click="shift(1)" class="nr-chip">Next day ›</button>
        <b style="margin-left: 8px">{{ \Illuminate\Support\Carbon::parse($date)->format('l, F j, Y') }}</b>
        @if ($this->isOffDay())<span class="nr-pill nr-pill-amber">Weekly off / holiday</span>@endif
        <span class="nr-empty" style="margin-left: auto">
            Present {{ ($counts['present'] ?? 0) + ($counts['late'] ?? 0) }} · Late in {{ $lateN }} · Early out {{ $earlyN }} · Absent {{ $counts['absent'] ?? 0 }} · Leave {{ $counts['leave'] ?? 0 }} · Not marked {{ $counts[''] ?? 0 }}
        </span>
    </div>

    <div class="nr-card">
        <table class="nr-table" style="width: 100%">
            <thead><tr><th>Employee</th><th style="width: 180px">Status</th><th style="width: 130px">In</th><th style="width: 130px">Out</th><th style="width: 110px">Late in</th><th style="width: 110px">Early out</th></tr></thead>
            <tbody>
                @forelse ($employees as $e)
                    <tr wire:key="att-{{ $e->id }}">
                        <td>{!! \App\Filament\Support\Ui::thumb($e->photo, $e->name, $e->employee_code.($e->designation ? ' · '.$e->designation->name : '')) !!}
                            @if ($sh[$e->id] ?? null)<div style="margin-top: 4px">{!! \App\Filament\Support\Ui::pill($sh[$e->id]->label(), $sh[$e->id]->off ? 'gray' : 'blue')->toHtml() !!}</div>@endif
                            @if (count($punches[$e->id] ?? []) > 2)
                                @php($away = $bio::awayMinutes($punches[$e->id]))
                                <div class="nr-empty" style="font-size: .75rem; margin-top: 4px">Punches {{ implode(' · ', $punches[$e->id]) }}{{ $away === null ? ' · odd punches' : ' · Out of office '.$hr::minutesLabel($away) }}</div>
                            @endif
                        </td>
                        <td>
                            <select wire:model.live="rows.{{ $e->id }}.status" class="nr-select" style="min-width: 8.5rem; width: 100%">
                                <option value="">— not marked —</option>
                                @foreach ($statuses as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                            </select>
                        </td>
                        <td><input type="time" wire:model.blur="rows.{{ $e->id }}.in" class="nr-select" style="min-width: 0; width: 100%; background-image: none; padding-right: .6rem"></td>
                        <td><input type="time" wire:model.blur="rows.{{ $e->id }}.out" class="nr-select" style="min-width: 0; width: 100%; background-image: none; padding-right: .6rem"></td>
                        @php($lm = $hr::lateMinutes($rows[$e->id]['in'] ?? null, $sh[$e->id] ?? null))
                        @php($em = $hr::earlyMinutes($rows[$e->id]['out'] ?? null, $date, $sh[$e->id] ?? null))
                        <td>@if ($lm)<span class="nr-pill" style="background:#fef3c7;color:#92400e">{{ $hr::minutesLabel($lm) }}</span>@else<span class="nr-empty">—</span>@endif</td>
                        <td>@if ($em)<span class="nr-pill" style="background:#fee2e2;color:#991b1b">{{ $hr::minutesLabel($em) }}</span>@else<span class="nr-empty">—</span>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="nr-empty">No employees yet — add them in HR → Employees.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="nr-empty" style="margin-top: 10px">Changes save by themselves. Choose a status before times. Late in = after {{ $hr::officeStart() }} + {{ $hr::lateGrace() }} min · Early out = before {{ $hr::officeEnd() }}{{ $hr::earlyGrace() ? ' − '.$hr::earlyGrace().' min' : '' }} (Settings → General → HR){{ $roster->enabled() ? '; people with a shift in the roster follow their shift' : '' }}. Staff linked to a login can also check in from "My HR".</p>
    </div>
</x-filament-panels::page>
