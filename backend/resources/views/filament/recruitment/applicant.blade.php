@php
    use App\Filament\Support\Ui;
    use App\Models\JobApplicant;
    $a = $this->record->loadMissing('post.department', 'employee');
    $can = \App\Support\Permissions::can('recruitment', 'edit');
@endphp
<x-filament-panels::page>
    @if ($a->stage === 'interview' && $a->interview_at)<div class="nr-gr-alert">Interview on {{ $a->interview_at->format('l, j M Y, g:i A') }}{{ $a->interview_place ? ' at '.$a->interview_place : '' }}.</div>@endif
    <div class="nr-tk-grid">
        <div style="min-width:0;display:grid;gap:1.2rem">
            @if ($a->stage !== 'hired')
                <div class="nr-card" style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center"><span class="nr-empty">Stage</span>
                    @foreach ($this::steps() as $s)<button type="button" class="nr-chip {{ $a->stage === $s ? 'is-active' : '' }}" aria-pressed="{{ $a->stage === $s ? 'true' : 'false' }}" wire:click="stage('{{ $s }}')" @disabled(! $can || $a->stage === $s)>{{ JobApplicant::STAGES[$s][0] }}</button>@endforeach
                </div>
            @endif
            <div class="nr-card"><h3 class="nr-ap-h">What they wrote</h3><p style="white-space:pre-line;overflow-wrap:anywhere">{{ $a->about ?: 'Nothing written.' }}</p></div>
            <div class="nr-card"><h3 class="nr-ap-h">Your note</h3><p style="white-space:pre-line;overflow-wrap:anywhere">{{ $a->staff_note ?: 'No note yet.' }}</p></div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Application</h3><div>{!! Ui::pill(...JobApplicant::STAGES[$a->stage])->toHtml() !!}</div></div>
                <dl class="nr-gr-dl">
                    <dt>Job</dt><dd>{{ $a->post->title }}</dd>
                    <dt>Applied on</dt><dd>{{ $a->created_at->format('d M Y, g:i A') }}</dd>
                    <dt>Mobile</dt><dd><a href="tel:{{ $a->phone }}">{{ $a->phone }}</a></dd>
                    @if ($a->email)<dt>Email</dt><dd><a href="mailto:{{ $a->email }}">{{ $a->email }}</a></dd>@endif
                    @if ($a->address)<dt>Address</dt><dd>{{ $a->address }}</dd>@endif
                    <dt>Experience</dt><dd>{{ $a->experience ?: '—' }}</dd>
                    <dt>Wants</dt><dd>{{ $a->expected_salary ? Ui::money($a->expected_salary).' a month' : '—' }}</dd>
                    <dt>Marks</dt><dd>{{ $a->rating === null ? '—' : $a->rating.'/10' }}</dd>
                    @if ($a->employee)<dt>Employee</dt><dd>@if (\App\Filament\Resources\EmployeeResource::canAccess())<a href="{{ \App\Filament\Resources\EmployeeResource::getUrl('view', ['record' => $a->employee_id]) }}">{{ $a->employee->employee_code }}</a>@else{{ $a->employee->employee_code }}@endif</dd>@endif
                </dl>
            </div>
        </aside>
    </div>
</x-filament-panels::page>
