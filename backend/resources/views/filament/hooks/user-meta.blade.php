@php($u = auth()->user())
@if ($u)
    <div class="nr-user-meta">
        <strong>{{ $u->isSuperAdmin() ? 'Admin' : $u->name }}</strong>
        <span>{{ \Illuminate\Support\Str::of($u->getRoleNames()->first() ?? 'staff')->replace('_', ' ')->title() }}</span>
    </div>
@endif
