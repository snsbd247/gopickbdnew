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
        $grouped = array_merge(...array_map(fn ($g) => $g[1], array_values(ModuleSettings::GROUPS)));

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
        $this->assertStringContainsString('Coming modules', $html);
        $this->assertGreaterThanOrEqual(30, substr_count($html, 'nr-mod-card'));
        $this->assertStringNotContainsString('Modules for this shop', $html);
    }
}
