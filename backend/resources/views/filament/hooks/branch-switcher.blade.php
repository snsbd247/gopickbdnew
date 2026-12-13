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
