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

    @php($roster = $this->roster())
    @php($com = $this->commission())
    @if ($com)
        <div class="nr-card">
            <div class="nr-card-head"><h3>My sales in {{ now()->format('F') }}</h3></div>
            <div style="display: flex; flex-wrap: wrap; gap: 10px 32px">
                <div><div class="nr-empty">Sales</div><b style="font-size: 18px">{{ Ui::money($com['net']) }}</b></div>
                <div><div class="nr-empty">Orders</div><b style="font-size: 18px">{{ $com['orders'] }}</b></div>
                <div><div class="nr-empty">Commission so far</div><b style="font-size: 18px; color: #15803d">{{ Ui::money($com['amount']) }}</b></div>
            </div>
        </div>
    @endif
    @if ($roster)
        <div class="nr-card">
            <div class="nr-card-head"><h3>My roster</h3><span class="muted">Next 14 days</span></div>
            <div class="nr-rt-mine">
                @foreach ($roster as [$d, $s])
                    <div class="{{ $d->isToday() ? 'is-today' : '' }} {{ $s?->off ? 'is-off' : '' }}"><small>{{ $d->isToday() ? 'Today' : $d->format('D, M j') }}</small>
                        <b>{{ $s ? $s->name : 'Usual hours' }}</b><span>{{ $s ? $s->hours() : '' }}</span></div>
                @endforeach
            </div>
        </div>
    @endif

    @php($tasks = $this->tasks())
    @if ($tasks->isNotEmpty())
        <div class="nr-card" style="overflow-x: auto">
            <div class="nr-card-head"><h3>My tasks</h3><span class="muted">{{ $tasks->whereIn('status', \App\Models\StaffTask::OPEN)->count() }} to finish</span></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Task</th><th>Priority</th><th>Finish by</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($tasks as $task)
                        <tr wire:key="task-{{ $task->id }}">
                            <td><b>{{ $task->title }}</b><span class="nr-sub-line muted">from {{ $task->assigner?->name ?? '—' }}</span></td>
                            <td>{!! Ui::pill(\App\Models\StaffTask::PRIORITIES[$task->priority] ?? $task->priority, \App\Models\StaffTask::priorityTone($task->priority))->toHtml() !!}</td>
                            <td style="{{ $task->isOverdue() ? 'color: #b91c1c; font-weight: 600' : '' }}">{{ $task->due_date?->format('M j') ?? '—' }}@if ($task->isOverdue()) · Overdue @endif</td>
                            <td>
                                @if (in_array($task->status, \App\Models\StaffTask::OPEN, true))
                                    <select class="nr-select" style="min-width: 0; width: 140px" wire:change="setTaskStatus({{ $task->id }}, $event.target.value)">
                                        @foreach (['todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done'] as $k => $label)
                                            <option value="{{ $k }}" @selected($task->status === $k)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    {!! Ui::pill(\App\Models\StaffTask::STATUSES[$task->status], \App\Models\StaffTask::tone($task->status))->toHtml() !!}
                                @endif
                            </td>
                            <td class="r">{{ ($this->taskAction)(['id' => $task->id]) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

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
                <thead><tr><th>Month</th><th class="r">Net pay</th><th>Paid</th><th></th></tr></thead>
                <tbody>
                    @forelse ($this->payslips() as $p)
                        @php([$pl, $pt] = \App\Models\Payslip::PAY_STATES[$p->payState()])
                        <tr><td>{{ $p->run->label() }}</td><td class="r">{{ Ui::money($p->net) }}</td><td>{!! Ui::pill($pl, $pt)->toHtml() !!}</td>
                            <td class="r"><a class="nr-od-link" href="{{ route('admin.print', ['type' => 'payslip', 'id' => $p->id]) }}" target="_blank">Payslip</a></td></tr>
                    @empty
                        <tr><td colspan="4" class="nr-empty">No payslips yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-filament-panels::page>
