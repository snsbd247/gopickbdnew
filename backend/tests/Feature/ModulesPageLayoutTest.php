<?php

namespace Tests\Feature;

use App\Filament\Pages\ModuleSettings;
use App\Models\User;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** মালিক 2026-12-23: "Design thik nai" — Modules পেজ কাজ ধরে ভাগ, প্রতিটা মডিউল কার্ডে */
class ModulesPageLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_built_module_is_in_exactly_one_group(): void
    {
        $built = array_keys(array_filter(Modules::ALL, fn ($m) => $m[3] === null));
        $grouped = array_merge(...array_map(fn ($g) => $g[2], array_values(ModuleSettings::GROUPS)));

        $this->assertSame(count($grouped), count(array_unique($grouped)), 'a module is in two groups');
        $this->assertEqualsCanonicalizing($built, $grouped, 'every built module needs a group');
    }

    public function test_page_shows_groups_as_cards(): void
    {
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $dev = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $dev->assignRole(User::ROLE_SUPER_ADMIN);
        $dev->forceFill(['is_developer' => true])->save();

        $html = $this->actingAs($dev)->get('/admin/modules')->assertOk()->getContent();

        foreach (array_keys(ModuleSettings::GROUPS) as $title) {
            $this->assertStringContainsString(e($title), $html);
        }
        $this->assertStringNotContainsString('Coming modules', $html); // এখন সব মডিউল তৈরি, খালি ভাগ দেখায় না
        $this->assertStringContainsString('Find a module', $html);
        $this->assertGreaterThanOrEqual(30, substr_count($html, 'nr-mod-card'));
        $this->assertStringNotContainsString('Modules for this shop', $html);
        // কার্ডে লেখা থাকে কোনটা আগে লাগে
        $this->assertStringContainsString('Needs: Online store', $html);
        $this->assertStringContainsString('Switch on first: Repair / service center', $html); // ডিফল্টে বন্ধ
        $this->assertStringContainsString('Switch on first: POS (point of sale) and Inventory (multi-warehouse)', $html);
    }

    public function test_switching_off_a_module_also_switches_off_what_needs_it_and_says_so(): void
    {
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $dev = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_active' => true]);
        $dev->assignRole(User::ROLE_SUPER_ADMIN);
        $dev->forceFill(['is_developer' => true])->save();
        Modules::save(['storefront' => true, 'pos' => true, 'inventory' => true, 'branches' => true, 'offline_sync' => true, 'accounting' => true, 'budgets' => true, 'expenses' => true] + Modules::states());

        \Livewire\Livewire::actingAs($dev)->test(ModuleSettings::class)
            ->set('data.inventory', false)->set('data.accounting', false)->call('save')
            ->assertNotified(\Filament\Notifications\Notification::make()->title('Modules saved')->success()
                ->body('Also off now, because what they need is off: Offline sync (branch computers), Budget, Multi-branch.'));
        // Inventory → Multi-branch → Offline sync: দুই ধাপ দূরেরটাও
        foreach (['inventory', 'branches', 'offline_sync', 'accounting', 'budgets'] as $k) {
            $this->assertFalse(Modules::enabled($k), $k);
        }
        $this->assertTrue(Modules::enabled('expenses'));
    }

    /** <x-heroicon-...> app:update-এর ভেতরের view:cache-এ সার্ভারে আটকায়; <x-filament::icon icon="..."> লিখতে হবে (v1.54.1)। */
    public function test_views_do_not_use_icon_tags_that_break_the_update_command(): void
    {
        $bad = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            if (str_ends_with($f->getFilename(), '.blade.php') && str_contains((string) file_get_contents($f->getPathname()), '<x-heroicon-')) {
                $bad[] = $f->getPathname();
            }
        }
        $this->assertSame([], $bad);
    }
}
