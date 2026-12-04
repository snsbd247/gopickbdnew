{{-- দোকানের পরিচয় সব প্রিন্টে একই নিয়মে (মালিক 2026-12-04):
     লোগো আপলোড থাকলে শুধু লোগো, না থাকলে শুধু নাম — দুটো একসাথে নয়।
     দরকারি: name, logo। ঐচ্ছিক: brandImgClass, brandTag (div), brandClass, brandStyle। --}}
@if (! empty($logo))
<img @if (! empty($brandImgClass)) class="{{ $brandImgClass }}" @endif src="{{ $logo }}" alt="{{ $name }}">
@else
<{{ $brandTag ?? 'div' }} @if (! empty($brandClass)) class="{{ $brandClass }}" @endif @if (! empty($brandStyle)) style="{{ $brandStyle }}" @endif>{{ $name }}</{{ $brandTag ?? 'div' }}>
@endif
