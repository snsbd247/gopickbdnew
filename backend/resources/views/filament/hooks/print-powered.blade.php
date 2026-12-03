{{-- যেকোনো অ্যাডমিন পেজ (রিপোর্ট, লেজার, POS রিপোর্ট) প্রিন্ট করলে প্রতি পাতার নিচে মাঝখানে --}}
@if (config('app.powered_by'))
<div class="nr-powered-by">{{ config('app.powered_by') }}</div>
<style>
    .nr-powered-by { display: none; }
    @media print { .nr-powered-by { display: block; position: fixed; bottom: 0; left: 0; right: 0; text-align: center; font-size: 10px; color: #666; background: #fff; } }
</style>
@endif
