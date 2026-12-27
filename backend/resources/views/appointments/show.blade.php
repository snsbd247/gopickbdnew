<x-public-page title="Your booking">
    <div class="card">
        <h1>{{ $a->service_name }}</h1>
        <p class="state">{{ ['booked' => 'We got your booking. We will confirm it soon.', 'confirmed' => 'Your booking is confirmed', 'arrived' => 'You are here', 'done' => 'Finished. Thank you!', 'no_show' => 'You did not come', 'cancelled' => 'Cancelled'][$a->status] }}</p>
        <dl>
            <dt>When</dt><dd>{{ $a->when() }}</dd>
            @if ($a->staff)<dt>With</dt><dd>{{ $a->staff->name }}</dd>@endif
            @if ($a->plate)<dt>Vehicle</dt><dd>{{ $a->plate }}</dd>@endif
            <dt>Name</dt><dd>{{ $a->name }}</dd>
        </dl>
        @if ($a->isOpen() && $a->starts_at->isFuture())
            <form method="post" action="{{ url('/a/'.$a->token) }}">@csrf<button class="plain" onclick="return confirm('Cancel this booking?')">Cancel this booking</button></form>
        @elseif ($canBook)
            <a class="btn" href="{{ url('/book') }}">Book again</a>
        @endif
    </div>
</x-public-page>
