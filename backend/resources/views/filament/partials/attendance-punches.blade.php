{{-- মেশিনের সর্বশেষ পাঞ্চ + কোন user ID কর্মীর সাথে জোড়া নেই (মডিউল biometric) --}}
<div style="display:grid;gap:1rem;font-size:.88rem">
    @if ($unlinked->isNotEmpty())
        <div style="border:1px solid #f59e0b;background:#fffbeb;border-radius:.6rem;padding:.7rem .9rem">
            <b>Not linked to an employee</b> — open the employee and set "Machine user ID":
            <div style="display:flex;flex-wrap:wrap;gap:.4rem;margin-top:.45rem">
                @foreach ($unlinked as $u)
                    <span style="background:#fff;border:1px solid #fcd34d;border-radius:999px;padding:.1rem .6rem">ID <b>{{ $u->device_user_id }}</b> · {{ $u->n }} punches</span>
                @endforeach
            </div>
        </div>
    @endif
    <table class="nr-table" style="width:100%">
        <thead><tr><th style="text-align:left">Time</th><th style="text-align:left">Machine user ID</th><th style="text-align:left">Employee</th><th style="text-align:left">From</th></tr></thead>
        <tbody>
            @forelse ($punches as $p)
                <tr>
                    <td>{{ $p->punched_at->format('M j, g:i:s A') }}</td>
                    <td><code>{{ $p->device_user_id }}</code></td>
                    <td>{{ $p->employee ? $p->employee->name.' ('.$p->employee->employee_code.')' : '—' }}</td>
                    <td>{{ $p->source === 'usb' ? 'USB file' : 'Machine' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" style="text-align:center;color:#6b7280;padding:1rem">No punches yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
