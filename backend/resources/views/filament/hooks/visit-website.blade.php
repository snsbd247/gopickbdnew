{{-- অনলাইন স্টোর বন্ধ থাকলে ওয়েবসাইট নেই (/ → admin login), তাই বাটনও নেই (মালিক 2026-12-24) --}}
@if (\App\Support\SalesChannels::online())
@if (! empty($top))
    <a href="{{ \App\Sync\Node::isLocal() ? \App\Sync\Node::get('cloud_url') : url('/') }}" target="_blank" rel="noopener" class="nr-visit-top">
        <x-filament::icon icon="heroicon-o-globe-alt" />
        <span>Visit Website</span>
    </a>
@else
    <div class="nr-visit-wrap">
        <a href="{{ \App\Sync\Node::isLocal() ? \App\Sync\Node::get('cloud_url') : url('/') }}" target="_blank" rel="noopener" class="nr-visit">
            Visit Website
            <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" />
        </a>
    </div>
@endif
@endif
