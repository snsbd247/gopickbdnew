{{-- অ্যাডমিন প্যানেলের নিচে কপিরাইট (মালিক 2026-12-22) — লেখা config('app.admin_footer') থেকে, {year} = এই বছর; প্রিন্টে লুকানো --}}
@php($text = trim((string) config('app.admin_footer')))
@if ($text !== '')
<footer class="nr-footer">{{ str_replace('{year}', now()->format('Y'), $text) }}</footer>
<style>
    /* পেজের একদম শেষে (মালিক 2026-12-22): ছোট পেজে স্ক্রিনের একেবারে নিচে (margin-top:auto), লম্বা পেজে শেষে স্ক্রল করলে; স্ক্রিনে আটকে থাকে না */
    .fi-main-ctn:has(> .nr-footer) { min-height: 100vh; min-height: 100dvh; } /* Filament-এর h-full-এ কলাম স্ক্রিনের চেয়ে ছোট থাকে */
    .nr-footer { margin-top: auto; text-align: center; font-size: .75rem; line-height: 1.45; color: #8a8290; padding: .9rem 1rem 1rem; }
    .dark .nr-footer { color: #9ca3af; }
    /* মোবাইল: নিচের ট্যাব বারের (≈78px) পেছনে যেন ঢাকা না পড়ে */
    @media (max-width: 767px) { .fi-main-ctn .nr-footer { font-size: .68rem; padding-bottom: calc(5.6rem + env(safe-area-inset-bottom)); } }
    @media print { .nr-footer { display: none; } }
</style>
@endif
