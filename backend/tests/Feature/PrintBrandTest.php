<?php

namespace Tests\Feature;

use App\Filament\Pages\MisReports;
use App\Filament\Pages\Pos\PointOfSale;
use App\Models\Order;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * মালিক 2026-12-04: সব রিপোর্ট, ইনভয়েস আর POS থার্মাল প্রিন্টে
 * লোগো আপলোড থাকলে শুধু লোগো, না থাকলে শুধু দোকানের নাম — দুটো একসাথে নয়।
 */
class PrintBrandTest extends TestCase
{
    use RefreshDatabase;

    private const NAME = 'Zeta Grocers';

    private function urls(): array
    {
        $this->seed(RolesSeeder::class);
        Modules::save(['pos' => true]);
        app(SettingsRepository::class)->set('general.site_name', self::NAME);
        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin);

        $counter = PosTerminal::create(['name' => 'Counter 1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        app(PosService::class)->openSession($counter, $admin, 0);
        Product::factory()->create(['price' => 100, 'stock' => 5, 'sku' => 'B-1']);
        Livewire::test(PointOfSale::class)->call('scan', 'B-1')->call('startPay')->call('complete');
        $o = Order::where('source', Order::SOURCE_POS)->firstOrFail();
        $from = now()->startOfMonth()->toDateString();

        return [
            'A4 invoice' => route('admin.invoices', ['ids' => $o->id]),
            'POS A4 invoice' => route('admin.pos.invoice', $o),
            'POS receipt' => route('admin.pos.receipt', $o),
            'POS shift report' => route('admin.pos.shift', PosSession::firstOrFail()),
            'MIS A4 print' => route('admin.mis.print', ['cat' => 'sales', 'r' => 'product', 'from' => $from, 'to' => now()->toDateString()]),
            'MIS page' => MisReports::getUrl(['cat' => 'sales', 'r' => 'product']),
            'POS report page' => \App\Filament\Pages\Pos\PosReport::getUrl(),
        ];
    }

    /** নামটা আলাদা লেখা হিসেবে (div/h1/b/strong-এর ভেতরে) আছে কিনা — ধন্যবাদের লাইন বা alt বাদে */
    private function nameShown(string $html): bool
    {
        return (bool) preg_match('#>\s*'.preg_quote(self::NAME, '#').'\s*</(div|h1|b|strong)>#', $html);
    }

    public function test_logo_only_when_uploaded_otherwise_name_only(): void
    {
        $urls = $this->urls();

        // লোগো নেই → শুধু নাম
        foreach ($urls as $label => $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertTrue($this->nameShown($html), "$label: name expected");
            $this->assertStringNotContainsString('alt="'.self::NAME.'"', $html, "$label: no logo expected");
        }

        // লোগো আপলোড → শুধু লোগো
        app(SettingsRepository::class)->set(Brand::LOGO, 'branding/logo.png');
        foreach ($urls as $label => $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('alt="'.self::NAME.'"', $html, "$label: logo expected");
            $this->assertFalse($this->nameShown($html), "$label: name must not show with the logo");
        }

        // POS settings-এ রসিদে লোগো বন্ধ → রসিদে নাম
        app(SettingsRepository::class)->set(PosService::SHOW_LOGO, '0');
        $html = $this->get($urls['POS receipt'])->getContent();
        $this->assertTrue($this->nameShown($html));
        $this->assertStringNotContainsString('alt="'.self::NAME.'"', $html);
    }
}
