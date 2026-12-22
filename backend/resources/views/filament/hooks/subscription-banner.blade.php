{{-- সাবস্ক্রিপশন (v1.38.0): মেয়াদ শেষের ৭ দিন আগে থেকে সতর্কবার্তা; Livewire অনুরোধে 402 এলে "মেয়াদ শেষ" পেজে --}}
@php($msg = auth()->check() ? \App\Support\Subscription::warning() : null)
@if ($msg)
    <div class="nr-sub-banner" role="status">
        <x-filament::icon icon="heroicon-m-exclamation-triangle" class="nr-sub-banner-icon" />
        <span>{{ $msg }}</span>
        @if (auth()->user()?->isDeveloper() && filament()->getCurrentPanel()?->getId() === 'admin')
            <a href="{{ \App\Filament\Pages\SubscriptionSettings::getUrl() }}">Manage</a>
        @endif
    </div>
@endif
<script>
    document.addEventListener('livewire:init', () => {
        Livewire.hook('request', ({ fail }) => {
            fail(({ status, preventDefault }) => {
                if (status === 402) { preventDefault(); window.location.href = @js(route('subscription.expired')); }
            });
        });
    });
</script>
