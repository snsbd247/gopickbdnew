@php
    use App\Filament\Support\Ui;
    $r = $this->record;
    $slips = $r->payslips()->with('employee.designation')->get();
    $draft = $r->status === 'draft';
    $in = 'nr-select" style="min-width: 0; width: 82px; text-align: right; background-image: none; padding: .35rem .5rem';
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center">
        {!! Ui::pill(\App\Models\PayrollRun::STATUSES[$r->status] ?? $r->status, \App\Filament\Resources\PayrollRunResource::tone($r->status))->toHtml() !!}
        <span>{{ $r->working_days }} working days</span>
        <span>· {{ $slips->count() }} staff</span>
        <span style="margin-left: auto; font-size: 18px">Net pay <b>{{ Ui::money($r->total_net) }}</b></span>
    </div>

    <div class="nr-card" style="overflow-x: auto">
        <table class="nr-table" style="width: 100%; font-size: 13px">
            <thead><tr>
                <th>Employee</th><th class="r">Basic + allow.</th><th class="r">Present</th><th class="r">Absent</th><th class="r">OT hours</th>
                <th class="r">Bonus</th><th class="r">Absence cut</th><th class="r">Advance</th><th class="r">Other cut</th><th class="r">Net</th><th></th>
            </tr></thead>
            <tbody>
                @forelse ($slips as $p)
                    <tr wire:key="ps-{{ $p->id }}">
                        <td>{{ $p->employee?->name }}<span class="nr-sub-line muted">{{ $p->employee?->employee_code }}</span></td>
                        <td class="r">{{ Ui::money((float) $p->basic + (float) $p->allowances) }}</td>
                        <td class="r">{{ (float) $p->present_days }}@if ((float) $p->paid_leave_days)<span class="nr-sub-line muted">+{{ (float) $p->paid_leave_days }} leave</span>@endif</td>
                        <td class="r">@if ($draft)<input type="number" step="0.5" min="0" wire:model.blur="edit.{{ $p->id }}.absent_days" class="{!! $in !!}">@else{{ (float) $p->absent_days }}@endif</td>
                        <td class="r">@if ($draft)<input type="number" step="0.5" min="0" wire:model.blur="edit.{{ $p->id }}.overtime_hours" class="{!! $in !!}">@else{{ (float) $p->overtime_hours }}@endif
                            @if ((float) $p->overtime_amount)<span class="nr-sub-line muted">{{ Ui::money($p->overtime_amount) }}</span>@endif</td>
                        <td class="r">@if ($draft)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.bonus" class="{!! $in !!}">@else{{ Ui::money($p->bonus) }}@endif</td>
                        <td class="r">{{ Ui::money($p->absence_deduction) }}</td>
                        <td class="r">@if ($draft)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.advance_deduction" class="{!! $in !!}">@else{{ Ui::money($p->advance_deduction) }}@endif</td>
                        <td class="r">@if ($draft)<input type="number" min="0" wire:model.blur="edit.{{ $p->id }}.other_deduction" class="{!! $in !!}">@else{{ Ui::money($p->other_deduction) }}@endif</td>
                        <td class="r"><b>{{ Ui::money($p->net) }}</b></td>
                        <td class="r"><a class="nr-od-link" href="{{ route('admin.print', ['type' => 'payslip', 'id' => $p->id]) }}" target="_blank">Payslip</a></td>
                    </tr>
                @empty
                    <tr><td colspan="11" class="nr-empty">No staff in this month.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($draft)<p class="nr-empty" style="margin-top: 8px">Change a box and click outside it — the payslip recalculates. One day's pay = monthly salary ÷ 30. Overtime = basic ÷ 208 × 2 per hour.</p>@endif
    </div>
</x-filament-panels::page>
