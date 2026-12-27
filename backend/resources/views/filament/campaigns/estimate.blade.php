<div style="display:grid;gap:.9rem">
    <dl class="nr-gr-dl">
        <dt>People</dt><dd><b>{{ number_format($e['people']) }}</b></dd>
        <dt>SMS for each</dt><dd>{{ $e['parts'] }}</dd>
        <dt>SMS in all</dt><dd>{{ number_format($e['total']) }}</dd>
        <dt>Cost, about</dt><dd>@if ($price > 0)<b>৳{{ number_format($e['cost'], 2) }}</b>@else<span class="muted">Write the price of one SMS in campaign settings</span>@endif</dd>
    </dl>
    <div>
        <span class="muted" style="font-size:.86rem">The customer sees</span>
        <p class="nr-sms-bubble">{{ $e['text'] ?: '—' }}</p>
    </div>
</div>
