<?php

namespace Tests\Feature;

use App\Models\Page;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** ফুটারের পেজ লিংক slug কোডে বাঁধা নয়; এক ভাষার লেখা খালি হলে অন্য ভাষারটা */
class FooterPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_bootstrap_lists_active_pages_with_roles_and_page_falls_back_to_other_language(): void
    {
        Page::query()->delete();
        Page::create(['slug' => 'about', 'title' => ['en' => 'About Us', 'bn' => 'আমাদের সম্পর্কে'], 'content' => ['en' => '', 'bn' => '<h1></h1><p>বাংলা লেখা</p>'], 'is_active' => true]);
        Page::create(['slug' => 'return-refund-policy', 'title' => ['en' => 'Returns'], 'content' => ['en' => '<p>2 days</p>'], 'is_active' => true]);
        Page::create(['slug' => 'hidden', 'title' => ['en' => 'Hidden'], 'content' => ['en' => 'x'], 'is_active' => false]);

        // ফুটারের কপিরাইটে "Developed by …" (config থেকে)
        $this->getJson('/api/bootstrap?lang=en')->assertJsonPath('brand.developed_by', config('app.developed_by'));
        $pages = $this->getJson('/api/bootstrap?lang=en')->assertOk()->json('pages');
        $this->assertSame(['about', 'return-refund-policy'], array_column($pages, 'slug'));
        $this->assertSame(['about', 'return'], array_column($pages, 'role'));
        $this->assertSame('About Us', $pages[0]['title']);

        // bn-এ শিরোনাম না থাকলে en
        $this->assertSame('Returns', $this->getJson('/api/bootstrap?lang=bn')->json('pages.1.title'));

        // en লেখা খালি → বাংলা লেখা, খালি <h1> বাদ
        $content = $this->getJson('/api/pages/about?lang=en')->assertOk()->json('data.content');
        $this->assertStringContainsString('বাংলা লেখা', $content);
        $this->assertStringNotContainsString('<h1>', $content);

        $this->getJson('/api/pages/hidden')->assertNotFound();
    }
}
