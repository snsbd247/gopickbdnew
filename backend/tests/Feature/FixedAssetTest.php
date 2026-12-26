<?php

namespace Tests\Feature;

use App\Filament\Resources\FixedAssetResource\Pages\CreateFixedAsset;
use App\Filament\Resources\FixedAssetResource\Pages\EditFixedAsset;
use App\Filament\Resources\FixedAssetResource\Pages\ListFixedAssets;
use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Accounting\AccountingReports;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\FixedAssets;
use App\Services\Accounting\Ledger;
use App\Services\Ledger\PartyLedger;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Fixed assets (মডিউল fixed_assets, plan.md §১৪.ট-৮) */
class FixedAssetTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['fixed_assets' => true, 'accounting' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->travelTo('2026-12-15 10:00');
    }

    private function bal(string $key): float
    {
        return app(Ledger::class)->balance(app(ChartOfAccounts::class)->get($key));
    }

    private function asset(array $d = []): FixedAsset
    {
        return app(FixedAssets::class)->create($d + ['name' => 'Laptop', 'category' => 'computer', 'purchase_date' => '2026-12-05', 'cost' => 36000, 'salvage' => 0, 'life_years' => 3,
            'bought_with' => 'money', 'account_id' => app(ChartOfAccounts::class)->get('bank')->id], $this->mgr);
    }

    private function balanced(): void
    {
        $t = app(AccountingReports::class)->trialBalance(now()->toDateString());
        $this->assertEqualsWithDelta($t['debit'], $t['credit'], 0.001);
    }

    public function test_buy_from_admin_then_monthly_depreciation_never_twice(): void
    {
        $bank = app(ChartOfAccounts::class)->get('bank')->id;
        Livewire::actingAs($this->mgr, 'web')->test(CreateFixedAsset::class)
            ->fillForm(['name' => 'Laptop', 'category' => 'computer', 'purchase_date' => '2026-10-20', 'cost' => 36000, 'life_years' => 3, 'salvage' => 0, 'bought_with' => 'money', 'account_id' => $bank])
            ->call('create')->assertHasNoFormErrors();
        $a = FixedAsset::sole();
        $this->assertSame('FA-00001', $a->asset_no);
        // অক্টোবর আর নভেম্বর শেষ — ডিসেম্বর এখনো চলছে
        $this->assertSame(2, $a->depreciations()->count());
        $this->assertEquals([-36000, 36000, -2000, 2000], [$this->bal('bank'), $this->bal('fixed_assets'), $this->bal('accumulated_depreciation'), $this->bal('depreciation')]);

        $this->artisan('assets:depreciate')->assertSuccessful();
        $this->assertSame(2, $a->depreciations()->count());
        $this->travelTo('2027-01-01 01:40');
        $this->artisan('assets:depreciate')->assertSuccessful();
        $this->assertSame(3, $a->depreciations()->count());
        $e = JournalEntry::where('source_event', 'asset.depreciation')->latest('id')->first();
        $this->assertSame('2026-12-31', $e->entry_date->toDateString());
        $this->balanced();

        Livewire::test(ListFixedAssets::class)->assertSee('Laptop')->callAction('depreciate')->assertNotified('Nothing to post — all months are done');
        $this->assertStringContainsString('33,000.00', (string) $this->actingAs($this->mgr)->get('/admin/fixed-assets/register')->assertOk()->getContent());
        $this->assertStringStartsWith('PK', $this->get('/admin/fixed-assets/register?format=xlsx')->assertOk()->streamedContent());
    }

    public function test_life_ends_exactly_and_edit_spreads_what_is_left(): void
    {
        $a = $this->asset(['cost' => 1000, 'life_years' => 0.25, 'purchase_date' => '2026-12-01']);
        $this->travelTo('2027-08-02');
        $this->assertSame(3, app(FixedAssets::class)->runDue());
        $this->assertSame([333.33, 333.34, 333.33], $a->depreciations()->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertEquals(0, $a->fresh()->bookValue());

        $b = $this->asset(['cost' => 12000, 'life_years' => 1, 'purchase_date' => '2027-06-01']); // জুন, জুলাই = ২০০০
        Livewire::actingAs($this->mgr, 'web')->test(EditFixedAsset::class, ['record' => $b->getKey()])->fillForm(['life_years' => 2, 'salvage' => 1200, 'name' => 'Laptop 2'])->call('save')->assertHasNoFormErrors();
        $this->travelTo('2027-09-01');
        app(FixedAssets::class)->runDue();
        $this->assertEquals(400, $b->depreciations()->reorder('month', 'desc')->first()->amount); // (12000 − 1200 − 2000) ÷ 22 মাস
        $this->assertSame('Laptop 2', $b->fresh()->name);

        $land = $this->asset(['name' => 'Land', 'life_years' => 0, 'purchase_date' => '2027-01-01']);
        $this->assertSame(0, $land->depreciations()->count());
    }

    public function test_asset_owned_before_goes_to_opening_balance(): void
    {
        $this->assertSame(12000.0, FixedAssets::usedUp(36000, 0, 3, '2025-12-10', '2026-12-10'));
        $a = $this->asset(['bought_with' => 'opening', 'purchase_date' => '2025-12-10', 'book_date' => '2026-12-10', 'opening_depreciation' => 12000]);
        $this->assertEquals([0, 24000, -12000], [$this->bal('bank'), $this->bal('opening_equity'), $this->bal('accumulated_depreciation')]);
        $this->travelTo('2027-01-02');
        app(FixedAssets::class)->runDue();
        $this->assertEquals(1000, $a->depreciations()->sole()->amount);
        $this->balanced();
    }

    public function test_credit_purchase_shows_in_supplier_ledger_and_is_paid(): void
    {
        $sup = Supplier::create(['name' => 'Karim Traders', 'phone' => '01811000777']);
        $a = $this->asset(['bought_with' => 'supplier', 'supplier_id' => $sup->id, 'cost' => 9000]);
        $this->assertEquals([0, 9000], [$this->bal('bank'), $this->bal('supplier_payable')]);
        $this->assertEquals(9000, app(AccountingReports::class)->payableAging()->sole()->total);

        $cash = app(ChartOfAccounts::class)->get('cash')->id;
        Livewire::actingAs($this->mgr, 'web')->test(ListFixedAssets::class)
            ->callTableAction('pay', $a->getKey(), ['amount' => 9500, 'account_id' => $cash, 'paid_on' => '2026-12-15'])->assertNotified();
        $this->assertEquals(0, $a->payments()->count());
        Livewire::test(ListFixedAssets::class)->callTableAction('pay', $a->getKey(), ['amount' => 4000, 'account_id' => $cash, 'paid_on' => '2026-12-15'])->assertHasNoTableActionErrors();
        $this->assertEquals([5000, 5000, -4000], [$a->fresh()->due(), $this->bal('supplier_payable'), $this->bal('cash')]);
        $this->assertEquals(5000, app(PartyLedger::class)->supplier($sup, '2026-12-01', '2026-12-31')['closing']);
    }

    public function test_sell_write_off_undo_and_delete(): void
    {
        $bank = app(ChartOfAccounts::class)->get('bank')->id;
        $a = $this->asset(['purchase_date' => '2026-10-05']); // অক্টোবর–নভেম্বর = ২০০০
        Livewire::actingAs($this->mgr, 'web')->test(ListFixedAssets::class)
            ->callTableAction('sell', $a->getKey(), ['amount' => 35000, 'account_id' => $bank, 'disposed_on' => '2026-12-15'])->assertHasNoTableActionErrors();
        $this->assertSame('sold', $a->fresh()->status);
        $this->assertEquals([1000, 0, 0, -1000], [$this->bal('asset_gain'), $this->bal('fixed_assets'), $this->bal('accumulated_depreciation'), $this->bal('bank')]);
        $this->travelTo('2027-02-01');
        $this->assertSame(0, app(FixedAssets::class)->runDue());
        $reg = app(FixedAssets::class)->register('2027-02-01');
        $this->assertSame([0, 1, 1000.0], [$reg['owned']->count(), $reg['gone']->count(), $reg['gone'][0]->result]);
        $this->assertCount(1, app(FixedAssets::class)->register('2026-12-01')['owned']);

        Livewire::test(ListFixedAssets::class)->callTableAction('undo', $a->getKey());
        $this->assertSame(2, app(FixedAssets::class)->runDue()); // ডিসেম্বর, জানুয়ারি
        Livewire::test(ListFixedAssets::class)->callTableAction('writeOff', $a->getKey(), ['disposed_on' => '2027-02-01', 'note' => 'Stolen']);
        $this->assertSame('written_off', $a->fresh()->status);
        $this->assertEquals([32000, 0, 0], [$this->bal('asset_loss'), $this->bal('fixed_assets'), $this->bal('asset_gain')]);
        $this->balanced();

        Livewire::test(ListFixedAssets::class)->callTableAction('remove', $a->getKey());
        $this->assertSame(0, FixedAsset::count());
        foreach (['bank', 'fixed_assets', 'accumulated_depreciation', 'depreciation', 'asset_loss', 'asset_gain'] as $k) {
            $this->assertEquals(0, $this->bal($k), $k);
        }
    }

    public function test_rules_lock_and_access(): void
    {
        foreach ([['cost' => 0], ['salvage' => 40000], ['purchase_date' => '2026-12-20'], ['account_id' => app(ChartOfAccounts::class)->get('sales')->id], ['bought_with' => 'supplier']] as $bad) {
            try {
                $this->asset($bad);
                $this->fail(json_encode($bad));
            } catch (RuntimeException) {
                $this->assertSame(0, FixedAsset::count());
            }
        }
        app(SettingsRepository::class)->set(Ledger::LOCK_KEY, '2026-11-30');
        $a = $this->asset(['purchase_date' => '2026-10-05']);
        $this->assertSame(['2026-12-01'], JournalEntry::pluck('entry_date')->map->toDateString()->unique()->all()); // লকের পরদিন
        $this->assertSame(2, $a->depreciations()->count());

        $op = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $op->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($op)->get('/admin/fixed-assets')->assertForbidden();
        $this->get('/admin/fixed-assets/register')->assertForbidden();
        $share = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $share->assignRole(User::ROLE_SHAREHOLDER);
        $this->actingAs($share)->get('/admin/fixed-assets')->assertOk();
        $this->get('/admin/fixed-assets/create')->assertForbidden();
        $this->actingAs($this->mgr);
        Modules::save(['fixed_assets' => true, 'accounting' => false]);
        $this->get('/admin/fixed-assets')->assertForbidden();
        $this->assertSame(0, app(FixedAssets::class)->runDue());
        $this->assertTrue(Account::where('system_key', 'fixed_assets')->exists());
    }
}
