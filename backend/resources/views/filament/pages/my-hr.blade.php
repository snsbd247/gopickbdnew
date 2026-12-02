@php
    use App\Filament\Support\Ui;
    $me = \App\Filament\Pages\MyHr::me();
    $t = $this->today();
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 16px; align-items: center">
        <div>
            <div class="nr-empty">{{ now()->format('l, F j') }}</div>
            <div style="font-size: 20px; font-weight: 700">{{ $me?->name }} · {{ $me?->employee_code }}</div>
            <div class="nr-empty">
                @if ($t?->check_in) In {{ substr($t->check_in, 0, 5) }} @endif
                @if ($t?->check_out) · Out {{ substr($t->check_out, 0, 5) }} @endif
                @if ($t) · {{ \App\Models\Attendance::STATUSES[$t->status] ?? $t->status }} @else Not checked in yet @endif
            </div>
        </div>
        <button type="button" wire:click="check" class="nr-ol-btn solid" style="margin-left: auto; padding: 12px 26px; font-size: 16px">
            {{ $t?->check_in && ! $t?->check_out ? 'Check out' : ($t?->check_out ? 'Update check-out' : 'Check in') }}
        </button>
    </div>

    <div class="nr-grid-2">
        <div class="nr-card">
            <div class="nr-card-head"><h3>My leave</h3></div>
            <p class="nr-empty" style="margin-bottom: 8px">
                @foreach ($this->balances() as [$name, $left]) {{ $name }}: {{ $left === null ? 'no limit' : $left.' days left' }}@if (! $loop->last) · @endif @endforeach
            </p>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Dates</th><th>Type</th><th class="r">Days</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($this->leaves() as $l)
                        <tr><td>{{ $l->from_date->format('M j') }} – {{ $l->to_date->format('M j') }}</td><td>{{ $l->type?->name }}</td><td class="r">{{ (float) $l->days }}</td>
                            <td>{!! Ui::pill(\App\Models\LeaveRequest::STATUSES[$l->status] ?? $l->status, match ($l->status) { 'approved' => 'green', 'pending' => 'amber', default => 'gray' })->toHtml() !!}</td></tr>
                    @empty
                        <tr><td colspan="4" class="nr-empty">No leave yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="nr-card">
            <div class="nr-card-head"><h3>My payslips</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Month</th><th class="r">Net pay</th><th></th></tr></thead>
                <tbody>
                    @forelse ($this->payslips() as $p)
                        <tr><td>{{ $p->run->label() }}</td><td class="r">{{ Ui::money($p->net) }}</td>
                            <td class="r"><a class="nr-od-link" href="{{ route('admin.print', ['type' => 'payslip', 'id' => $p->id]) }}" target="_blank">Payslip</a></td></tr>
                    @empty
                        <tr><td colspan="3" class="nr-empty">No payslips yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
