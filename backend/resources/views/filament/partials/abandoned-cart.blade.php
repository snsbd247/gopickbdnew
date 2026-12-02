<dl class="nr-od-dl">
    <div><dt>Name</dt><dd class="nr-bn">{{ $r->name ?: '—' }}</dd></div>
    <div><dt>Phone</dt><dd>{{ $r->phone }}</dd></div>
    <div><dt>Address</dt><dd class="nr-bn">{{ $r->address ?: '—' }}</dd></div>
    <div><dt>Wanted</dt><dd class="nr-bn">{{ $wanted ?: '—' }}</dd></div>
    <div><dt>Source</dt><dd>{{ $r->source === 'landing_page' ? 'Landing page /lp/'.($r->landingPage?->slug ?? '?') : 'Website' }}</dd></div>
    <div><dt>Status</dt><dd>{{ ucfirst($r->status) }}</dd></div>
    <div><dt>Note</dt><dd class="nr-bn">{{ $r->note ?: '—' }}</dd></div>
    <div><dt>First seen</dt><dd>{{ $r->created_at?->format('M j, Y h:i A') }}</dd></div>
    <div><dt>Last seen</dt><dd>{{ $r->updated_at?->format('M j, Y h:i A') }} ({{ $r->updated_at?->diffForHumans() }})</dd></div>
</dl>
