<?php

namespace Tests\Feature;

use App\Filament\Pages\Roles;
use App\Filament\Resources\OrderResource\Pages\ListOrders;
use App\Models\User;
use App\Support\Modules;
use App\Support\Permissions;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** রোল আর রোলের পার্মিশন (মালিকের অনুরোধ 2026-12-04) */
class RolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(string ...$roles): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($roles);

        return $u;
    }

    public function test_default_ticks_match_the_old_fixed_roles(): void
    {
        $m = $this->admin(User::ROLE_MANAGER);
        $o = $this->admin(User::ROLE_ORDER_STAFF);
        $s = $this->admin(User::ROLE_SHAREHOLDER);

        $this->assertTrue(Permissions::allows($m, 'products', 'delete'));
        $this->assertTrue(Permissions::allows($m, 'settings'));
        $this->assertTrue(Permissions::allows($m, 'orders', 'export'));
        $this->assertTrue(Permissions::allows($o, 'orders', 'edit'));
        $this->assertFalse(Permissions::allows($o, 'orders', 'export'));
        $this->assertFalse(Permissions::allows($o, 'products'));
        $this->assertTrue(Permissions::allows($s, 'purchases'));
        $this->assertFalse(Permissions::allows($s, 'purchases', 'create'));
        $this->assertFalse(Permissions::allows($s, 'settings'));

        // পেজে: ম্যানেজার আর অর্ডার স্টাফ আগের মতোই
        $this->actingAs($m)->get('/admin/products/create')->assertOk();
        $this->actingAs($m)->get('/admin/users')->assertForbidden();   // স্টাফ শুধু Super Admin
        $this->actingAs($o)->get('/admin/orders')->assertOk();
        $this->actingAs($o)->get('/admin/products')->assertForbidden();
    }

    public function test_custom_role_gets_only_what_is_ticked(): void
    {
        $super = $this->admin(User::ROLE_SUPER_ADMIN);
        Livewire::actingAs($super)->test(Roles::class)
            ->set('newRole', 'Store keeper')->call('createRole')
            ->assertSet('role', 'Store keeper')
            ->set('grants.products.view', true)
            ->set('grants.stock.view', true)
            ->call('save');

        $this->assertTrue(Role::findByName('Store keeper', 'web')->hasPermissionTo('products.view'));
        $u = $this->admin('Store keeper');
        $this->actingAs($u)->get('/admin/products')->assertOk();
        $this->actingAs($u)->get('/admin/products/create')->assertForbidden(); // Add টিক নেই
        $this->actingAs($u)->get('/admin/orders')->assertForbidden();
        $this->actingAs($u)->get('/admin/stock')->assertOk();
        // Dashboard টিক নেই → লগইনের পরে প্রথম খোলা যায় এমন পেজে
        $this->actingAs($u)->get('/admin')->assertRedirect();

        // আরো টিক দিলে সাথে সাথে কাজ করে
        Livewire::actingAs($super)->test(Roles::class, ['role' => 'Store keeper'])
            ->set('grants.products.create', true)->call('save');
        $this->actingAs($u->fresh())->get('/admin/products/create')->assertOk();

        // কাস্টম রোল মুছা যায়, তৈরি থাকা রোল মুছা যায় না
        Livewire::actingAs($super)->test(Roles::class, ['role' => 'Store keeper'])->call('deleteRole');
        $this->assertFalse(Role::where('name', 'Store keeper')->exists());
        Livewire::actingAs($super)->test(Roles::class, ['role' => User::ROLE_MANAGER])->call('deleteRole');
        $this->assertTrue(Role::where('name', User::ROLE_MANAGER)->exists());
    }

    public function test_only_super_admin_edits_roles_and_super_admin_is_locked(): void
    {
        $this->actingAs($this->admin(User::ROLE_MANAGER))->get('/admin/roles')->assertForbidden();
        $super = $this->admin(User::ROLE_SUPER_ADMIN);
        $this->actingAs($super)->get('/admin/roles')->assertOk()->assertSee('Roles &amp; permissions', false);

        // Shareholder: শুধু View টিক সেভ হয়
        Livewire::actingAs($super)->test(Roles::class, ['role' => User::ROLE_SHAREHOLDER])
            ->set('grants.products.create', true)->call('save');
        $this->assertFalse(Role::findByName(User::ROLE_SHAREHOLDER, 'web')->hasPermissionTo('products.create'));
    }

    /** রোলের পেজের গ্রুপ আর সাইডবারের গ্রুপ এক (v1.53.0) */
    public function test_role_groups_match_the_sidebar(): void
    {
        Modules::save(array_fill_keys(array_keys(Modules::ALL), true));
        $this->actingAs($this->admin(User::ROLE_SUPER_ADMIN));
        $panel = \Filament\Facades\Filament::getPanel('admin');
        \Filament\Facades\Filament::setCurrentPanel($panel);
        $class = [];
        foreach ([...$panel->getResources(), ...$panel->getPages()] as $c) {
            $class[parse_url($c::getUrl(), PHP_URL_PATH) ?: '/'] = $c;
        }
        $areas = Permissions::areas();
        $seen = $order = [];
        foreach (\App\Filament\Support\AdminNavigation::build(new \Filament\Navigation\NavigationBuilder)->getNavigation() as $g) {
            $group = $g->getLabel() === 'MIS Reports' ? 'Reports' : $g->getLabel();
            foreach ($g->getItems() as $item) {
                $key = Permissions::keyFor($class[parse_url($item->getUrl(), PHP_URL_PATH)] ?? '');
                if ($group && $key) {
                    $this->assertSame($group, $areas[$key][1], $item->getLabel());
                    $seen[$key] = true;
                    $order[$group] = true;
                }
            }
        }
        $this->assertGreaterThan(75, count($seen));
        $listed = array_values(array_unique(array_column($areas, 1)));
        $this->assertSame(array_keys($order), array_values(array_intersect($listed, array_keys($order))), 'same order as the menu');
        $this->assertSame(['General', 'Settings'], array_values(array_diff($listed, array_keys($order))));
    }

    public function test_any_tick_brings_view_with_it(): void
    {
        $super = $this->admin(User::ROLE_SUPER_ADMIN);
        Role::create(['name' => 'Buyer', 'guard_name' => 'web']);
        Livewire::actingAs($super)->test(Roles::class, ['role' => 'Buyer'])
            ->set('grants.products.edit', true)->call('save')->assertSet('grants.products.view', true)->assertSet('grants.products.create', false);
        $r = Role::findByName('Buyer', 'web');
        $this->assertEqualsCanonicalizing(['products.view', 'products.edit'], $r->permissions->pluck('name')->all());
    }

    public function test_copy_ticks_standard_ticks_and_new_role_from_another(): void
    {
        $super = $this->admin(User::ROLE_SUPER_ADMIN);
        $cashier = fn () => Role::findByName(User::ROLE_CASHIER, 'web')->permissions()->pluck('name')->sort()->values()->all();
        $start = $cashier();
        Modules::save(['pos' => true]);

        // নতুন রোল আরেকটার মতো করে শুরু
        Livewire::actingAs($super)->test(Roles::class)->set('newRole', 'Senior cashier')->set('newFrom', User::ROLE_CASHIER)->call('createRole')
            ->assertSet('role', 'Senior cashier')->assertSet('grants.pos.view', true);
        $this->assertSame($start, Role::findByName('Senior cashier', 'web')->permissions()->pluck('name')->sort()->values()->all());
        // Super Admin থেকে নেয়া যায় না
        Livewire::actingAs($super)->test(Roles::class)->set('newRole', 'Boss')->set('newFrom', User::ROLE_SUPER_ADMIN)->call('createRole');
        $this->assertCount(0, Role::findByName('Boss', 'web')->permissions);

        // কপি বা Standard ticks চাপলেই কিছু বদলায় না, Save লাগে
        $t = Livewire::actingAs($super)->test(Roles::class, ['role' => User::ROLE_CASHIER])->call('copyFrom', User::ROLE_MANAGER)->assertSet('grants.products.delete', true);
        $this->assertSame($start, $cashier());
        $t->call('save');
        $this->assertContains('products.delete', $cashier());
        $t->call('useDefaults')->assertSet('grants.products.delete', false)->assertSet('grants.pos.view', true)->call('save');
        $this->assertNotContains('products.delete', $cashier());
        $this->assertContains('pos.view', $cashier());
        $this->assertSame($start, $cashier()); // বন্ধ মডিউলের টিকও আগের মতো
    }

    /** না-সেভ করা টিক রেখে অন্য রোলে গেলে সেগুলো ওই রোলে চলে যায় না */
    public function test_unsaved_ticks_do_not_leak_into_the_next_role(): void
    {
        Livewire::actingAs($this->admin(User::ROLE_SUPER_ADMIN))->test(Roles::class)
            ->update(calls: [['method' => 'pick', 'params' => [User::ROLE_ORDER_STAFF], 'path' => '']], updates: ['grants.products.delete' => true, 'grants.orders.view' => false])
            ->assertSet('role', User::ROLE_ORDER_STAFF)->assertSet('grants.products.delete', false)->assertSet('grants.orders.view', true);
    }

    /** Shareholder সব লিড দেখে; রোলের পেজে সেভ দিলেও সেটা থাকে */
    public function test_shareholder_keeps_seeing_all_leads_after_saving_the_role(): void
    {
        Modules::save(['crm' => true]);
        $s = $this->admin(User::ROLE_SHAREHOLDER);
        \App\Models\Lead::create(['name' => 'Someone Else Lead', 'phone' => '01711000123', 'source' => 'phone', 'stage' => 'new', 'owner_id' => $this->admin(User::ROLE_MANAGER)->id]);
        Livewire::actingAs($this->admin(User::ROLE_SUPER_ADMIN))->test(Roles::class, ['role' => User::ROLE_SHAREHOLDER])->set('grants.crm.edit', true)->call('save');
        $this->assertFalse(Permissions::allows($s->fresh(), 'crm', 'edit'));
        $this->actingAs($s->fresh())->get('/admin/leads')->assertOk()->assertSee('Someone Else Lead');
    }

    /** Dashboard না থাকলে নিজের মেনুর প্রথম পেজে নামে (আগে নিজের প্রোফাইলে যেত) */
    public function test_custom_role_lands_on_its_first_menu(): void
    {
        foreach (['purchases.view' => '/admin/purchases', 'vouchers.view' => '/admin/accounting/vouchers', 'employees.view' => '/admin/hr/employees'] as $perm => $url) {
            Role::create(['name' => "Only $perm", 'guard_name' => 'web'])->givePermissionTo($perm);
            $u = $this->admin("Only $perm");
            $this->assertSame($url, parse_url((string) $this->actingAs($u)->get('/admin')->headers->get('Location'), PHP_URL_PATH), $perm);
            $this->get($url)->assertOk();
        }
    }

    public function test_cashier_lands_on_pos_and_cannot_open_other_pages(): void
    {
        Modules::save(['pos' => true]);
        $c = $this->admin(User::ROLE_CASHIER);
        $this->actingAs($c)->get('/admin')->assertRedirect(\App\Filament\Pages\Pos\PointOfSale::getUrl());
        $this->actingAs($c)->get('/admin/orders')->assertForbidden();
        $this->actingAs($c)->get('/admin/customers')->assertForbidden();
        $this->assertTrue(\App\Filament\Pages\MisReports::ownOnly());

        // Cashier + Order staff → ওয়েবসাইটের অর্ডারও
        $both = $this->admin(User::ROLE_CASHIER, User::ROLE_ORDER_STAFF);
        $this->actingAs($both)->get('/admin/orders')->assertOk();
    }

    public function test_view_only_tick_hides_custom_buttons_and_export(): void
    {
        Role::create(['name' => 'Viewer', 'guard_name' => 'web'])->givePermissionTo('orders.view');
        $u = $this->admin('Viewer');
        $this->actingAs($u);
        $page = new ListOrders;
        $this->assertFalse(Permissions::actionAllowed('confirm', $page));   // নিজস্ব বাটন = Edit
        $this->assertFalse(Permissions::actionAllowed('exportCsv', $page)); // Export টিক নেই
        $this->assertTrue(Permissions::actionAllowed('print', $page));      // দেখা/প্রিন্ট চলে

        Role::findByName('Viewer', 'web')->givePermissionTo(['orders.edit', 'orders.export']);
        $u = $u->fresh();
        $this->actingAs($u);
        $this->assertTrue(Permissions::actionAllowed('confirm', $page));
        $this->assertTrue(Permissions::actionAllowed('exportCsv', $page));
    }

    public function test_pos_discount_limit_follows_the_any_discount_tick(): void
    {
        \App\Support\Modules::save(['pos' => true]); // মডিউল বন্ধ থাকলে কোনো অনুমতিই খাটে না (v1.41.1)
        $c = $this->admin(User::ROLE_CASHIER);
        $this->assertFalse(Permissions::allows($c, 'pos', 'discount'));
        Role::findByName(User::ROLE_CASHIER, 'web')->givePermissionTo('pos.discount');
        $this->assertTrue(Permissions::allows($c->fresh(), 'pos', 'discount'));
        $this->assertTrue(Permissions::allows($this->admin(User::ROLE_MANAGER), 'pos', 'discount'));
    }

    /** মালিক 2026-12-27: Developer যে মডিউল চালু করবে, Super Admin শুধু সেগুলোর রোল পারমিশন দিতে পারবে */
    public function test_super_admin_can_grant_only_the_modules_the_developer_switched_on(): void
    {
        $super = $this->admin(User::ROLE_SUPER_ADMIN);
        Role::create(['name' => 'Front desk', 'guard_name' => 'web']);
        $staff = $this->admin('Front desk');

        // মডিউল বন্ধ: তালিকায় নেই, জোর করে পাঠালেও সেভ হয় না
        Modules::save(['repairs' => true, 'garage' => false, 'inventory' => true]);
        $page = Livewire::actingAs($super)->test(Roles::class)->call('pick', 'Front desk');
        $this->assertArrayNotHasKey('Garage', $page->instance()->matrix());
        $this->assertArrayHasKey('Inventory', $page->instance()->matrix());
        $page->set('grants.garage.view', true)->set('grants.transfers.view', true)->call('save');
        $names = Role::findByName('Front desk', 'web')->permissions()->pluck('name')->all();
        $this->assertContains('transfers.view', $names);
        $this->assertNotContains('garage.view', $names);

        // Developer চালু করলে সাথে সাথে তালিকায় আসে, টিক দিলে স্টাফ পায়
        Modules::save(['repairs' => true, 'garage' => true, 'inventory' => true]);
        $page = Livewire::actingAs($super)->test(Roles::class)->call('pick', 'Front desk');
        $this->assertArrayHasKey('Garage', $page->instance()->matrix());
        $page->set('grants.garage.view', true)->call('save');
        $this->assertTrue(Permissions::allows($staff->fresh(), 'garage'));

        // আবার বন্ধ করলে টিক থাকলেও ঢোকা যায় না
        Modules::save(['repairs' => true, 'garage' => false, 'inventory' => true]);
        $this->assertFalse(Permissions::allows($staff->fresh(), 'garage'));

        // Super Admin নিজে মডিউলের পেজে ঢুকতে পারে না, ম্যানেজার রোলের পেজে না
        $this->actingAs($super);
        $this->assertFalse(\App\Filament\Pages\ModuleSettings::canAccess());
        $this->actingAs($this->admin(User::ROLE_MANAGER));
        $this->assertFalse(Roles::canAccess());
    }
}
