@php
    use App\Filament\Support\Ui;
    use App\Models\Payslip;
    use App\Models\SalaryPayment;
    use App\Models\StaffTask;
    $e = $this->record->loadMissing(['department', 'designation', 'user', 'branch']);
    $tabs = $this->tabs();
    $pay = $this->canSeePay();
    $taskLink = \App\Filament\Resources\StaffTaskResource::canAccess();
@endphp
<x-filament-panels::page>
    {{-- মাথা: ছবি, নাম, পদ --}}
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 18px; align-items: center">
        @if ($e->photo)
            <img src="{{ \Storage::disk('public')->url($e->photo) }}" alt="" style="width: 76px; height: 76px; border-radius: 50%; object-fit: cover">
        @else
            <img src="{{ \App\Support\Brand::placeholder() }}" alt="" data-ph style="width: 76px; height: 76px; border-radius: 50%; padding: 8px">
        @endif
        <div style="flex: 1 1 260px">
            <div style="font-size: 22px; font-weight: 700">{{ $e->name }}
                {!! Ui::pill(\App\Models\Employee::STATUSES[$e->status] ?? $e->status, $e->status === 'active' ? 'green' : 'gray')->toHtml() !!}</div>
            <div class="muted">{{ $e->employee_code }} · {{ $e->designation?->name ?? 'No designation' }}@if ($e->department) · {{ $e->department->name }}@endif
                @if ($e->branch) · {{ $e->branch->name }}@endif</div>
            <div class="muted" style="font-size: 13px; margin-top: 2px">
                Joined {{ $e->joining_date?->format('M j, Y') ?? '—' }}@if ($e->joining_date) ({{ $e->joining_date->diffForHumans(null, true) }})@endif
                @if ($e->phone) · {{ $e->phone }}@endif @if ($e->email) · {{ $e->email }}@endif
            </div>
        </div>
        @if ($pay)
            <div style="text-align: right">
                <div class="muted" style="font-size: 12px">Monthly salary</div>
                <div style="font-size: 20px; font-weight: 700">{{ Ui::money($e->grossSalary()) }}</div>
                <div class="muted" style="font-size: 12px">Paid by {{ SalaryPayment::METHODS[$e->salary_method] ?? 'Cash' }}</div>
            </div>
        @endif
    </div>

    <div style="display: flex; flex-wrap: wrap; gap: 8px">
        @foreach ($tabs as $k => $label)
            <button type="button" wire:click="setTab('{{ $k }}')" class="nr-chip {{ $tab === $k ? 'is-active' : '' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($tab === 'overview')
        @php($s = $this->stats())
        <div class="nr-stats nr-stats-4">
            @foreach (array_filter([
                ['Present this month', $s['present'].' days', 'green'],
                ['Late this month', $s['late'].' times', 'yellow'],
                ['Leave this year', $s['leave_year'].' days', 'blue'],
                ['Open tasks', $s['open_tasks'].($s['overdue'] ? ' ('.$s['overdue'].' overdue)' : ''), 'purple'],
                $pay ? ['Salary due', Ui::money($s['due_pay']), 'pink'] : null,
                $pay ? ['Advance to repay', Ui::money($s['advance']), 'yellow'] : null,
            ]) as [$t, $v, $tone])
                <div class="nr-stat nr-tone-{{ $tone }}"><div class="nr-stat-body"><div class="nr-stat-label">{{ $t }}</div><div class="nr-stat-value">{{ $v }}</div></div></div>
            @endforeach
        </div>
        <div class="nr-grid-2">
            <div class="nr-card">
                <div class="nr-card-head"><h3>Leave balance ({{ now()->year }})</h3></div>
                <table class="nr-table" style="width: 100%">
                    <thead><tr><th>Type</th><th class="r">Taken</th><th class="r">Left</th></tr></thead>
                    <tbody>
                        @forelse ($this->leaveSummary() as [$type, $used, $left])
                            <tr><td>{{ $type->name }}</td><td class="r">{{ $used }}</td><td class="r">{{ $left === null ? 'No limit' : $left }}</td></tr>
                        @empty
                            <tr><td colspan="3" class="nr-empty">No leave types.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="nr-card">
                <div class="nr-card-head"><h3>Open tasks</h3></div>
                <table class="nr-table" style="width: 100%">
                    <tbody>
                        @forelse ($this->tasks()->whereIn('status', StaffTask::OPEN)->take(6) as $t)
                            <tr><td>@if ($taskLink)<a class="nr-od-link" href="{{ \App\Filament\Resources\StaffTaskResource::getUrl('view', ['record' => $t]) }}">{{ $t->title }}</a>@else{{ $t->title }}@endif</td>
                                <td style="{{ $t->isOverdue() ? 'color: #b91c1c' : '' }}">{{ $t->due_date?->format('M j') ?? '—' }}</td>
                                <td class="r">{!! Ui::pill(StaffTask::STATUSES[$t->status], StaffTask::tone($t->status))->toHtml() !!}</td></tr>
                        @empty
                            <tr><td class="nr-empty">No open tasks.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($tab === 'attendance')
        <div class="nr-card">
            <div class="nr-card-head" style="display: flex; align-items: center; gap: 10px">
                <button type="button" wire:click="shiftMonth(-1)" class="nr-chip">‹</button>
                <h3 style="margin: 0">{{ \Illuminate\Support\Carbon::parse($month.'-01')->format('F Y') }}</h3>
                <button type="button" wire:click="shiftMonth(1)" class="nr-chip" @disabled($month >= now()->format('Y-m'))>›</button>
            </div>
            @include('filament.partials.employee-month', ['e' => $e, 'rows' => $this->monthRows()])
        </div>
    @endif

    @if ($tab === 'leave')
        <div class="nr-card">
            <div class="nr-card-head"><h3>Leave this year</h3></div>
            <p class="nr-empty" style="margin-bottom: 8px">
                @foreach ($this->leaveSummary() as [$type, $used, $left]) {{ $type->name }}: {{ $used }} taken{{ $left === null ? '' : ', '.$left.' left' }}@if (! $loop->last) · @endif @endforeach
            </p>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Dates</th><th>Type</th><th class="r">Days</th><th>Reason</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($this->leaves() as $l)
                        <tr><td>{{ $l->from_date->format('M j, Y') }} – {{ $l->to_date->format('M j, Y') }}</td><td>{{ $l->type?->name }}</td><td class="r">{{ (float) $l->days }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($l->reason, 60) ?: '—' }}</td>
                            <td>{!! Ui::pill(\App\Models\LeaveRequest::STATUSES[$l->status] ?? $l->status, match ($l->status) { 'approved' => 'green', 'pending' => 'amber', default => 'gray' })->toHtml() !!}</td></tr>
                    @empty
                        <tr><td colspan="5" class="nr-empty">No leave taken.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($tab === 'salary' && $pay)
        <div class="nr-card" style="overflow-x: auto">
            <div class="nr-card-head"><h3>Payslips</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Month</th><th class="r">Present / absent</th><th class="r">Overtime</th><th class="r">Bonus</th><th class="r">Deductions</th><th class="r">Net pay</th><th class="r">Paid</th><th class="r">Due</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($this->payslips() as $p)
                        @php([$pl, $pt] = Payslip::PAY_STATES[$p->payState()])
                        <tr><td>@if (\App\Filament\Resources\PayrollRunResource::canAccess())<a class="nr-od-link" href="{{ \App\Filament\Resources\PayrollRunResource::getUrl('view', ['record' => $p->payroll_run_id]) }}">{{ $p->run->label() }}</a>@else{{ $p->run->label() }}@endif</td>
                            <td class="r">{{ (float) $p->present_days }} / {{ (float) $p->absent_days }}</td>
                            <td class="r">{{ Ui::money($p->overtime_amount) }}@if ((float) $p->overtime_hours)<span class="nr-sub-line muted">{{ (float) $p->overtime_hours }} h</span>@endif</td>
                            <td class="r">{{ Ui::money($p->bonus) }}@if ($p->bonus_note)<span class="nr-sub-line muted">{{ \Illuminate\Support\Str::limit($p->bonus_note, 22) }}</span>@endif
                                @if ((float) $p->commission)<span class="nr-sub-line muted" title="{{ $p->commission_note }}">+ commission {{ Ui::money($p->commission) }}</span>@endif</td>
                            <td class="r">{{ Ui::money($p->deductions()) }}@if ((float) $p->late_deduction)<span class="nr-sub-line muted">{{ $p->late_count }} late: {{ Ui::money($p->late_deduction) }}</span>@endif</td>
                            <td class="r"><b>{{ Ui::money($p->net) }}</b></td>
                            <td class="r">{{ Ui::money($p->paid_amount) }}</td>
                            <td class="r">{{ Ui::money($p->due()) }}</td>
                            <td>{!! Ui::pill($pl, $pt)->toHtml() !!}</td>
                            <td class="r"><a class="nr-od-link" href="{{ route('admin.print', ['type' => 'payslip', 'id' => $p->id]) }}" target="_blank">Payslip</a></td></tr>
                    @empty
                        <tr><td colspan="10" class="nr-empty">No payslips yet — run payroll for a month first.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="nr-card" style="overflow-x: auto">
            <div class="nr-card-head"><h3>Salary payments</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Paid on</th><th>For month</th><th>Paid by</th><th>From</th><th>Reference</th><th class="r">Amount</th></tr></thead>
                <tbody>
                    @forelse ($this->payments() as $pm)
                        <tr><td>{{ $pm->paid_on->format('M j, Y') }}</td><td>{{ $pm->payslip?->run?->label() }}</td><td>{{ SalaryPayment::METHODS[$pm->method] ?? $pm->method }}</td>
                            <td>{{ $pm->account?->name ?? '—' }}</td><td>{{ $pm->reference ?: ($pm->note ?: '—') }}</td><td class="r"><b>{{ Ui::money($pm->amount) }}</b></td></tr>
                    @empty
                        <tr><td colspan="6" class="nr-empty">No salary paid yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($tab === 'history' && $pay)
        @php($changes = $this->salaryChanges())
        <div class="nr-card" style="overflow-x: auto">
            <div class="nr-card-head"><h3>Salary history</h3><span class="muted">Now {{ Ui::money($e->grossSalary()) }} (basic {{ Ui::money($e->basic_salary) }})</span></div>
            <table class="nr-table nr-cm-table" style="width: 100%">
                <thead><tr><th>From</th><th class="r">Before</th><th class="r">After</th><th class="r">Change</th><th>Reason</th><th>Changed by</th></tr></thead>
                <tbody>
                    @forelse ($changes as $c)
                        @php($d = $c->diff())
                        <tr><td><b>{{ $c->changed_on->format('M j, Y') }}</b></td>
                            <td class="r" data-l="Before">{{ Ui::money($c->old_gross) }}<span class="nr-sub-line muted">basic {{ Ui::money($c->old_basic) }}</span></td>
                            <td class="r" data-l="After"><b>{{ Ui::money($c->new_gross) }}</b><span class="nr-sub-line muted">basic {{ Ui::money($c->new_basic) }}</span></td>
                            <td class="r" data-l="Change" style="color: {{ $d > 0 ? '#15803d' : ($d < 0 ? '#b91c1c' : 'inherit') }}">{{ $d > 0 ? '+' : ($d < 0 ? '−' : '') }}{{ Ui::money(abs($d)) }}@if ($c->percent())<span class="nr-sub-line">{{ $c->percent() > 0 ? '+' : '' }}{{ $c->percent() }}%</span>@endif</td>
                            <td data-l="Reason">{{ $c->reason ?: '—' }}</td>
                            <td data-l="Changed by">{{ $c->creator?->name ?? '—' }}<span class="nr-sub-line muted">{{ $c->created_at->format('M j, Y') }}</span></td></tr>
                    @empty
                        <tr><td colspan="6" class="nr-empty">No salary change recorded yet. Changes are kept from now on. Joined {{ $e->joining_date?->format('M j, Y') ?? '—' }}.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($tab === 'advances' && $pay)
        <div class="nr-card" style="overflow-x: auto">
            <div class="nr-card-head"><h3>Salary advances</h3></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Given on</th><th class="r">Amount</th><th class="r">Cut each month</th><th class="r">Left</th><th>Note</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($e->advances()->latest('given_on')->get() as $a)
                        <tr><td>{{ $a->given_on->format('M j, Y') }}</td><td class="r">{{ Ui::money($a->amount) }}</td><td class="r">{{ Ui::money($a->installment) }}</td>
                            <td class="r"><b>{{ Ui::money($a->remaining) }}</b></td><td>{{ $a->note ?: '—' }}</td>
                            <td>{!! Ui::pill($a->status === 'open' ? 'Repaying' : 'Repaid', $a->status === 'open' ? 'amber' : 'green')->toHtml() !!}</td></tr>
                    @empty
                        <tr><td colspan="6" class="nr-empty">No advances.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif

    @if ($tab === 'tasks')
        @php($tasks = $this->tasks())
        <div class="nr-card" style="overflow-x: auto">
            <div class="nr-card-head"><h3>Tasks</h3>
                <span class="muted">{{ $tasks->where('status', 'done')->count() }} done · {{ $tasks->whereIn('status', StaffTask::OPEN)->count() }} open
                    @if ($done = $tasks->where('status', 'done')->filter(fn ($t) => $t->due_date)) @if ($done->count()) · {{ $done->filter(fn ($t) => $t->completed_at && $t->completed_at->startOfDay()->lte($t->due_date))->count() }}/{{ $done->count() }} on time @endif @endif</span></div>
            <table class="nr-table" style="width: 100%">
                <thead><tr><th>Task</th><th>Given by</th><th>Priority</th><th>Finish by</th><th>Done</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse ($tasks as $t)
                        <tr><td>@if ($taskLink)<a class="nr-od-link" href="{{ \App\Filament\Resources\StaffTaskResource::getUrl('view', ['record' => $t]) }}">{{ $t->title }}</a>@else{{ $t->title }}@endif</td>
                            <td>{{ $t->assigner?->name ?? '—' }}<span class="nr-sub-line muted">{{ $t->created_at->format('M j, Y') }}</span></td>
                            <td>{!! Ui::pill(StaffTask::PRIORITIES[$t->priority] ?? $t->priority, StaffTask::priorityTone($t->priority))->toHtml() !!}</td>
                            <td style="{{ $t->isOverdue() ? 'color: #b91c1c; font-weight: 600' : '' }}">{{ $t->due_date?->format('M j, Y') ?? '—' }}@if ($t->isOverdue())<span class="nr-sub-line">Overdue</span>@endif</td>
                            <td>{{ $t->completed_at?->format('M j, Y') ?? '—' }}</td>
                            <td>{!! Ui::pill(StaffTask::STATUSES[$t->status], StaffTask::tone($t->status))->toHtml() !!}</td></tr>
                    @empty
                        <tr><td colspan="6" class="nr-empty">No tasks given yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</x-filament-panels::page>
