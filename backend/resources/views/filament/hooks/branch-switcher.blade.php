@php
    $u = auth()->user();
    $on = \App\Support\Branches::enabled();
    $opts = $on ? \App\Support\Branches::switcherOptions($u) : [];
    $sel = $on ? \App\Support\Branches::selectedId() : null;
    $all = $on && \App\Support\Branches::canSeeAll($u);
    $only = $on && ! $opts ? \App\Models\Branch::find(\App\Support\Branches::currentId()) : null;
@endphp
@if ($on)
    @if ($opts)
        <form method="POST" action="{{ route('admin.branch.switch') }}" class="nr-branch-switch" title="Branch">
            @csrf
            <input type="hidden" name="back" value="{{ url()->current() }}">
            <x-filament::icon icon="heroicon-o-building-storefront" />
            <select name="branch" onchange="this.form.submit()" aria-label="Branch">
                @if ($all)<option value="0" @selected(! $sel)>All branches</option>@endif
                @foreach ($opts as $id => $name)
                    <option value="{{ $id }}" @selected($sel === (int) $id || (! $all && ! $sel && $loop->first))>{{ $name }}</option>
                @endforeach
            </select>
        </form>
    @elseif ($only)
        <span class="nr-branch-switch" title="Your branch"><x-filament::icon icon="heroicon-o-building-storefront" /><span>{{ $only->name }}</span></span>
    @endif
@endif
@if (\App\Sync\Node::isLocal())
    @php
        $okAt = \App\Sync\Agent::state('last_ok_at');
        $online = $okAt && now()->diffInMinutes(\Illuminate\Support\Carbon::parse($okAt)) < 3;
        $wait = \App\Sync\Agent::pending();
    @endphp
    <a href="{{ \App\Filament\Pages\OfflineSync::getUrl() }}" class="nr-sync-badge {{ $online ? 'is-on' : 'is-off' }}"
       title="{{ $online ? 'Connected to the main site' : 'No connection — working on this computer; syncs automatically later' }}">
        <span class="dot"></span>{{ $online ? 'Online' : 'Offline' }}@if ($wait > 0)<small>· {{ $wait }} waiting</small>@endif
    </a>
@endif
