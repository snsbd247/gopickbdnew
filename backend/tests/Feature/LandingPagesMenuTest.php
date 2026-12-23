<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** মালিক 2026-12-23: "ল্যান্ডিং পেজ ইনাবল করা আছে তাও দেখা যায় না" — Marketing-এর ভেতরে লুকানো ছিল; মালিকের কথায় এখন Products ড্রপডাউনের শেষে */
class LandingPagesMenuTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string[]> গ্রুপ => আইটেম */
    private function menu(): array
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $out = [];
        foreach (Filament::getNavigation() as $i => $g) {
            $out[($g->getLabel() ?? '-').'#'.$i] = collect($g->getItems())->map(fn ($x) => $x->getLabel())->values()->all();
        }

        return $out;
    }

    public function test_landing_pages_is_in_the_products_dropdown_and_hides_when_the_module_is_off(): void
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($u);
        Modules::save(['storefront' => true, 'landing_pages' => true]);

        $menu = $this->menu();
        $products = collect($menu)->first(fn ($items, $g) => str_starts_with($g, 'Products#'));
        $this->assertSame(['Products', 'Categories', 'Brands', 'Landing Pages'], $products);
        $marketing = collect($menu)->first(fn ($items, $g) => str_starts_with($g, 'Marketing#')) ?? [];
        $this->assertNotContains('Landing Pages', $marketing);
        $this->get('/admin')->assertOk()->assertSee('Landing Pages');

        Modules::save(['landing_pages' => false]);
        $this->assertNotContains('Landing Pages', collect($this->menu())->flatten()->all());
    }
}
