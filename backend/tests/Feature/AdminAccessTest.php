<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function admin(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_customer_cannot_open_admin_panel(): void
    {
        $customer = User::factory()->create(['type' => User::TYPE_CUSTOMER]);

        // v1.15.2 থেকে: কাস্টমার সেশন হলে 403 নয় — লগআউট করে অ্যাডমিনের লগইন পেজে (যাতে অ্যাডমিন লগইন করতে পারে)
        $this->actingAs($customer)->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_inactive_admin_cannot_open_admin_panel(): void
    {
        $u = $this->admin(User::ROLE_SUPER_ADMIN);
        $u->update(['is_active' => false]);

        $this->actingAs($u)->get('/admin')->assertForbidden();
    }

    public function test_super_admin_can_manage_catalog_and_staff(): void
    {
        $u = $this->admin(User::ROLE_SUPER_ADMIN);

        $this->actingAs($u)->get('/admin')->assertOk();
        $this->actingAs($u)->get('/admin/products')->assertOk();
        $this->actingAs($u)->get('/admin/products/create')->assertOk();
        $this->actingAs($u)->get('/admin/categories')->assertOk();
        $this->actingAs($u)->get('/admin/banners')->assertOk();
        $this->actingAs($u)->get('/admin/users')->assertOk();
        $this->actingAs($u)->get('/admin/general-settings')->assertOk();
    }

    public function test_manager_cannot_manage_staff(): void
    {
        $u = $this->admin(User::ROLE_MANAGER);

        $this->actingAs($u)->get('/admin/products')->assertOk();
        $this->actingAs($u)->get('/admin/users')->assertForbidden();
    }

    public function test_only_super_admin_sees_payment_and_messaging_secrets(): void
    {
        $this->actingAs($this->admin(User::ROLE_SUPER_ADMIN))->get('/admin/integration-settings')->assertOk()->assertSee('bKash');
        $this->actingAs($this->admin(User::ROLE_MANAGER))->get('/admin/integration-settings')->assertForbidden();
        $this->actingAs($this->admin(User::ROLE_MANAGER))->get('/admin/message-templates')->assertOk();
    }

    public function test_order_staff_cannot_touch_catalog(): void
    {
        $u = $this->admin(User::ROLE_ORDER_STAFF);

        $this->actingAs($u)->get('/admin')->assertOk();
        $this->actingAs($u)->get('/admin/products')->assertForbidden();
        $this->actingAs($u)->get('/admin/general-settings')->assertForbidden();
    }
}
