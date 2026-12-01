@php($counts = $this->counts())
<x-filament-panels::page>
    <div class="nr-grid-3">
        @foreach (\App\Filament\Pages\Roles::CAPABILITIES as $role => $caps)
            <div class="nr-card">
                <div class="nr-card-head">
                    <h3>{{ \Illuminate\Support\Str::of($role)->replace('_', ' ')->title() }}</h3>
                    <span class="nr-pill nr-pill-pink">{{ $counts[$role] ?? 0 }} {{ ($counts[$role] ?? 0) === 1 ? 'user' : 'users' }}</span>
                </div>
                <ul class="nr-list">
                    @foreach ($caps as $c)
                        <li class="{{ str_starts_with($c, 'Not:') ? 'is-no' : '' }}">{{ $c }}</li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>
    <div>
        <x-filament::button tag="a" :href="\App\Filament\Resources\UserResource::getUrl()" icon="heroicon-o-users">Manage staff</x-filament::button>
    </div>
</x-filament-panels::page>
