{{-- Due book: কাস্টমারের বাকি বিল আর কিস্তির অবস্থা (পপ-আপের উপরে) --}}
@php
    $m = fn ($v) => '৳ '.\App\Services\Report\DashboardData::bdt((float) $v);
    $tone = ['paid' => ['Paid', 'green'], 'overdue' => ['Overdue', 'red'], 'due_today' => ['Today', 'amber'], 'partial' => ['Part paid', 'blue'], 'upcoming' => ['Upcoming', 'gray']];
@endphp
<div class="nr-due-plan">
    @foreach ($bills as $o)
        @php($plan = \App\Services\Due\DueBook::plan($o))
        <div class="bill">
            <div class="top"><b>#{{ $o->order_no }}</b> · {{ $o->created_at->format('M j, Y') }} · bill {{ $m($o->total) }} · <b>due {{ $m($o->posDue()) }}</b></div>
            @if ($plan)
                <table>
                    @foreach ($plan as $p)
                        <tr>
                            <td>{{ $p['i']->seq }}</td>
                            <td>{{ $p['i']->due_date->format('M j, Y') }}</td>
                            <td>{{ $m($p['i']->amount) }}</td>
                            <td>{!! \App\Filament\Support\Ui::pill(...$tone[$p['state']])->toHtml() !!}@if ($p['state'] !== 'paid' && $p['paid'] > 0) <span class="sub">{{ $m($p['left']) }} left</span>@endif</td>
                        </tr>
                    @endforeach
                </table>
            @else
                <p class="sub">No instalments — the whole due is open.</p>
            @endif
        </div>
    @endforeach
</div>
