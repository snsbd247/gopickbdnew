@php
    $employees = $this->employees();
    $statuses = \App\Models\Attendance::STATUSES;
    $counts = collect($rows)->countBy('status');
@endphp
<x-filament-panels::page>
    <div class="nr-card" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center">
        <button type="button" wire:click="shift(-1)" class="nr-chip">‹ Previous day</button>
        <input type="date" wire:model.live="date" class="nr-select" style="background-image: none; padding-right: .9rem">
        <button type="button" wire:click="shift(1)" class="nr-chip">Next day ›</button>
        <b style="margin-left: 8px">{{ \Illuminate\Support\Carbon::parse($date)->format('l, F j, Y') }}</b>
        @if ($this->isOffDay())<span class="nr-pill nr-pill-amber">Weekly off / holiday</span>@endif
        <span class="nr-empty" style="margin-left: auto">
            Present {{ ($counts['present'] ?? 0) + ($counts['late'] ?? 0) }} · Late {{ $counts['late'] ?? 0 }} · Absent {{ $counts['absent'] ?? 0 }} · Leave {{ $counts['leave'] ?? 0 }} · Not marked {{ $counts[''] ?? 0 }}
        </span>
    </div>

    <div class="nr-card">
        <table class="nr-table" style="width: 100%">
            <thead><tr><th>Employee</th><th style="width: 180px">Status</th><th style="width: 130px">In</th><th style="width: 130px">Out</th></tr></thead>
            <tbody>
                @forelse ($employees as $e)
                    <tr wire:key="att-{{ $e->id }}">
                        <td>{!! \App\Filament\Support\Ui::thumb($e->photo, $e->name, $e->employee_code.($e->designation ? ' · '.$e->designation->name : '')) !!}</td>
                        <td>
                            <select wire:model.live="rows.{{ $e->id }}.status" class="nr-select" style="min-width: 0; width: 100%">
                                <option value="">— not marked —</option>
                                @foreach ($statuses as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                            </select>
                        </td>
                        <td><input type="time" wire:model.blur="rows.{{ $e->id }}.in" class="nr-select" style="min-width: 0; width: 100%; background-image: none; padding-right: .6rem"></td>
                        <td><input type="time" wire:model.blur="rows.{{ $e->id }}.out" class="nr-select" style="min-width: 0; width: 100%; background-image: none; padding-right: .6rem"></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="nr-empty">No employees yet — add them in HR → Employees.</td></tr>
                @endforelse
            </tbody>
        </table>
        <p class="nr-empty" style="margin-top: 10px">Changes save by themselves. Choose a status before times. Staff linked to a login can also check in from "My HR".</p>
    </div>
</x-filament-panels::page>
