@php($s = \App\Models\Attendance::STATUSES)
@php($hr = \App\Services\Hrm\HrService::class)
@php($sh = $rows->map(fn ($r) => $hr::shiftOf($r->employee_id, $r->date)))
@php($lateM = $rows->map(fn ($r, $i) => $hr::lateMinutes($r->check_in, $sh[$i])))
@php($earlyM = $rows->map(fn ($r, $i) => $hr::earlyMinutes($r->check_out, $r->date, $sh[$i])))
@php($bioOn = \App\Services\Hrm\Biometric::on() && $rows->isNotEmpty())
@php($pun = $bioOn ? (\App\Services\Hrm\Biometric::punchesBetween([$e->id], $rows->min('date')->toDateString(), $rows->max('date')->toDateString())[$e->id] ?? collect()) : collect())
@php($awayM = $rows->map(fn ($r) => \App\Services\Hrm\Biometric::awayMinutes($pun[$r->date->toDateString()] ?? [])))
@php($otM = $rows->map(fn ($r, $i) => in_array($r->status, ['present', 'late', 'half_day'], true) ? $hr::overtimeMinutes($r->check_out ? substr($r->check_out, 0, 5) : null, $sh[$i]) : 0))
<div class="text-sm">
    <p style="margin-bottom: 8px">Present {{ $rows->whereIn('status', ['present', 'late'])->count() }} · Late {{ $rows->where('status', 'late')->count() }} · Half day {{ $rows->where('status', 'half_day')->count() }} · Absent {{ $rows->where('status', 'absent')->count() }} · Leave {{ $rows->where('status', 'leave')->count() }}
        · Late in {{ $lateM->filter()->count() }}{{ $lateM->sum() ? ' ('.$hr::minutesLabel($lateM->sum()).')' : '' }} · Early out {{ $earlyM->filter()->count() }}{{ $earlyM->sum() ? ' ('.$hr::minutesLabel($earlyM->sum()).')' : '' }}{{ $otM->sum() ? ' · Overtime '.$hr::minutesLabel($otM->sum()) : '' }}</p>
    <table class="nr-table" style="width: 100%">
        <thead><tr><th>Date</th><th>Status</th><th>In</th><th>Out</th><th>Late in</th><th>Early out</th><th>Overtime</th>@if ($bioOn)<th>Out of office</th>@endif</tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr><td>{{ $r->date->format('D, M j') }}@if ($sh[$loop->index])<span class="nr-sub-line muted">{{ $sh[$loop->index]->off ? 'Off' : $sh[$loop->index]->name }}</span>@endif</td><td>{{ $s[$r->status] ?? $r->status }}</td><td>{{ $r->check_in ? substr($r->check_in, 0, 5) : '—' }}</td><td>{{ $r->check_out ? substr($r->check_out, 0, 5) : '—' }}</td><td>{{ $lateM[$loop->index] ? $hr::minutesLabel($lateM[$loop->index]) : '—' }}</td><td>{{ $earlyM[$loop->index] ? $hr::minutesLabel($earlyM[$loop->index]) : '—' }}</td><td>{{ $otM[$loop->index] ? $hr::minutesLabel($otM[$loop->index]) : '—' }}</td>@if ($bioOn)<td title="{{ implode(' · ', $pun[$r->date->toDateString()] ?? []) }}">{{ $awayM[$loop->index] ? $hr::minutesLabel($awayM[$loop->index]) : (count($pun[$r->date->toDateString()] ?? []) > 2 && $awayM[$loop->index] === null ? 'odd punches' : '—') }}</td>@endif</tr>
            @empty
                <tr><td colspan="{{ $bioOn ? 8 : 7 }}" class="nr-empty">No attendance recorded this month (counted as present in payroll).</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
