@php($seller = filament()->getCurrentPanel()?->getId() === 'vendor')
@php($name = $seller ? \App\Support\Brand::name() : \App\Support\Brand::adminName())
{{-- অ্যাডমিন প্যানেলে কোম্পানির নাম বা সেটিং-এর কাস্টম নাম (মালিক 2026-12-23; আগে কোডে লেখা "Smart POS 365" ছিল),
     বিক্রেতার প্যানেলে দোকানের নাম। নাম সবসময় এক লাইনে: জায়গা না হলে নিচের স্ক্রিপ্ট ফন্ট ছোট করে।
     wire:ignore — লগইন পেজ Livewire, ফর্ম জমা দিলে ছোট-করা ফন্ট যেন মুছে না যায়। --}}
<div class="nr-brand{{ $seller ? '' : ' nr-brand-app' }}" wire:ignore>
    {{-- Main logo (wide) আপলোড থাকলে শুধু লোগো, না থাকলে শুধু নাম — দুটো একসাথে নয় (মালিক 2026-12-26) --}}
    @if ($wide = \App\Support\Brand::logo())
    <div class="nr-brand-row nr-brand-logo-only">
        <img src="{{ $wide }}" alt="{{ $name }}" title="{{ $name }}" style="max-height: 48px; max-width: 100%; width: auto; object-fit: contain">
    </div>
    @else
    <div class="nr-brand-row">
        <span class="nr-brand-name"@if (mb_strlen($name) > 16) title="{{ $name }}"@endif>{{ $name }}</span>
        <script>
            (function (el) {
                if (! el) return;
                // জায়গা না হওয়া পর্যন্ত ফন্ট ০.৫px করে ছোট, সবচেয়ে ছোট 11px; তারপরও না ধরলে CSS-এর "…"
                function fit() {
                    el.style.fontSize = '';
                    if (! el.clientWidth) return; // সাইডবার বন্ধ/লুকানো — খুললে আবার মাপা হয়
                    var size = parseFloat(getComputedStyle(el).fontSize), n = 0;
                    var over = function () {
                        if (el.scrollWidth > el.clientWidth) return true;
                        var r = document.createRange(); r.selectNodeContents(el);
                        return r.getBoundingClientRect().width - el.getBoundingClientRect().width > .1;
                    };
                    while (size > 11 && n++ < 40 && over()) {
                        size = Math.max(11, size - .5);
                        el.style.fontSize = size + 'px';
                    }
                }
                fit();
                // সাইডবার খোলা/বন্ধ, মোবাইলের মেনু, জানালার মাপ বদলালে আবার মাপে (যে বক্সের মাপ নামের ওপর নির্ভর করে না)
                var box = el.closest('.fi-sidebar-header > div') || el.closest('.fi-simple-header') || document.documentElement;
                if (window.ResizeObserver) new ResizeObserver(fit).observe(box); else window.addEventListener('resize', fit);
            })(document.currentScript && document.currentScript.previousElementSibling);
        </script>
    </div>
    @endif
    @if ($seller)
        <span class="nr-brand-sub">Seller Panel</span>
    @endif
</div>
