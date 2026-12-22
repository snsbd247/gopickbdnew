<?php

namespace Tests\Feature;

use App\Filament\Pages\HomepageSettings;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\Catalog\HomeSections;
use Database\Seeders\HomepageDemoSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** মালিকের নির্দেশ (UI.md §২.ক): ক্যাটাগরি ১৪টা, Popular ১০টা, অ্যাডমিন-বাছাই ক্যাটাগরি সেকশন ১০টা করে */
class HomepageLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_api_limits_and_category_sections(): void
    {
        $main = Category::factory()->create(['slug' => 'cosmetics', 'name' => ['en' => 'Cosmetics', 'bn' => 'কসমেটিক্স'], 'show_on_home' => true]);
        $sub = Category::factory()->create(['parent_id' => $main->id, 'slug' => 'face-care', 'show_on_home' => true]);
        Category::factory()->count(15)->create(['show_on_home' => true]);
        Category::factory()->create(['slug' => 'hidden-cat', 'show_on_home' => false]);
        $empty = Category::factory()->create(['slug' => 'empty-cat']);
        $off = Category::factory()->create(['slug' => 'off-cat']);

        // সাব-ক্যাটাগরির প্রোডাক্টও মূল সেকশনে আসে; Featured আগে
        Product::factory()->count(11)->create(['category_id' => $sub->id]);
        $featured = Product::factory()->create(['category_id' => $main->id, 'is_featured' => true]);
        Product::factory()->count(12)->create(['category_id' => $off->id, 'is_featured' => true]);

        app(HomeSections::class)->save([
            ['category_id' => $main->id, 'title_bn' => 'রূপচর্চা', 'enabled' => true],
            ['category_id' => $empty->id, 'enabled' => true],   // প্রোডাক্ট নেই → বাদ
            ['category_id' => $off->id, 'enabled' => false],    // বন্ধ → বাদ
        ]);

        $en = $this->getJson('/api/home?lang=en')->assertOk();
        $this->assertCount(14, $en->json('categories'));
        $this->assertNotContains('hidden-cat', collect($en->json('categories'))->pluck('slug'));
        $this->assertCount(10, $en->json('popular'));
        $this->assertCount(1, $en->json('sections'));
        $this->assertSame(['Cosmetics', 'cosmetics', 10], [$en->json('sections.0.title'), $en->json('sections.0.slug'), count($en->json('sections.0.products'))]);
        $this->assertSame($featured->id, $en->json('sections.0.products.0.id'));

        // English only (v1.39.0): বাংলা শিরোনাম আর দেখানো হয় না
        $this->assertSame('Cosmetics', $this->getJson('/api/home?lang=bn')->json('sections.0.title'));
    }

    public function test_admin_homepage_page_saves_ordered_sections(): void
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_MANAGER);
        $a = Category::factory()->create(['slug' => 'a-cat']);
        $b = Category::factory()->create(['slug' => 'b-cat']);

        $this->actingAs($u)->get(HomepageSettings::getUrl())->assertOk()->assertSee('Category sections');
        Livewire::test(HomepageSettings::class)
            ->set('data.sections', [
                ['category_id' => $b->id, 'title_en' => 'Best of B', 'title_bn' => '', 'enabled' => true],
                ['category_id' => $a->id, 'title_en' => '', 'title_bn' => '', 'enabled' => false],
            ])
            ->call('save')->assertHasNoErrors();

        $cfg = app(HomeSections::class)->config();
        $this->assertSame([$b->id, $a->id], array_column($cfg, 'category_id'));
        $this->assertSame(['Best of B', false], [$cfg[0]['title_en'], $cfg[1]['enabled']]);
    }

    public function test_demo_seeder_sets_fourteen_categories_and_five_sections(): void
    {
        foreach (HomepageDemoSeeder::SECTION_SLUGS as $i => $slug) {
            $m = Category::factory()->create(['slug' => $slug, 'sort' => $i]);
            Category::factory()->count(3)->create(['parent_id' => $m->id]);
        }

        $this->seed(HomepageDemoSeeder::class);

        $this->assertSame(14, Category::where('show_on_home', true)->count());
        $this->assertCount(5, app(HomeSections::class)->config());
    }
}
