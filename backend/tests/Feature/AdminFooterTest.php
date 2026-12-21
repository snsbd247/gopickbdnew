<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** অ্যাডমিন প্যানেলের নিচের কপিরাইট (মালিক 2026-12-22): লগইন আর ভেতরের পেজে, {year} = এই বছর, খালি হলে লুকানো */
class AdminFooterTest extends TestCase
{
    use RefreshDatabase;

    public function test_footer_shows_copyright_with_this_year(): void
    {
        $text = '© 2025-'.now()->format('Y').' Smart POS 365 All rights reserved. Developed by Sync &amp; Solutions IT';

        $this->get('/admin/login')->assertOk()->assertSee($text, false);

        $this->seed(RolesSeeder::class);
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee($text, false)->assertDontSee('{year}');

        config(['app.admin_footer' => 'Made by {year} test']);
        $this->get('/admin')->assertSee('Made by '.now()->format('Y').' test');

        config(['app.admin_footer' => '']);
        $this->get('/admin')->assertOk()->assertDontSee('nr-footer');
    }
}
