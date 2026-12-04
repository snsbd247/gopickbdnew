@php($u = auth()->user())
@if ($u)
    {{-- নাম/রোল/⌄-এ চাপলেও প্রোফাইল মেনু খোলে (মালিক 2026-12-04: আগে শুধু ছবিতে চাপলে খুলত) --}}
    <div class="nr-user-meta" role="button" tabindex="0" aria-label="Open profile menu" x-data
         x-on:click.stop="$el.closest('.fi-topbar').querySelector('.fi-user-menu .fi-dropdown-trigger')?.click()"
         x-on:keydown.enter.prevent.stop="$el.closest('.fi-topbar').querySelector('.fi-user-menu .fi-dropdown-trigger')?.click()">
        <strong>{{ $u->isSuperAdmin() ? 'Admin' : $u->name }}</strong>
        <span>{{ \Illuminate\Support\Str::of($u->getRoleNames()->first() ?? 'staff')->replace('_', ' ')->title() }}</span>
    </div>
@endif
