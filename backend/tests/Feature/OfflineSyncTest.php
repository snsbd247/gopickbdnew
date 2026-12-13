<?php

namespace Tests\Feature;

use App\Filament\Resources\BranchResource;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\SyncDevice;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Accounting\ChartOfAccounts;
use App\Support\Branches;
use App\Support\Modules;
use App\Sync\Applier;
use App\Sync\Capture;
use App\Sync\Changes;
use App\Sync\Cloud;
use App\Sync\Node;
use App\Sync\Tables;
use Database\Seeders\RolesSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** v1.20.0 — অফলাইন সিংক (plan.md §১৪.ছ ধাপ ২-৩): কনফ্লিক্ট-মুক্ত নিয়ম */
class OfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        app(ChartOfAccounts::class)->ensure();
        $this->owner = User::factory()->create(['type' => User::TYPE_ADMIN, 'is_platform_owner' => true]);
        $this->owner->assignRole(User::ROLE_SUPER_ADMIN);
        Modules::save(['branches' => true, 'inventory' => true, 'offline_sync' => true]);
        Branches::flush();
        Changes::$lag = 0;
    }

    protected function tearDown(): void
    {
        Node::fake(null);
        Capture::flush();
        Tables::flush();
        parent::tearDown();
    }

    private function branch(string $name, string $code): array
    {
        $b = BranchResource::saveWith(null, ['name' => $name, 'code' => $code, 'staff' => []]);

        return [$b, Warehouse::withoutGlobalScope('branch')->where('branch_id', $b->id)->firstOrFail()];
    }

    private function cloud(): void
    {
        Node::fake(['role' => 'cloud', 'slot' => 1]);
        Capture::flush();
    }

    /** ক্লাউডে PC যোগ + pair → [device, token] */
    private function pairedDevice(Branch $b): array
    {
        $this->cloud();
        [$d, $code] = Cloud::addDevice('Counter PC', $b->id, $this->owner->id);
        $res = $this->postJson('/api/sync/pair', ['code' => $code, 'schema' => Node::schema()])->assertOk();
        Capture::flush();

        return [$d->fresh(), $res->json('token')];
    }

    private function api(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token, 'X-Sync-Schema' => Node::schema()];
    }

    public function test_off_by_default_nothing_is_recorded(): void
    {
        $this->assertFalse(Node::active());
        $p = Product::factory()->create();
        $p->update(['price' => 999]);
        Product::whereKey($p->id)->update(['sku' => 'BULK-1']);
        $p->delete();
        $this->assertSame(0, DB::table('sync_changes')->count());
        $this->assertSame('', Node::tag());
    }

    public function test_cloud_records_every_kind_of_write_but_not_derived_stock(): void
    {
        $this->cloud();
        $p = Product::factory()->create();
        $this->assertDatabaseHas('sync_changes', ['tbl' => 'products', 'row_id' => $p->id, 'op' => 'u']);
        DB::table('sync_changes')->delete();

        Product::whereKey($p->id)->increment('stock', 5);           // নিজের হিসাব — নোট নয়
        $this->assertSame(0, DB::table('sync_changes')->count());
        Product::whereKey($p->id)->update(['price' => 777]);         // bulk update — ধরা পড়ে
        $this->assertSame(1, DB::table('sync_changes')->where('tbl', 'products')->count());

        $c = Customer::create(['name' => 'Rahim', 'phone' => '01710000001']);
        $c->forceDelete();
        $this->assertDatabaseHas('sync_changes', ['tbl' => 'customers', 'row_id' => $c->id, 'op' => 'd']);
        // সিংক হয় না এমন টেবিল
        DB::table('sync_changes')->delete();
        \App\Models\Setting::create(['group' => 'x', 'key' => 'x.y', 'value' => '1']);
        $this->assertSame(0, DB::table('sync_changes')->count());
    }

    public function test_pairing_and_device_auth(): void
    {
        [$b] = $this->branch('Mirpur', 'MRP');
        [$d, $token] = $this->pairedDevice($b);
        $this->assertTrue(Node::isCloud());
        $this->assertSame(2, $d->slot);
        $this->assertNotNull($d->paired_at);
        // কোড একবারই
        $this->postJson('/api/sync/pair', ['code' => 'ABCD-EFGH', 'schema' => Node::schema()])->assertStatus(422);
        $this->getJson('/api/sync/ping', $this->api($token))->assertOk()->assertJson(['ok' => true]);
        $this->getJson('/api/sync/ping', ['Authorization' => 'Bearer wrong-token-wrong-token-wrong-token', 'X-Sync-Schema' => Node::schema()])->assertStatus(401);
        $this->getJson('/api/sync/ping', ['Authorization' => 'Bearer '.$token, 'X-Sync-Schema' => 'old'])->assertStatus(409);
        // হেড অফিসে PC নয়, এক শাখায় একটাই
        $this->expectException(\RuntimeException::class);
        Cloud::addDevice('Second', $b->id);
    }

    public function test_push_applies_branch_sale_once_with_stock_and_customer_merge(): void
    {
        [$b, $wh] = $this->branch('Mirpur', 'MRP');
        $p = Product::factory()->create(['stock' => 0]);
        DB::table('warehouse_stocks')->insert(['warehouse_id' => $wh->id, 'product_id' => $p->id, 'vkey' => 0, 'qty' => 10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('products')->where('id', $p->id)->update(['stock' => 10]);
        $existing = Customer::create(['name' => 'Karim', 'phone' => '01711111111']);
        [$d, $token] = $this->pairedDevice($b);

        $now = now()->toDateTimeString();
        $items = [
            // PC-তে নতুন বানানো কাস্টমার — ফোন ক্লাউডে আগে থেকেই আছে → মার্জ
            ['t' => 'customers', 'op' => 'u', 'id' => 1000002, 'row' => ['id' => 1000002, 'name' => 'Karim B', 'phone' => '01711111111', 'total_orders' => 99, 'created_at' => $now, 'updated_at' => $now]],
            ['t' => 'orders', 'op' => 'u', 'id' => 1000102, 'row' => [
                'id' => 1000102, 'branch_id' => $b->id, 'order_no' => 'SP-MRP-261214-1', 'customer_id' => 1000002, 'source' => 'pos', 'warehouse_id' => $wh->id,
                'name' => 'Karim', 'phone' => '01711111111', 'address' => 'Shop', 'subtotal' => 300, 'delivery_charge' => 0, 'discount' => 0, 'total' => 300, 'cod_amount' => 0,
                'payment_method' => 'pos', 'payment_status' => 'paid', 'status' => 'delivered', 'created_at' => $now, 'updated_at' => $now]],
            ['t' => 'order_items', 'op' => 'u', 'id' => 1000202, 'row' => ['id' => 1000202, 'order_id' => 1000102, 'product_id' => $p->id, 'product_name' => $p->name, 'unit_price' => 100, 'qty' => 3, 'line_total' => 300, 'created_at' => $now, 'updated_at' => $now]],
            ['t' => 'stock_movements', 'op' => 'u', 'id' => 1000302, 'row' => ['id' => 1000302, 'product_id' => $p->id, 'warehouse_id' => $wh->id, 'qty' => -3, 'affects_total' => 1, 'stock_after' => 7, 'type' => 'sale', 'created_at' => $now]],
        ];
        $res = $this->postJson('/api/sync/push', ['seq' => 500, 'items' => $items], $this->api($token))->assertOk();
        $this->assertSame([['from' => 1000002, 'to' => $existing->id]], $res->json('merges'));

        $this->assertDatabaseMissing('customers', ['id' => 1000002]);
        $this->assertDatabaseHas('orders', ['id' => 1000102, 'customer_id' => $existing->id, 'order_no' => 'SP-MRP-261214-1']);
        $this->assertDatabaseHas('order_items', ['id' => 1000202, 'order_id' => 1000102]);
        $this->assertEquals(7, DB::table('warehouse_stocks')->where(['warehouse_id' => $wh->id, 'product_id' => $p->id])->value('qty'));
        $this->assertEquals(7, (float) Product::find($p->id)->stock);
        $existing->refresh();
        $this->assertSame(1, (int) $existing->total_orders);
        $this->assertSame(1, (int) $existing->delivered_orders);
        $this->assertEquals(300, (float) $existing->total_spent);
        // অন্য PC-গুলোর জন্য নোট, পাঠানো PC-র নাম সহ
        $this->assertDatabaseHas('sync_changes', ['tbl' => 'orders', 'row_id' => 1000102, 'origin_device_id' => $d->id, 'branch_id' => $b->id]);

        // একই ব্যাচ আবার (উত্তর হারিয়ে গেলে) — কিছুই দুবার নয়
        $this->postJson('/api/sync/push', ['seq' => 500, 'items' => $items], $this->api($token))->assertOk()->assertJson(['duplicate' => true]);
        $this->postJson('/api/sync/push', ['seq' => 600, 'items' => array_slice($items, 1)], $this->api($token))->assertOk();
        $this->assertEquals(7, (float) Product::find($p->id)->stock);
        $this->assertSame(1, (int) $existing->fresh()->total_orders);

        // পরে স্ট্যাটাস বদল (ফেরত) → গণনা ঠিকঠাক
        $items[1]['row']['status'] = 'returned';
        $items[1]['row']['updated_at'] = now()->addMinute()->toDateTimeString();
        $this->postJson('/api/sync/push', ['seq' => 700, 'items' => [$items[1]]], $this->api($token))->assertOk();
        $existing->refresh();
        $this->assertSame(0, (int) $existing->delivered_orders);
        $this->assertSame(1, (int) $existing->returned_orders);
        $this->assertEquals(0, (float) $existing->total_spent);
    }

    public function test_device_cannot_change_master_data_or_other_branches(): void
    {
        [$b] = $this->branch('Mirpur', 'MRP');
        [$b2] = $this->branch('Dhanmondi', 'DHN');
        $p = Product::factory()->create(['price' => 500]);
        [, $token] = $this->pairedDevice($b);
        $now = now()->toDateTimeString();
        $row = (array) DB::table('products')->find($p->id);
        $row['price'] = 1;
        $this->postJson('/api/sync/push', ['seq' => 10, 'items' => [
            ['t' => 'products', 'op' => 'u', 'id' => $p->id, 'row' => $row],
            ['t' => 'expenses', 'op' => 'u', 'id' => 1000402, 'row' => ['id' => 1000402, 'branch_id' => $b2->id, 'expense_date' => now()->toDateString(), 'amount' => 50, 'method' => 'cash', 'created_at' => $now, 'updated_at' => $now]],
            ['t' => 'settings', 'op' => 'u', 'id' => 1, 'row' => ['group' => 'x', 'key' => 'x', 'value' => 'y']],
        ]], $this->api($token))->assertOk()->assertJson(['applied' => 0, 'issues' => 3]);
        $this->assertEquals(500, (float) $p->fresh()->price);
        $this->assertDatabaseMissing('expenses', ['id' => 1000402]);
        $this->assertSame(3, DB::table('sync_issues')->count());
    }

    public function test_cloud_cannot_edit_rows_of_a_branch_that_has_its_own_computer(): void
    {
        [$b] = $this->branch('Mirpur', 'MRP');
        [$b2] = $this->branch('Dhanmondi', 'DHN');
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Sync test'], ['is_active' => true]);
        $this->actingAs($this->owner);
        session([Branches::SESSION => $b->id]);
        $e = Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 100, 'method' => 'cash']);
        $this->assertSame($b->id, $e->branch_id);
        $this->pairedDevice($b);

        // অন্য শাখা (PC নেই) — চলে
        session([Branches::SESSION => $b2->id]);
        Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 50, 'method' => 'cash']);

        $this->expectException(AuthorizationException::class);
        Expense::withoutGlobalScopes()->find($e->id)->update(['amount' => 1]);
    }

    public function test_pull_sends_master_and_own_branch_only(): void
    {
        [$b, $wh] = $this->branch('Mirpur', 'MRP');
        [$b2] = $this->branch('Dhanmondi', 'DHN');
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Sync test'], ['is_active' => true]);
        [$d, $token] = $this->pairedDevice($b);
        DB::table('sync_changes')->delete();

        $p = Product::factory()->create(['name' => 'New shirt']);
        $this->actingAs($this->owner);
        session([Branches::SESSION => $b2->id]);
        $other = Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 70, 'method' => 'cash']);
        // HO থেকে এই শাখায় ট্রান্সফার — দুই শাখারই
        $t = \App\Models\StockTransfer::create(['transfer_no' => 'TR-T-1', 'from_warehouse_id' => app(\App\Services\Inventory\StockService::class)->defaultWarehouse()->id,
            'to_warehouse_id' => $wh->id, 'transfer_date' => now(), 'status' => 'draft']);

        $res = $this->getJson('/api/sync/pull?after=0', $this->api($token))->assertOk();
        $got = collect($res->json('items'))->map(fn ($i) => $i['t'].':'.$i['id']);
        $this->assertContains('products:'.$p->id, $got);
        $this->assertContains('stock_transfers:'.$t->id, $got);
        $this->assertNotContains('expenses:'.$other->id, $got);
        // পণ্যের স্টক (নিজের হিসাব) পাঠানো হয় না
        $prod = collect($res->json('items'))->firstWhere('t', 'products');
        $this->assertArrayNotHasKey('stock', $prod['row']);
        $this->assertArrayHasKey('settings', $res->json('snap'));
        $this->assertGreaterThan(0, $res->json('cursor'));
        // শেষ cursor থেকে আবার — খালি
        $this->getJson('/api/sync/pull?after='.$res->json('cursor'), $this->api($token))->assertOk()->assertJson(['items' => []]);
    }

    public function test_branch_computer_rules_numbers_and_local_apply(): void
    {
        [$b, $wh] = $this->branch('Mirpur', 'MRP');
        [$b2] = $this->branch('Dhanmondi', 'DHN');
        $p = Product::factory()->create(['price' => 500, 'stock' => 4]);
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Sync test'], ['is_active' => true]);
        app(ChartOfAccounts::class)->forExpenseCategory($cat);
        app(ChartOfAccounts::class)->cashFor($b->id);
        Node::fake(['role' => 'local', 'slot' => 2, 'branch_id' => $b->id, 'branch_code' => 'MRP', 'device_id' => 9]);
        Branches::flush();
        $this->actingAs($this->owner);

        $this->assertSame('MRP-', Node::tag());
        $this->assertStringStartsWith('PO-MRP-', Purchase::nextNumber());
        $this->assertSame($b->id, Branches::currentId());

        // নিজের হিসাব (স্টক) বদলাতে পারে; দাম নয়
        Product::whereKey($p->id)->increment('stock', -1);
        $this->assertSame(0, DB::table('sync_changes')->count());
        try {
            $p->update(['price' => 1]);
            $this->fail('price change must be blocked on the branch computer');
        } catch (AuthorizationException) {
        }
        // শাখার খরচ — নোট হয় (ক্লাউডে যাবে), সাথে হিসাবের এন্ট্রি
        $e = Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 120, 'method' => 'cash']);
        $this->assertSame($b->id, $e->branch_id);
        $this->assertDatabaseHas('sync_changes', ['tbl' => 'expenses', 'row_id' => $e->id, 'branch_id' => $b->id]);
        $this->assertTrue(DB::table('sync_changes')->where('tbl', 'journal_entries')->exists());
        // ওয়ালেট শুধু অনলাইনে
        try {
            \App\Models\Wallet::create(['owner_type' => 'x', 'owner_id' => 1, 'balance' => 0]);
            $this->fail('wallet must be online-only');
        } catch (AuthorizationException) {
        }
        // ক্লাউড থেকে পণ্য এলে দাম বসে, স্টক এই PC-র নিজেরটাই থাকে; একই ফোনের লোকাল কাস্টমার ক্লাউডেরটায় মিশে যায়
        $local = Customer::create(['name' => 'Walk', 'phone' => '01799999999']);
        $row = (array) DB::table('products')->find($p->id);
        $row['price'] = 650;
        $row['stock'] = 100;
        $now = now()->toDateTimeString();
        (new Applier)->apply([
            ['t' => 'products', 'op' => 'u', 'id' => $p->id, 'row' => $row],
            ['t' => 'customers', 'op' => 'u', 'id' => 501, 'row' => ['id' => 501, 'name' => 'Walk C', 'phone' => '01799999999', 'total_orders' => 3, 'created_at' => $now, 'updated_at' => $now]],
            ['t' => 'stock_movements', 'op' => 'u', 'id' => 601, 'row' => ['id' => 601, 'product_id' => $p->id, 'warehouse_id' => $wh->id, 'qty' => 2, 'affects_total' => 1, 'stock_after' => 2, 'type' => 'transfer_in', 'created_at' => $now]],
        ]);
        $this->assertEquals(650, (float) $p->fresh()->price);
        $this->assertEquals(5, (float) $p->fresh()->stock); // 4 −1 +2
        $this->assertDatabaseMissing('customers', ['id' => $local->id]);
        $this->assertSame(3, (int) Customer::find(501)->total_orders);
        // অন্য শাখার জিনিস নয়
        $this->expectException(AuthorizationException::class);
        Expense::create(['branch_id' => $b2->id, 'expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 1, 'method' => 'cash']);
    }

    public function test_branch_computer_downloads_missing_pictures_once(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        $p = Product::factory()->create();
        foreach (['products/a b.jpg', 'products/gone.jpg', '../evil.jpg', 'products/x.php'] as $path) {
            DB::table('product_images')->insert(['product_id' => $p->id, 'path' => $path, 'sort' => 0]);
        }
        Node::fake(['role' => 'local', 'slot' => 2, 'branch_id' => 1, 'branch_code' => 'MRP', 'cloud_url' => 'https://main.test']);
        \Illuminate\Support\Facades\Http::fake([
            'main.test/storage/products/a%20b.jpg' => \Illuminate\Support\Facades\Http::response('IMG', 200, ['Content-Type' => 'image/jpeg']),
            '*' => \Illuminate\Support\Facades\Http::response('no', 404),
        ]);
        $this->assertSame(1, \App\Sync\Files::fetch());
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists('products/a b.jpg');
        $this->assertSame(0, \App\Sync\Files::fetch());
        \Illuminate\Support\Facades\Http::assertSentCount(2); // .. আর .php কখনো চাওয়া হয় না; 404 আবার নয়
    }

    public function test_branch_computer_works_in_a_subfolder_over_http(): void
    {
        $r = \Illuminate\Http\Request::create('http://10.0.0.5/shop/admin', 'GET', [], [], [], ['SCRIPT_NAME' => '/shop/index.php', 'SCRIPT_FILENAME' => public_path('index.php')]);
        $this->assertSame('/shop', $r->getBaseUrl());
        \App\Sync\LocalWeb::apply($r);
        $this->assertSame('http://10.0.0.5/shop/storage', config('filesystems.disks.public.url'));
        $this->assertSame('/shop', config('session.path'));
        $this->assertFalse(config('session.secure')); // HTTP-তে secure কুকি হলে লগইন হতো না
        $this->assertSame('/shop/livewire/update', app(\Livewire\Mechanisms\HandleRequests\HandleRequests::class)->getUpdateUri());
        Node::fake(['role' => 'local', 'slot' => 2, 'branch_id' => 1, 'branch_code' => 'MRP', 'cloud_url' => 'https://main.test']);
        $this->get('/')->assertRedirect('/admin');
    }
}
