@php
    use App\Filament\Support\Ui;
    use App\Models\SmsCampaign;
    use App\Services\Campaigns\Campaigns;
    $r = $this->record;
    $svc = app(Campaigns::class);
    $draft = $r->status === SmsCampaign::DRAFT;
    $n = $svc->counts($r);
    $res = $draft ? null : $svc->result($r);
    $rules = Campaigns::describe((array) $r->filters);
    $price = $svc->price();
@endphp
<x-filament-panels::page>
    <div class="nr-tk-grid" @if ($r->status === SmsCampaign::SENDING) wire:poll.15s @endif>
        <div style="min-width:0;display:grid;gap:1.2rem;align-content:start">
            @if (! $draft)
                <div class="nr-rd-stats">
                    <div class="nr-card"><span>Sent</span><b>{{ number_format($n['sent']) }} / {{ number_format($r->people) }}</b></div>
                    <div class="nr-card"><span>Not yet</span><b>{{ number_format($n['left']) }}</b></div>
                    <div class="nr-card"><span>Did not go</span><b>{{ number_format($n['failed'] + $n['skipped']) }}</b></div>
                </div>
                <div class="nr-card">
                    <h3 class="nr-ap-h">Sales after the SMS</h3>
                    <div class="nr-gr-facts">
                        <div><span>Customers who bought</span><b>{{ number_format($res['people']) }}{{ $n['sent'] > 0 ? ' ('.round($res['people'] / $n['sent'] * 100, 1).'%)' : '' }}</b></div>
                        <div><span>Orders</span><b>{{ number_format($res['orders']) }}</b></div>
                        <div><span>Amount</span><b>{{ Ui::money($res['amount']) }}</b></div>
                    </div>
                    <p class="nr-empty" style="margin-top:10px">Orders in the {{ Campaigns::RESULT_DAYS }} days after each person got the SMS. Some of them might have bought without it too.</p>
                </div>
            @endif
            <div class="nr-card">
                <h3 class="nr-ap-h">SMS</h3>
                <p class="nr-sms-bubble">{{ $svc->render($r->message, 'Rahim Uddin', null) }}</p>
            </div>
        </div>
        <aside class="nr-tk-side nr-gr-side">
            <div class="nr-card">
                <div class="nr-gr-head"><h3 class="nr-ap-h">Campaign</h3><div>{!! Ui::pill(...$r->state())->toHtml() !!}</div></div>
                @if ($draft)
                    @php($e = $svc->estimate($r->message, (array) $r->filters))
                    <dl class="nr-gr-dl">
                        <dt>People</dt><dd>{{ number_format($e['people']) }}</dd>
                        <dt>SMS in all</dt><dd>{{ number_format($e['total']) }}</dd>
                        <dt>Cost, about</dt><dd>{{ $price > 0 ? '৳'.number_format($e['cost'], 2) : '—' }}</dd>
                    </dl>
                @else
                    <dl class="nr-gr-dl">
                        <dt>{{ $r->send_at?->isFuture() ? 'Starts' : 'Started' }}</dt><dd>{{ $r->send_at?->format('d M Y, g:i A') }}</dd>
                        @if ($r->finished_at)<dt>Finished</dt><dd>{{ $r->finished_at->format('d M Y, g:i A') }}</dd>@endif
                        <dt>SMS in all</dt><dd>{{ number_format($r->parts) }}</dd>
                        <dt>Cost, about</dt><dd>{{ $price > 0 ? '৳'.number_format($r->parts * $price, 2) : '—' }}</dd>
                    </dl>
                @endif
            </div>
            <div class="nr-card"><h3 class="nr-ap-h">Who gets it</h3>
                @if ($rules)<ul style="display:grid;gap:.35rem">@foreach ($rules as $x)<li>{{ $x }}</li>@endforeach</ul>@else<p class="nr-empty">All customers.</p>@endif
            </div>
        </aside>
    </div>
</x-filament-panels::page>
