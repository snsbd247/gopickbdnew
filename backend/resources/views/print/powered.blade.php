@if (config('app.powered_by'))
<div class="powered-by" style="text-align: center; font-size: {{ $size ?? '11px' }}; color: #777; margin-top: {{ $gap ?? '14px' }}; clear: both">{{ config('app.powered_by') }}</div>
@endif
