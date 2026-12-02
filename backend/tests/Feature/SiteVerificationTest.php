<?php

namespace Tests\Feature;

use App\Services\Seo\MetaInjector;
use App\Services\Settings\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Google / Facebook / Bing ডোমেইন যাচাইয়ের meta tag */
class SiteVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_codes_are_cleaned_and_injected(): void
    {
        $this->assertSame('abc123XYZ_-', MetaInjector::cleanCode('<meta name="google-site-verification" content="abc123XYZ_-" />'));
        $this->assertSame('k9zq1w2e3r4t5y', MetaInjector::cleanCode('k9zq1w2e3r4t5y'));
        $this->assertNull(MetaInjector::cleanCode('"><script>alert(1)</script>'));

        if (! is_file(public_path('app/index.html'))) {
            $this->markTestSkipped('Storefront build missing');
        }
        $s = app(SettingsRepository::class);
        $s->set('seo.google_verification', 'abc123XYZ_-');
        $s->set('seo.facebook_domain_verification', 'k9zq1w2e3r4t5y');
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="google-site-verification" content="abc123XYZ_-">', $html);
        $this->assertStringContainsString('<meta name="facebook-domain-verification" content="k9zq1w2e3r4t5y">', $html);
        $this->assertStringNotContainsString('msvalidate.01', $html);
    }
}
