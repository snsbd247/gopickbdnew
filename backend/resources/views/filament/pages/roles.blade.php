@php
    use App\Support\Permissions;

    $roles = $this->roles();
    $matrix = $this->matrix();
    $abilities = Permissions::ABILITIES;
    $core = ['view', 'create', 'edit', 'delete'];
    $locked = $this->locked();
    $viewOnly = $this->viewOnly();
    $current = collect($roles)->firstWhere('name', $this->role);
    // গ্রুপ => [key => [টিক দেয়া যায় এমন কাজ]] — গোনা আর গ্রুপের বাটন ব্রাউজারেই চলে
    $map = array_map(fn ($rows) => array_map(fn ($r) => array_values(array_filter($r[1], fn ($a) => $this->tickable($a))), $rows), $matrix);
    $words = array_map(fn ($rows) => array_map(fn ($r) => mb_strtolower($r[0]), $rows), $matrix);
    $others = collect($roles)->reject(fn ($r) => Permissions::isLocked($r['name']) || $r['name'] === $this->role);
@endphp
<x-filament-panels::page>
    <div class="nr-roles" wire:key="roles-{{ $this->role }}"
        x-data="{
            q: '', dirty: false, open: {}, map: @js((object) $map), words: @js((object) $words),
            on(k, a) { return !! ($wire.grants?.[k]?.[a]) },
            put(k, a, v) { if (this.on(k, a) !== v) $wire.$set('grants.' + k + '.' + a, v, false) },
            {{-- View ছাড়া অন্য কাজ হয় না: অন্যটা দিলে View-ও বসে, View তুললে বাকিগুলোও ওঠে --}}
            picked(k, a, v) {
                this.dirty = true;
                if (v && a !== 'view') this.put(k, 'view', true);
                if (! v && a === 'view') this.keys(k).forEach(x => this.put(k, x, false));
            },
            keys(k) { for (const g in this.map) if (this.map[g][k]) return this.map[g][k]; return [] },
            group(g, how) {
                this.dirty = true;
                for (const k in this.map[g]) this.map[g][k].forEach(a => this.put(k, a, how === 'all' || (how === 'view' && a === 'view')));
            },
            seen(g) { return Object.keys(this.map[g]).filter(k => this.on(k, 'view')).length },
            state(g) {
                const all = Object.entries(this.map[g]).flatMap(([k, as]) => as.map(a => [a, this.on(k, a)]));
                if (all.every(x => ! x[1])) return 'none';
                if (all.every(x => x[1])) return 'all';
                return all.every(x => x[1] === (x[0] === 'view')) ? 'view' : 'some';
            },
            hit(g, k) { const q = this.q.trim().toLowerCase(); return ! q || g.toLowerCase().includes(q) || this.words[g][k].includes(q) },
            any(g) { return Object.keys(this.words[g]).some(k => this.hit(g, k)) },
            shown(g) { return !! this.open[g] || this.q.trim() !== '' },
            leave() { return ! this.dirty || confirm('You have ticks that are not saved. Leave them?') },
        }"
        x-on:roles-clean.window="dirty = false" x-on:roles-dirty.window="dirty = true"
        x-on:beforeunload.window="if (dirty) $event.preventDefault()">
        {{-- বাম: রোলের তালিকা + নতুন রোল --}}
        <aside class="nr-roles-list">
            <div class="nr-role-items">
                @foreach ($roles as $r)
                    <button type="button" x-on:click="if (leave()) { dirty = false; $wire.pick(@js($r['name'])) }" @class(['nr-role-item', 'is-on' => $r['name'] === $this->role])
                        @if ($r['name'] === $this->role) aria-current="true" @endif>
                        <span class="nr-role-name">{{ $r['label'] }}</span>
                        <span class="nr-role-meta">{{ $r['users'] }} {{ $r['users'] === 1 ? 'user' : 'users' }}{{ $r['built_in'] ? '' : ' · custom' }}</span>
                    </button>
                @endforeach
            </div>
            <details class="nr-role-new">
                <summary>New role</summary>
            <form wire:submit="createRole">
                <input type="text" wire:model="newRole" maxlength="40" placeholder="Name, e.g. Store keeper" aria-label="New role name">
                <select wire:model="newFrom" aria-label="Start from">
                    <option value="">Start empty</option>
                    @foreach ($roles as $r)
                        @unless (Permissions::isLocked($r['name']))<option value="{{ $r['name'] }}">Start like {{ $r['label'] }}</option>@endunless
                    @endforeach
                </select>
                <x-filament::button type="submit" size="sm" icon="heroicon-o-plus">Add role</x-filament::button>
            </form>
            </details>
            <x-filament::button tag="a" color="gray" size="sm" :href="\App\Filament\Resources\UserResource::getUrl()" icon="heroicon-o-users">Give roles to staff</x-filament::button>
        </aside>

        {{-- ডান: টিকের তালিকা --}}
        <section class="nr-card nr-roles-matrix">
            <div class="nr-card-head">
                <div>
                    <h3>{{ $current['label'] ?? '' }}</h3>
                    @if ($current['description'] ?? null)<p class="nr-muted">{{ $current['description'] }}</p>@endif
                </div>
                @unless ($current['built_in'] ?? true)
                    <x-filament::button color="danger" outlined size="sm" icon="heroicon-o-trash" wire:click="deleteRole"
                        wire:confirm="Delete this role? Staff who have it lose these permissions.">Delete role</x-filament::button>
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
                    <p class="nr-roles-note">Shareholder is view only: boxes that change something cannot be ticked.</p>
                @endif

                <div class="nr-roles-tools">
                    <input type="search" x-model.debounce.150ms="q" placeholder="Find a menu" aria-label="Find a menu">
                    <select aria-label="Copy ticks from another role" x-on:change="if ($event.target.value) $wire.copyFrom($event.target.value); $event.target.value = ''">
                        <option value="">Copy ticks from…</option>
                        @foreach ($others as $r)<option value="{{ $r['name'] }}">{{ $r['label'] }}</option>@endforeach
                    </select>
                    @if ($current['built_in'] ?? false)
                        <button type="button" class="nr-chip" wire:click="useDefaults">Standard ticks</button>
                    @endif
                    <button type="button" class="nr-chip" x-on:click="const all = Object.keys(map).every(g => open[g]); Object.keys(map).forEach(g => open[g] = ! all)"
                        x-text="Object.keys(map).every(g => open[g]) ? 'Close all' : 'Open all'">Open all</button>
                </div>

                <div class="nr-rg-list">
                    @foreach ($matrix as $group => $rows)
                        <div class="nr-rg" wire:key="rg-{{ str($group)->slug() }}" x-show="any(@js($group))" x-bind:class="shown(@js($group)) && 'is-open'">
                            <div class="nr-rg-head">
                                <button type="button" class="nr-rg-title" x-on:click="open[@js($group)] = ! open[@js($group)]" x-bind:aria-expanded="shown(@js($group))">
                                    <x-filament::icon icon="heroicon-m-chevron-right" class="nr-rg-arrow" />
                                    <span>{{ $group }}</span>
                                    <small x-text="seen(@js($group)) + ' of {{ count($rows) }}'" x-bind:class="seen(@js($group)) > 0 && 'has-some'"></small>
                                </button>
                                <div class="nr-seg" role="group" aria-label="{{ $group }}">
                                    @foreach ($viewOnly ? ['none' => 'Nothing', 'all' => 'View'] : ['none' => 'Nothing', 'view' => 'View only', 'all' => 'Everything'] as $how => $text)
                                            <button type="button" x-on:click="group(@js($group), '{{ $how }}')" x-bind:class="state(@js($group)) === '{{ $how }}' && 'is-on'" x-bind:aria-pressed="state(@js($group)) === '{{ $how }}'">{{ $text }}</button>
                                    @endforeach
                                </div>
                            </div>
                            <div class="nr-rg-rows" x-show="shown(@js($group))" x-cloak>
                                @foreach ($rows as $key => [$label, $has])
                                    <div class="nr-rg-row" x-show="hit(@js($group), @js($key))">
                                        <div class="nr-rg-name">{{ $label }}
                                            @if (isset(Permissions::NOTES[$key]))<small>{{ Permissions::NOTES[$key] }}</small>@endif
                                        </div>
                                        <div class="nr-rg-boxes">
                                            @foreach ([...$core, ...array_diff(array_keys($abilities), $core)] as $ab)
                                                @if (in_array($ab, $has, true))
                                                    <label @class(['is-extra' => ! in_array($ab, $core, true), 'is-off' => ! $this->tickable($ab)])>
                                                        <input type="checkbox" wire:model="grants.{{ $key }}.{{ $ab }}" x-on:change="picked(@js($key), '{{ $ab }}', $event.target.checked)"
                                                            aria-label="{{ $label }}: {{ $abilities[$ab] }}" @disabled(! $this->tickable($ab))>
                                                        <span>{{ $abilities[$ab] }}</span>
                                                    </label>
                                                @elseif (in_array($ab, $core, true))
                                                    <i aria-hidden="true"></i>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <p class="nr-muted" x-show="! Object.keys(map).some(g => any(g))" x-cloak>No menu with this name. A menu of a switched-off module is not listed.</p>
                </div>

                <p class="nr-muted nr-roles-only">Only Super Admin: {{ implode(', ', Permissions::SUPER_ADMIN_ONLY) }}. Menus of switched-off modules are not listed.</p>
                <div class="nr-roles-foot" x-bind:class="dirty && 'is-dirty'">
                    <span x-text="dirty ? 'Changes are not saved yet' : 'Everything is saved'">Everything is saved</span>
                    <x-filament::button icon="heroicon-o-check" wire:click="save">Save</x-filament::button>
                </div>
            @endif
        </section>
    </div>
</x-filament-panels::page>
