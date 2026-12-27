@php
    $roles = $this->roles();
    $matrix = $this->matrix();
    $abilities = \App\Support\Permissions::ABILITIES;
    $locked = $this->locked();
    $viewOnly = $this->viewOnly();
    $current = collect($roles)->firstWhere('name', $this->role);
@endphp
<x-filament-panels::page>
    <div class="nr-roles">
        {{-- বাম: রোলের তালিকা + নতুন রোল --}}
        <aside class="nr-roles-list">
            @foreach ($roles as $r)
                <button type="button" wire:click="$set('role', @js($r['name']))" @class(['nr-role-item', 'is-on' => $r['name'] === $this->role])>
                    <span class="nr-role-name">{{ $r['label'] }}</span>
                    <span class="nr-role-meta">{{ $r['users'] }} {{ $r['users'] === 1 ? 'user' : 'users' }}{{ $r['built_in'] ? '' : ' · custom' }}</span>
                </button>
            @endforeach
            <form wire:submit="createRole" class="nr-role-new">
                <input type="text" wire:model="newRole" maxlength="40" placeholder="New role name, e.g. Store keeper" aria-label="New role name">
                <x-filament::button type="submit" size="sm" icon="heroicon-o-plus">Add role</x-filament::button>
            </form>
            <x-filament::button tag="a" color="gray" size="sm" :href="\App\Filament\Resources\UserResource::getUrl()" icon="heroicon-o-users">Give roles to staff</x-filament::button>
        </aside>

        {{-- ডান: টিকের তালিকা --}}
        <section class="nr-card nr-roles-matrix">
            <div class="nr-card-head">
                <div>
                    <h3>{{ $current['label'] ?? '' }}</h3>
                    @if ($current['description'] ?? null)<p class="nr-muted">{{ $current['description'] }}</p>@endif
                </div>
                @unless ($locked)
                    <div class="nr-roles-actions">
                        @unless ($current['built_in'] ?? true)
                            <x-filament::button color="danger" outlined size="sm" icon="heroicon-o-trash" wire:click="deleteRole"
                                wire:confirm="Delete this role? Staff who have it lose these permissions.">Delete role</x-filament::button>
                        @endunless
                        <x-filament::button size="sm" icon="heroicon-o-check" wire:click="save">Save</x-filament::button>
                    </div>
                @endunless
            </div>

            {{-- ২ ধাপের লগইন (v1.49.0): রোল ধরে বাধ্যতামূলক --}}
            <p class="nr-roles-note">2-step login (code from a phone app): <b>{{ $this->needsTwoStep() ? 'required for this role' : 'optional' }}</b>
                <button type="button" class="nr-chip" wire:click="toggleTwoStep"
                    wire:confirm="{{ $this->needsTwoStep() ? 'Make 2-step login optional for this role?' : 'Everyone with this role must set up an authenticator app the next time they open the admin. Continue?' }}">{{ $this->needsTwoStep() ? 'Make optional' : 'Make required' }}</button></p>

            @if ($locked)
                <p class="nr-roles-note">Super Admin can do everything. This role cannot be changed.</p>
            @else
                @if ($viewOnly)
                    <p class="nr-roles-note">Shareholder is view only: only the <b>View</b> boxes can be ticked.</p>
                @endif
                <div class="nr-roles-scroll">
                    <table class="nr-roles-table">
                        <thead>
                            <tr>
                                <th>Menu</th>
                                @foreach ($abilities as $ab => $abLabel)<th>{{ $abLabel }}</th>@endforeach
                                <th><span class="sr-only">All</span></th>
                            </tr>
                        </thead>
                        @foreach ($matrix as $group => $rows)
                            <tbody>
                                <tr class="nr-roles-group"><th colspan="{{ count($abilities) + 2 }}">{{ $group }}</th></tr>
                                @foreach ($rows as $key => [$label, $has])
                                    <tr>
                                        <td>{{ $label }}</td>
                                        @foreach ($abilities as $ab => $abLabel)
                                            <td>
                                                @if (in_array($ab, $has, true))
                                                    <input type="checkbox" wire:model="grants.{{ $key }}.{{ $ab }}" aria-label="{{ $label }}: {{ $abLabel }}"
                                                        @disabled($viewOnly && $ab !== 'view')>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td><button type="button" class="nr-roles-all" wire:click="toggleRow(@js($key))">All</button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
                <div class="nr-roles-foot">
                    <p class="nr-muted">Only Super Admin: {{ implode(', ', \App\Support\Permissions::SUPER_ADMIN_ONLY) }}. Menus of switched-off modules are not listed.</p>
                    <x-filament::button icon="heroicon-o-check" wire:click="save">Save</x-filament::button>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
