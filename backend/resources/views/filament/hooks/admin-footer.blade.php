{{-- অ্যাডমিন প্যানেলের নিচে কপিরাইট (মালিক 2026-12-22) — লেখা config('app.admin_footer') থেকে, {year} = এই বছর; প্রিন্টে লুকানো --}}
@php($text = trim((string) config('app.admin_footer')))
@if ($text !== '')
<footer class="nr-footer">{{ str_replace('{year}', now()->format('Y'), $text) }}</footer>
<style>
    .nr-footer { text-align: center; font-size: .78rem; line-height: 1.5; color: #8a8290; padding: 1rem 1rem 1.25rem; }
    .dark .nr-footer { color: #9ca3af; }
    @media (max-width: 767px) { .nr-footer { padding-bottom: calc(5.5rem + env(safe-area-inset-bottom)); } }
    @media print { .nr-footer { display: none; } }
</style>
@endif
