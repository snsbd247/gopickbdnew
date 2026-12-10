<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ওয়েবসাইটে কাস্টমার লগইন থাকা ব্রাউজারে /admin → 403 নয়, লগআউট করে অ্যাডমিন লগইন পেজ */
class AdminLoginWithCustomerSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_session_is_sent_to_admin_login_instead_of_403(): void
    {
        $customer = User::factory()->create(['type' => User::TYPE_CUSTOMER]);

        $this->actingAs($customer)->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest('web');
        $this->get('/admin/login')->assertOk();
        // সরাসরি লগইন পেজে: Filament /admin-এ পাঠায় → সেখানে লগআউট → লগইন পেজ (লুপ নয়)
        $this->actingAs($customer)->get('/admin/login')->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest('web');
    }

    public function test_staff_session_is_untouched(): void
    {
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);

        $this->actingAs($admin)->get('/admin')->assertOk();
        $this->assertAuthenticatedAs($admin, 'web');
    }
}
