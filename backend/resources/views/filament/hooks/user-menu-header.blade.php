{{-- প্রোফাইল মেনুর উপরের কার্ড: ছবি, নাম, ইমেইল, রোল --}}
@php($u = auth()->user())
@if ($u)
    <div class="nr-um-head">
        <img src="{{ $u->getFilamentAvatarUrl() }}" alt="" class="nr-um-avatar">
        <div class="nr-um-who">
            <strong>{{ $u->name }}</strong>
            <span>{{ $u->email }}</span>
            <em>{{ \Illuminate\Support\Str::of($u->getRoleNames()->first() ?? ($u->isVendor() ? 'seller' : 'staff'))->replace('_', ' ')->title() }}</em>
        </div>
    </div>
@endif
