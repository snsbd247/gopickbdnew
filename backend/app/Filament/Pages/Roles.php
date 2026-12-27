<?php

namespace App\Filament\Pages;

use App\Models\User;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Staff & Roles → Roles & permissions (মালিকের অনুরোধ 2026-12-04)।
 * Super Admin নতুন রোল বানায় আর প্রতিটা মেন্যুর জন্য টিক দেয়: View / Add / Edit / Delete / Export।
 * Super Admin রোল লক (সব পারে)। Shareholder শুধু দেখার — শুধু দেখার টিক দেয়া যায় (Permissions::VIEW_ONLY)।
 * গ্রুপ আর ক্রম সাইডবারের মতো; গ্রুপ ধরে Nothing / View / Everything এক চাপে (v1.53.0)।
 */
class Roles extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';

    protected static ?string $title = 'Roles & permissions';

    protected static string $view = 'filament.pages.roles';

    /** তৈরি থাকা রোলের সহজ বিবরণ (Staff ফর্মেও দেখায়) */
    public const DESCRIPTIONS = [
        User::ROLE_SUPER_ADMIN => 'Everything, including staff, roles and API keys. Cannot be changed.',
        User::ROLE_MANAGER => 'Runs the shop: orders, products, stock, purchases, accounts, reports and settings.',
        User::ROLE_ORDER_STAFF => 'Website orders: confirm, pack, send to courier; customers and abandoned carts.',
        User::ROLE_CASHIER => 'POS only: sell in the shop and see their own sales.',
        User::ROLE_SHAREHOLDER => 'View only: can look at the business but never change anything.',
        User::ROLE_RIDER => 'Delivery rider: sees only the parcels given to them, marks delivered / returned (module Own delivery riders).',
        User::ROLE_SR => 'Field sales representative: visits shops on their route, takes orders, sees their own target (module Field sales).',
        User::ROLE_MECHANIC => 'Garage mechanic: sees only the work given to them, starts and finishes it. No prices (module Garage).',
    ];

    public const BUILT_IN = [User::ROLE_SUPER_ADMIN, User::ROLE_MANAGER, User::ROLE_ORDER_STAFF, User::ROLE_CASHIER, User::ROLE_SHAREHOLDER, User::ROLE_RIDER, User::ROLE_SR, User::ROLE_MECHANIC];

    #[Url]
    public string $role = User::ROLE_MANAGER;

    /** ['orders' => ['view' => true, ...], ...] — বাছাই করা রোলের টিক */
    public array $grants = [];

    public string $newRole = '';

    /** নতুন রোল কোন রোলের টিক দিয়ে শুরু হবে ('' = খালি) */
    public string $newFrom = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function label(string $role): string
    {
        if ($role === User::ROLE_SR) {
            return 'SR'; // সংক্ষেপ, "Sr" নয়
        }

        return in_array($role, self::BUILT_IN, true) ? (string) str($role)->replace('_', ' ')->title() : $role;
    }

    public function mount(): void
    {
        Permissions::sync();
        if (! Role::where('name', $this->role)->where('guard_name', 'web')->exists()) {
            $this->role = User::ROLE_MANAGER;
        }
        $this->loadGrants();
    }

    public function updatedRole(): void
    {
        if (! Role::where('name', $this->role)->where('guard_name', 'web')->exists()) {
            $this->role = User::ROLE_MANAGER;
        }
        $this->loadGrants();
    }

    /** তালিকা থেকে রোল বাছা। মেথড, কারণ $set দিলে না-সেভ করা টিকগুলো নতুন রোলের উপর বসে যেত */
    public function pick(string $role): void
    {
        abort_unless(self::canAccess(), 403);
        $this->role = $role;
        $this->updatedRole();
    }

    private function loadGrants(): void
    {
        $this->grants = $this->grantsOf(Role::findByName($this->role, 'web')->permissions()->pluck('name')->all());
        $this->dispatch('roles-clean');
    }

    /**
     * @param  array<int, string>  $names  ['orders.view', ...]
     * @return array<string, array<string, bool>> সব চালু এরিয়ার সব ঘর (খালিগুলো false) — ব্রাউজারে গোনা আর টিক দেয়ার জন্য
     */
    private function grantsOf(array $names): array
    {
        $on = array_flip($names);
        $out = [];
        foreach (Permissions::activeAreas() as $key => [, , , , $abilities]) {
            foreach ($abilities as $a) {
                $out[$key][$a] = isset($on["$key.$a"]) && $this->tickable($a);
            }
        }

        return $out;
    }

    /** এই রোলে এই ঘরে টিক দেয়া যায়? (Shareholder শুধু দেখে) */
    public function tickable(string $ability): bool
    {
        return ! $this->viewOnly() || in_array($ability, Permissions::VIEW_ONLY, true);
    }

    /** অন্য রোলের টিক এখানে বসায়; Save না চাপা পর্যন্ত কিছু বদলায় না */
    public function copyFrom(string $from): void
    {
        abort_unless(self::canAccess(), 403);
        $src = Role::where('name', $from)->where('guard_name', 'web')->first();
        if ($this->locked() || ! $src || Permissions::isLocked($from) || $from === $this->role) {
            return;
        }
        $this->grants = $this->grantsOf($src->permissions()->pluck('name')->all());
        $this->dispatch('roles-dirty');
        Notification::make()->title('Ticks of '.self::label($from).' copied. Press Save to keep them.')->info()->send();
    }

    /** তৈরি থাকা রোলের শুরুর টিক ফিরিয়ে আনে (Save চাপলে বসে) */
    public function useDefaults(): void
    {
        abort_unless(self::canAccess(), 403);
        if ($this->locked() || ! in_array($this->role, self::BUILT_IN, true)) {
            return;
        }
        $names = [];
        foreach (Permissions::areas() as $key => $a) {
            foreach ($a[5][$this->role] ?? [] as $ab) {
                $names[] = "$key.$ab";
            }
        }
        $this->grants = $this->grantsOf($names);
        $this->dispatch('roles-dirty');
        Notification::make()->title('Standard ticks are back. Press Save to keep them.')->info()->send();
    }

    /** @return array<int, array{name:string,label:string,users:int,built_in:bool,description:?string}> */
    public function roles(): array
    {
        $counts = \Illuminate\Support\Facades\DB::table('model_has_roles')->where('model_type', User::class)
            // Developer গোনায় আসে না (Developer ছাড়া কেউ দেখে না)
            ->when(! auth()->user()?->isDeveloper(), fn ($q) => $q->whereNotIn('model_id', User::where('is_developer', true)->select('id')))
            ->selectRaw('role_id, count(*) n')->groupBy('role_id')->pluck('n', 'role_id');

        return Role::where('guard_name', 'web')->orderBy('id')->get()
            ->sortBy(fn ($r) => ($i = array_search($r->name, self::BUILT_IN, true)) === false ? 100 + $r->id : $i)
            ->map(fn ($r) => ['name' => $r->name, 'label' => self::label($r->name), 'users' => (int) ($counts[$r->id] ?? 0),
                'built_in' => in_array($r->name, self::BUILT_IN, true), 'description' => self::DESCRIPTIONS[$r->name] ?? null])
            ->values()->all();
    }

    /** মেন্যু গ্রুপ => [key => [label, abilities]] — শুধু চালু মডিউলের, সাইডবারের ক্রমে */
    public function matrix(): array
    {
        $out = [];
        foreach (Permissions::activeAreas() as $key => [$label, $group, , , $abilities]) {
            $out[$group][$key] = [$label, $abilities];
        }

        return $out;
    }

    public function locked(): bool
    {
        return Permissions::isLocked($this->role);
    }

    public function viewOnly(): bool
    {
        return $this->role === User::ROLE_SHAREHOLDER;
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        if ($this->locked()) {
            return;
        }
        $role = Role::findByName($this->role, 'web');
        $active = Permissions::activeAreas();
        $names = [];
        foreach ($active as $key => [, , , , $abilities]) {
            $on = array_filter($abilities, fn ($a) => ! empty($this->grants[$key][$a]) && $this->tickable($a));
            // দেখতে না পারলে বাকি কাজও করা যায় না, তাই যেকোনো টিকের সাথে View থাকে (v1.53.0)
            if ($on && in_array('view', $abilities, true)) {
                $on[] = 'view';
            }
            foreach (array_unique($on) as $a) {
                $names[] = "$key.$a";
            }
        }
        // বন্ধ মডিউলের টিক যেমন ছিল তেমন থাকে (মডিউল আবার চালু হলে ফিরে আসে)
        $hidden = $role->permissions()->pluck('name')->filter(fn ($n) => ! isset($active[explode('.', $n)[0]]))->all();
        $before = $role->permissions()->pluck('name')->all();
        $role->syncPermissions(Permission::whereIn('name', [...$names, ...$hidden])->where('guard_name', 'web')->get());
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $after = $role->permissions()->pluck('name')->all();
        if ($diff = array_filter(['Given' => implode(', ', array_diff($after, $before)), 'Taken away' => implode(', ', array_diff($before, $after))])) {
            \App\Services\Security\ActivityLogger::write('updated', 'Staff', $role, 'Role: '.self::label($this->role), array_map(fn ($v) => [null, mb_strimwidth($v, 0, 600, '…')], $diff));
        }
        $this->loadGrants();
        Notification::make()->title(self::label($this->role).': permissions saved')->success()->send();
    }

    /** এই রোলের সবাইকে ২ ধাপের লগইন চালু করতে হবে কিনা */
    public function needsTwoStep(): bool
    {
        return in_array($this->role, \App\Services\Security\TwoFactor::requiredRoles(), true);
    }

    public function toggleTwoStep(): void
    {
        abort_unless(self::canAccess(), 403);
        $roles = \App\Services\Security\TwoFactor::requiredRoles();
        $roles = $this->needsTwoStep() ? array_values(array_diff($roles, [$this->role])) : [...$roles, $this->role];
        app(\App\Services\Settings\SettingsRepository::class)->set(\App\Services\Security\TwoFactor::ROLES, json_encode($roles));
        Notification::make()->title($this->needsTwoStep() ? self::label($this->role).' staff must now set up 2-step login' : '2-step login is optional for '.self::label($this->role))->success()->send();
    }

    public function createRole(): void
    {
        abort_unless(self::canAccess(), 403);
        $name = trim((string) preg_replace('/\s+/', ' ', strip_tags($this->newRole)));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 40) {
            Notification::make()->title('Give the role a name (2–40 letters).')->danger()->send();

            return;
        }
        $taken = Role::where('guard_name', 'web')->get()->contains(fn ($r) => mb_strtolower(self::label($r->name)) === mb_strtolower($name) || mb_strtolower($r->name) === mb_strtolower($name));
        if ($taken) {
            Notification::make()->title('A role with this name already exists.')->danger()->send();

            return;
        }
        $role = Role::create(['name' => $name, 'guard_name' => 'web']);
        $from = $this->newFrom !== '' && ! Permissions::isLocked($this->newFrom) ? Role::where('name', $this->newFrom)->where('guard_name', 'web')->first() : null;
        if ($from) {
            $role->syncPermissions($from->permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->newRole = $this->newFrom = '';
        $this->role = $name;
        $this->loadGrants();
        Notification::make()->title($from ? 'Role created with the ticks of '.self::label($from->name).'. Change what you need and press Save.' : 'Role created. Now tick what it can do and press Save.')->success()->send();
    }

    public function deleteRole(): void
    {
        abort_unless(self::canAccess(), 403);
        if (in_array($this->role, self::BUILT_IN, true)) {
            return;
        }
        Role::findByName($this->role, 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Notification::make()->title('Role deleted. Staff who had it keep their other roles.')->success()->send();
        $this->role = User::ROLE_MANAGER;
        $this->loadGrants();
    }
}
