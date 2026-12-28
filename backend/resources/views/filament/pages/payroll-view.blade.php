@php
    use App\Filament\Support\Ui;
    $r = $this->record;
    $slips = $r->payslips()->with('employee.designation')->get();
    $draft = $r->status === 'draft';
    $can = $draft && $this->canChange();
    $sum = app(\App\Services\Hrm\PayrollService::class)->summary($r);
    $com = \App\Services\Hrm\Commissions::on() || $slips->contains(fn ($p) => (float) $p->commission > 0);
    $late = \App\Services\Hrm\HrService::lateCutEvery() > 0 || $slips->contains(fn ($p) => (float) $p->late_deduction > 0);
    $in = 'nr-select" style="min-width: 0; width: 72px; text-align: right; background-image: none; padding: .35rem .5rem';
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center">
        {!! Ui::pill(\App\Models\PayrollRun::STATUSES[$r->status] ?? $r->status, \App\Filament\Resources\PayrollRunResource::tone($r->status))->toHtml() !!}
        <span>{{ $r->working_days }} working days</span>
        <span>· {{ $slips->count() }} staff</span>
        @if (! $draft)<span>· Paid {{ $sum['paid_staff'] }}/{{ $sum['staff'] }} staff</span>@endif
        <span style="margin-left: auto; font-size: 18px">Net pay <b>{{ Ui::money($r->total_net) }}</b>
            @if (! $draft) · Paid <b style="color: #15803d">{{ Ui::money($sum['paid']) }}</b> · Due <b style="color: {{ $sum['due'] > 0 ? '#b45309' : 'inherit' }}">{{ Ui::money($sum['due']) }}</b>@endif</span>
    </div>

    <div class="nr-card" style="overflow-x: auto">
        <table class="nr-table nr-cm-table nr-pay-table" style="width: 100%; font-size: 13px">
            <thead><tr>
                <th>Employee</th><th class="r">Basic + allow.</th><th class="r">Present</th><th class="r">Absent</th><th class="r">OT hours</th>
                <th class="r">Bonus</th>@if ($com)<th class="r">Commission</th>@endif<th class="r">Absence cut</th>@if ($late)<th class="r">Late cut</th>@endif<th class="r">Advance</th><th class="r">Other cut</th><th class="r">Net</th><th class="r">Paid</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($slips as $p)
                    <tr wire:key="ps-{{ $p->id }}">
                        <td><b>{{ $p->employee?->name }}</b><span class="nr-sub-line muted">{{ $p->employee?->employee_code }}</span></td>
                        <td class="r" data-l="Basic + allow.">{{ Ui::money((float) $p->basic + (float) $p->allowances) }}</td>
                        <td class="r" data-l="Present">{{ (float) $p->present_days }}@if ((float) $p->paid_leave_days)<span class="nr-sub-line muted">+{{ (float) $p->paid_leave_days }} leave</span>@endif</td>
                        <td class="r" data-l="Absent days">@if ($can)<input type="number" step="0.5" min="0" wire:model.blur="edit.{{ $p->id }}.absent_days" class="{!! $in !!}">@else{{ (float) $p->absent_days }}@endif</td>
                        <td class="r" data-l="OT hours">@if ($can)<input type="number" step="0.5" min="0" wire:model.blur="edit.{{ $p->id }}.overtime_hours" class="{!! $in !!}">@else{{ (float) $p->overtime_hours }}@endif
                            @if ((float) $p->overtime_amount)<span class="nr-sub-line muted">{{ Ui::money($p->overtime_amount) }}</span>@endif</td>
                        <td class="r" data-l="Bonus">@if ($can)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.bonus" class="{!! $in !!}">@else{{ Ui::money($p->bonus) }}@endif
                            @if ($p->bonus_note)<span class="nr-sub-line muted" title="{{ $p->bonus_note }}">{{ \Illuminate\Support\Str::limit($p->bonus_note, 18) }}</span>@endif</td>
                        @if ($com)<td class="r" data-l="Commission">@if ($can)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.commission" class="{!! $in !!}" aria-label="Commission" title="{{ $p->commission_note }}">@else<span title="{{ $p->commission_note }}">{{ Ui::money($p->commission) }}</span>@endif</td>@endif
                        <td class="r" data-l="Absence cut">{{ Ui::money($p->absence_deduction) }}</td>
                        @if ($late)<td class="r" data-l="Late cut">@if ($can)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.late_deduction" class="{!! $in !!}" aria-label="Late cut">@else{{ Ui::money($p->late_deduction) }}@endif
                            @if ($p->late_count)<span class="nr-sub-line muted">{{ $p->late_count }} late</span>@endif</td>@endif
                        <td class="r" data-l="Advance">@if ($can)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.advance_deduction" class="{!! $in !!}">@else{{ Ui::money($p->advance_deduction) }}@endif</td>
                        <td class="r" data-l="Other cut">@if ($can)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.other_deduction" class="{!! $in !!}">@else{{ Ui::money($p->other_deduction) }}@endif</td>
                        <td class="r" data-l="Net pay"><b>{{ Ui::money($p->net) }}</b></td>
                        <td class="r" data-l="Paid">@php([$pl, $pt] = \App\Models\Payslip::PAY_STATES[$p->payState()])
                            {!! Ui::pill($pl, $pt)->toHtml() !!}
                            @if ((float) $p->paid_amount > 0 && $p->due() > 0)<span class="nr-sub-line muted">{{ Ui::money($p->paid_amount) }} · due {{ Ui::money($p->due()) }}</span>@endif</td>
                        <td class="r" style="white-space: nowrap">
                            @if (! $draft && $p->due() > 0){{ ($this->payOneAction)(['payslip' => $p->id]) }}@endif
                            <a class="nr-od-link" href="{{ route('admin.print', ['type' => 'payslip', 'id' => $p->id]) }}" target="_blank" style="margin-left: 6px">Payslip</a></td>
                    </tr>
                @empty
                    <tr><td colspan="14" class="nr-empty">No staff in this month.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($can)<p class="nr-empty" style="margin-top: 8px">Change a box and click outside it — the payslip recalculates. One day's pay = monthly salary ÷ 30. Overtime = basic ÷ 208 × 2 per hour.@if (\App\Services\Hrm\HrService::overtimeAuto()) Overtime hours come from attendance (out after {{ \App\Services\Hrm\HrService::officeEnd() }}{{ \App\Services\Hrm\Roster::on() ? ', or after the shift ends' : '' }}).@endif @if ($n = \App\Services\Hrm\HrService::lateCutEvery()) Late cut = one day's pay for every {{ $n }} late days.@endif</p>@endif
    </div>
</x-filament-panels::page>
