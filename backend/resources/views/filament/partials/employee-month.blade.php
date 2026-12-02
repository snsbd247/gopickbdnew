@php($s = \App\Models\Attendance::STATUSES)
<div class="text-sm">
    <p style="margin-bottom: 8px">Present {{ $rows->whereIn('status', ['present', 'late'])->count() }} · Late {{ $rows->where('status', 'late')->count() }} · Half day {{ $rows->where('status', 'half_day')->count() }} · Absent {{ $rows->where('status', 'absent')->count() }} · Leave {{ $rows->where('status', 'leave')->count() }}</p>
    <table class="nr-table" style="width: 100%">
        <thead><tr><th>Date</th><th>Status</th><th>In</th><th>Out</th></tr></thead>
        <tbody>
            @forelse ($rows as $r)
                <tr><td>{{ $r->date->format('D, M j') }}</td><td>{{ $s[$r->status] ?? $r->status }}</td><td>{{ $r->check_in ? substr($r->check_in, 0, 5) : '—' }}</td><td>{{ $r->check_out ? substr($r->check_out, 0, 5) : '—' }}</td></tr>
            @empty
                <tr><td colspan="4" class="nr-empty">No attendance recorded this month (counted as present in payroll).</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
