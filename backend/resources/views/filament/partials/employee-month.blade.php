@php($s = \App\Models\Attendance::STATUSES)
@php($hr = \App\Services\Hrm\HrService::class)
@php($lateM = $rows->map(fn ($r) => $hr::lateMinutes($r->check_in)))
@php($earlyM = $rows->map(fn ($r) => $hr::earlyMinutes($r->check_out)))
<div class="text-sm">
    <p style="margin-bottom: 8px">Present {{ $rows->whereIn('status', ['present', 'late'])->count() }} · Late {{ $rows->where('status', 'late')->count() }} · Half day {{ $rows->where('status', 'half_day')->count() }} · Absent {{ $rows->where('status', 'absent')->count() }} · Leave {{ $rows->where('status', 'leave')->count() }}
        · Late in {{ $lateM->filter()->count() }}{{ $lateM->sum() ? ' ('.$hr::minutesLabel($lateM->sum()).')' : '' }} · Early out {{ $earlyM->filter()->count() }}{{ $earlyM->sum() ? ' ('.$hr::minutesLabel($earlyM->sum()).')' : '' }}</p>
    <table class="nr-table" style="width: 100%">
        <thead><tr><th>Date</th><th>Status</th><th>In</th><th>Out</th><th>Late in</th><th>Early out</th></tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr><td>{{ $r->date->format('D, M j') }}</td><td>{{ $s[$r->status] ?? $r->status }}</td><td>{{ $r->check_in ? substr($r->check_in, 0, 5) : '—' }}</td><td>{{ $r->check_out ? substr($r->check_out, 0, 5) : '—' }}</td><td>{{ $hr::lateMinutes($r->check_in) ? $hr::minutesLabel($hr::lateMinutes($r->check_in)) : '—' }}</td><td>{{ $hr::earlyMinutes($r->check_out) ? $hr::minutesLabel($hr::earlyMinutes($r->check_out)) : '—' }}</td></tr>
            @empty
                <tr><td colspan="6" class="nr-empty">No attendance recorded this month (counted as present in payroll).</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
