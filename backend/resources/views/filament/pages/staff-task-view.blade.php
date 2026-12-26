@php
    use App\Filament\Support\Ui;
    use App\Models\StaffTask;
    $t = $this->record->load(['employee.designation', 'assigner', 'events.user']);
    $canEdit = \App\Filament\Resources\StaffTaskResource::canEdit($t);
@endphp
<x-filament-panels::page>
    @include('filament.partials.staff-task-body', ['t' => $t, 'canEdit' => $canEdit, 'wire' => 'setStatus'])
</x-filament-panels::page>
