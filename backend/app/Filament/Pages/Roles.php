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
 * Super Admin রোল লক (সব পারে)। Shareholder শুধু দেখার — শুধু View টিক দেয়া যায়।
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

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public static function label(string $role): string
    {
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

    private function loadGrants(): void
    {
        $role = Role::findByName($this->role, 'web');
        $grants = [];
        foreach ($role->permissions()->pluck('name') as $n) {
            [$k, $a] = array_pad(explode('.', $n, 2), 2, '');
            $grants[$k][$a] = true;
        }
        $this->grants = $grants;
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

    /** মেন্যু গ্রুপ => [key => [label, abilities]] — শুধু চালু মডিউলের */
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

    /** একটা সারির সব টিক দেয়া/তোলা */
    public function toggleRow(string $key): void
    {
        $area = Permissions::areas()[$key] ?? null;
        if (! $area || $this->locked()) {
            return;
        }
        $abilities = $this->viewOnly() ? ['view'] : $area[4];
        $allOn = collect($abilities)->every(fn ($a) => ! empty($this->grants[$key][$a]));
        foreach ($abilities as $a) {
            $this->grants[$key][$a] = ! $allOn;
        }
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
            foreach ($abilities as $a) {
                if (! empty($this->grants[$key][$a]) && (! $this->viewOnly() || $a === 'view')) {
                    $names[] = "$key.$a";
                }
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
        Role::create(['name' => $name, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->newRole = '';
        $this->role = $name;
        $this->loadGrants();
        Notification::make()->title('Role created. Now tick what it can do and press Save.')->success()->send();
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
