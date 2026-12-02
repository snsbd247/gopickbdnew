<dl class="nr-od-dl">
    <div><dt>IP address</dt><dd class="nr-mono">{{ $first->ip ?: '—' }} @if ($ipViews) <span class="muted">({{ $ipViews }} page views from this IP in total)</span>@endif</dd></div>
    <div><dt>Came from</dt><dd>{{ \App\Filament\Pages\Visitors::SOURCES[$views->first()?->source] ?? $views->first()?->source }} @if ($views->first()?->referrer)· <span class="nr-mono" style="word-break:break-all">{{ $views->first()->referrer }}</span>@endif @if ($views->first()?->utm_campaign)· campaign {{ $views->first()->utm_campaign }}@endif</dd></div>
    <div><dt>Device</dt><dd>{{ ucfirst((string) $first->device) }} · {{ $first->browser ?: '—' }} · {{ $first->os ?: '—' }}</dd></div>
    <div><dt>Visit</dt><dd>{{ $views->count() }} pages · {{ $views->first()?->created_at?->format('M j, h:i A') }} → {{ $views->last()?->created_at?->format('h:i A') }}</dd></div>
</dl>
<ol class="nr-od-tl" style="margin-top:1rem">
    @foreach ($views as $v)
        <li class="done {{ $loop->first ? 'first' : '' }}">
            <span class="dot"></span>
            <div><b><a class="nr-od-link" href="{{ url($v->path) }}" target="_blank" rel="noopener">{{ $v->path }}</a></b>
                <span>{{ $v->created_at->format('h:i:s A') }} · {{ \App\Filament\Pages\Visitors::PAGE_TYPES[$v->page_type] ?? $v->page_type }}</span></div>
        </li>
    @endforeach
</ol>
