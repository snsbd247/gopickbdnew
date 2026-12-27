@php
    $data = $this->monthData();
    $hr = \App\Services\Hrm\HrService::class;
    $picked = $person && isset($data['rows'][$person]) ? $data['rows'][$person] : null;
    $num = fn ($v) => $v ? (string) $v : '0';
@endphp
@if ($picked)
    <div class="nr-card" wire:key="am-one-{{ $person }}-{{ $month }}">
        <div class="nr-card-head">
            <h3>{{ $picked['employee']->name }} · {{ \Illuminate\Support\Carbon::parse($month.'-01')->format('F Y') }}</h3>
            <button type="button" class="nr-chip" wire:click="$set('person', null)">Close</button>
        </div>
        <div class="nr-am-sum">
            <span>Present <b>{{ $picked['sum']['present'] }}</b></span><span>Late <b>{{ $picked['sum']['late'] }}</b></span><span>Early out <b>{{ $picked['sum']['early'] }}</b></span>
            <span>Half day <b>{{ $picked['sum']['half_day'] }}</b></span><span>Absent <b>{{ $picked['sum']['absent'] }}</b></span><span>Leave <b>{{ $picked['sum']['leave'] }}</b></span><span>Not marked <b>{{ $picked['sum']['none'] }}</b></span>
            <span>Hours <b>{{ $am::hours($picked['sum']['minutes']) }}</b></span><span>Overtime <b>{{ $picked['sum']['overtime'] }} h</b></span>
        </div>
        <div class="nr-table-wrap">
            <table class="nr-am">
                <thead><tr><th class="who">Day</th><th>Status</th><th>In</th><th>Out</th><th>Late in</th><th>Early out</th><th>Hours</th></tr></thead>
                <tbody>
                    @foreach ($data['days'] as $d)
                        @php
                            $c = $picked['cells'][$d['date']];
                        @endphp
                        @continue($c['code'] === 'blank')
                        <tr>
                            <td class="who"><button type="button" wire:click="goDay('{{ $d['date'] }}')">{{ $d['d'] }} {{ $d['dow'] }}</button></td>
                            <td><span class="nr-am-c is-{{ $c['code'] }}" style="width: auto; padding: 0 .55rem">{{ $am::CODES[$c['code']][1] }}</span>@if ($c['note'])<small class="nr-empty"> {{ $c['note'] }}</small>@endif</td>
                            <td>{{ $c['in'] ?: '—' }}</td><td>{{ $c['out'] ?: '—' }}</td>
                            <td>{{ $c['late'] ? $hr::minutesLabel($c['late']) : '—' }}</td><td>{{ $c['early'] ? $hr::minutesLabel($c['early']) : '—' }}</td><td>{{ $am::hours($c['minutes']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
<div class="nr-card">
    @if ($data['rows'])
        <div class="nr-table-wrap">
            <table class="nr-am is-grid">
                <thead><tr>
                    <th class="who">Employee</th><th>Present</th><th>Late</th><th>Early</th><th>Absent</th><th>Leave</th><th class="t sep">Hours</th>
                    @foreach ($data['days'] as $d)<th class="day">{{ $d['d'] }}<small>{{ substr($d['dow'], 0, 2) }}</small></th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach ($data['rows'] as $id => $r)
                        <tr wire:key="am-{{ $id }}">
                            <td class="who"><button type="button" wire:click="$set('person', {{ $id }})">{{ $r['employee']->name }}</button><small>{{ $r['employee']->employee_code }}</small></td>
                            @foreach (['present', 'late', 'early', 'absent', 'leave'] as $k)<td @class(['t', 'zero' => ! $r['sum'][$k]])>{{ $num($r['sum'][$k]) }}</td>@endforeach
                            <td class="t sep">{{ $am::hours($r['sum']['minutes']) }}</td>
                            @foreach ($r['cells'] as $date => $c)
                                <td class="day">@if ($c['code'] !== 'blank')<span class="nr-am-c is-{{ $c['code'] }}{{ $c['early'] ? ' has-early' : '' }}" title="{{ $am::CODES[$c['code']][1] }}{{ $c['in'] ? ' · In '.$c['in'] : '' }}{{ $c['out'] ? ' · Out '.$c['out'] : '' }}{{ $c['note'] ? ' · '.$c['note'] : '' }}">{{ $am::CODES[$c['code']][0] }}</span>@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="nr-at-keys">
            @foreach ($am::CODES as $k => [$short, $long])@if ($short !== '')<span><span class="nr-am-c is-{{ $k }}">{{ $short }}</span> {{ $long }}</span>@endif @endforeach
        </div>
        <p class="nr-empty" style="margin-top: 10px">Press a name to see each day with in and out times. A red line under a day means early out. Late days are counted the same way as in Payroll. Payroll takes a working day that is not marked as absent.</p>
    @else
        <p class="nr-empty">No staff match this filter.</p>
    @endif
</div>
