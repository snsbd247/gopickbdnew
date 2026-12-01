<?php

namespace Tests\Feature;

use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Customers তালিকা (UI.md §৩.ঙ) */
class CustomerListPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
    }

    private function customer(array $a): Customer
    {
        static $n = 0;
        $n++;

        return Customer::create($a + ['name' => 'Customer '.$n, 'phone' => '0171100'.str_pad((string) $n, 4, '0', STR_PAD_LEFT)]);
    }

    public function test_page_sections_and_cells(): void
    {
        $this->customer(['name' => 'নুসরাত জাহান', 'email' => 'nusrat@example.com', 'total_orders' => 5, 'delivered_orders' => 4, 'returned_orders' => 1, 'total_spent' => 12500, 'last_risk_level' => 'safe']);

        Livewire::test(ListCustomers::class)
            ->assertSee(['Customers', 'Manage customers, order history and delivery success', 'Blocklist', 'Export', 'New Order'])
            ->assertSee(['Total Customers', 'New (30 days)', 'Returning', 'Registered', 'Risky', 'Blocked'])
            ->assertSee(['All Customers (1)', 'Returning (1)', 'Risky (0)'])
            ->assertSee(['Joined: Any time', 'All Orders', 'All Success', 'All Accounts', 'Sort By: Latest', 'Search by name, phone, email...'])
            ->assertSee(['নুসরাত জাহান', '80%', '৳ 12,500', 'Safe'])->assertSeeHtml('nusrat&#64;example.com');
    }

    public function test_cards_tabs_filters_sort_and_search(): void
    {
        $big = $this->customer(['total_orders' => 6, 'delivered_orders' => 6, 'total_spent' => 50000, 'last_risk_level' => 'safe']);
        $risky = $this->customer(['total_orders' => 4, 'delivered_orders' => 1, 'returned_orders' => 3, 'total_spent' => 900, 'last_risk_level' => 'risky']);
        $blocked = $this->customer(['total_orders' => 1, 'is_blocked' => true, 'block_reason' => 'fake']);
        $old = $this->customer(['total_orders' => 1, 'user_id' => User::factory()->create()->id]);
        $old->forceFill(['created_at' => now()->subDays(60)])->save();

        $page = fn () => Livewire::test(ListCustomers::class);
        $this->assertSame(['total' => 4, 'new' => 3, 'returning' => 2, 'registered' => 1, 'risky' => 1, 'blocked' => 1], $page()->instance()->counts());

        $page()->call('setCard', 'risky')->assertCanSeeTableRecords([$risky])->assertCanNotSeeTableRecords([$big]);
        $page()->set('activeTab', 'blocked')->assertCanSeeTableRecords([$blocked])->assertCanNotSeeTableRecords([$big])->assertSee('Blocked');
        $page()->set('orders', '5+')->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$risky]);
        $page()->set('success', 'risky')->assertCanSeeTableRecords([$risky])->assertCanNotSeeTableRecords([$big]);
        $page()->set('account', 'registered')->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$big]);
        $page()->set('joined', '30d')->assertCanSeeTableRecords([$big])->assertCanNotSeeTableRecords([$old]);
        $page()->set('sort', 'spent')->assertCanSeeTableRecords([$big, $risky], inOrder: true);
        $page()->set('search', $risky->phone)->call('applyFilters')->assertCanSeeTableRecords([$risky])->assertCanNotSeeTableRecords([$big]);
    }

    public function test_block_toggle_and_export(): void
    {
        $c = $this->customer([]);
        Livewire::test(ListCustomers::class)->callTableAction('toggleBlock', $c, ['reason' => 'fake orders']);
        $this->assertTrue($c->fresh()->is_blocked);
        $this->assertDatabaseHas('blocked_entries', ['type' => 'phone', 'value' => $c->phone]);

        Livewire::test(ListCustomers::class)->callAction('exportCsv')->assertFileDownloaded();
    }
}
