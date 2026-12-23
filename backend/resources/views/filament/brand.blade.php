@php($seller = filament()->getCurrentPanel()?->getId() === 'vendor')
@php($name = $seller ? \App\Support\Brand::name() : \App\Support\Brand::adminName())
{{-- অ্যাডমিন প্যানেলে কোম্পানির নাম বা সেটিং-এর কাস্টম নাম (মালিক 2026-12-23; আগে কোডে লেখা "Smart POS 365" ছিল),
     বিক্রেতার প্যানেলে দোকানের নাম। নাম সবসময় এক লাইনে: জায়গা না হলে নিচের স্ক্রিপ্ট ফন্ট ছোট করে।
     wire:ignore — লগইন পেজ Livewire, ফর্ম জমা দিলে ছোট-করা ফন্ট যেন মুছে না যায়। --}}
<div class="nr-brand{{ $seller ? '' : ' nr-brand-app' }}" wire:ignore>
    <div class="nr-brand-row">
        @if ($logo = \App\Support\Brand::logoRound())
            <img src="{{ $logo }}" alt="" style="height: 40px; width: 40px; border-radius: 999px; object-fit: cover; background: #fff">
        @else
        <svg viewBox="0 0 48 48" aria-hidden="true" fill="none" stroke="#fff" stroke-width="1.6" stroke-linecap="round">
            <path d="M8 42 C18 32 26 22 40 6"/>
            <path d="M16 33 C11 31 8 27 8 22 C13 23 16 27 16 33 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M22 26 C18 22 17 17 19 12 C23 15 24 21 22 26 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M28 19 C27 14 29 10 33 7 C35 11 33 16 28 19 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M21 31 C26 31 30 29 32 25 C27 24 23 26 21 31 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M30 22 C34 22 37 20 39 16 C35 15 32 17 30 22 Z" fill="#fff" fill-opacity=".9"/>
            <path d="M40 6 L43 3" stroke-width="1.2"/>
        </svg>
        @endif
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
    @if ($seller)
        <span class="nr-brand-sub">Seller Panel</span>
    @endif
</div>
