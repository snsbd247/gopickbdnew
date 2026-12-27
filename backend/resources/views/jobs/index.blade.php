<x-public-page title="Jobs" index>
    <div class="card">
        <h1>Work with us</h1>
        @if ($jobs->isEmpty())
            <p>There is no open job right now. Please look again later.</p>
        @else
            <p class="muted">Open a job to read more and apply.</p>
            <div class="pick" style="margin-top:12px">
                @foreach ($jobs as $j)
                    <a href="{{ $j->url() }}">
                        <span><b>{{ $j->title }}</b><span class="muted">{{ collect([\App\Models\Employee::TYPES[$j->employment_type] ?? null, $j->department?->name, $j->place])->filter()->implode(' · ') }}</span></span>
                        @if ($j->closes_on)<span class="muted" style="text-align:right;white-space:nowrap">Apply by<br><b>{{ $j->closes_on->format('j M') }}</b></span>@endif
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</x-public-page>
