{{-- প্রোফাইলের ছোট কার্ড: [লেবেল, মান, নিচের লেখা, রং] --}}
<div class="nr-pcards">
    @foreach ($cards as [$label, $value, $sub, $tone])
        <div class="t-{{ $tone }}"><span>{{ $label }}</span><b>{{ $value }}</b>@if ($sub)<small>{{ $sub }}</small>@endif</div>
    @endforeach
</div>
<style>
    .nr-pcards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: .7rem; }
    .nr-pcards > div { background: #fff; border: 1px solid #eee2e8; border-radius: .8rem; padding: .75rem .9rem; border-top: 3px solid var(--c); }
    .nr-pcards span { display: block; font-size: .75rem; color: #8a7480; }
    .nr-pcards b { display: block; font-size: 1.2rem; margin-top: .1rem; color: #1f1720; }
    .nr-pcards small { display: block; font-size: .72rem; color: #9b8f96; margin-top: .1rem; }
    .nr-pcards .t-blue { --c: #2D7FE0; } .nr-pcards .t-green { --c: #1E9E57; } .nr-pcards .t-red { --c: #D33A2C; }
    .nr-pcards .t-red b { color: #B3261E; } .nr-pcards .t-amber { --c: #E08A00; } .nr-pcards .t-purple { --c: #6B45D8; } .nr-pcards .t-gray { --c: #9b8f96; }
    .dark .nr-pcards > div { background: transparent; border-color: #3f3f46; } .dark .nr-pcards b { color: #f4f4f5; }
</style>
