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
}
