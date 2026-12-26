<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Database\Seeders\DeliveryZoneSeeder;
use Database\Seeders\MessageTemplateSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** পুরনো Node/knex দোকানের DB থেকে ডেটা আনা (import:legacy-shop) */
class ImportLegacyShopTest extends TestCase
{
    use RefreshDatabase;

    private const OLD_DB = 'legacy_shop_import_test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, DeliveryZoneSeeder::class, MessageTemplateSeeder::class]);
        $this->makeOldDatabase();
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS '.self::OLD_DB);
        parent::tearDown();
    }

    private function makeOldDatabase(): void
    {
        $db = self::OLD_DB;
        DB::statement("DROP DATABASE IF EXISTS {$db}");
        DB::statement("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $tables = [
            'categories' => 'id varchar(36), name varchar(255), slug varchar(255), image_url varchar(500), meta_title varchar(255), meta_description text, position int, parent_id varchar(36), created_at timestamp null',
            'products' => 'id varchar(36), name varchar(255), slug varchar(255), price decimal(12,2), discount_price decimal(12,2), stock_qty int, images longtext, description text, short_description text, benefits longtext, status varchar(20), is_featured tinyint, category_id varchar(36), sku varchar(100), barcode varchar(100), position int, created_at timestamp null, updated_at timestamp null, deleted_at timestamp null',
            'product_variants' => 'id varchar(36), product_id varchar(36), size varchar(60), color varchar(60), stock_qty int, price decimal(12,2), sku varchar(100), position int, weight varchar(60), created_at timestamp null, updated_at timestamp null',
            'customers' => 'id varchar(36), name varchar(255), phone varchar(30), address text, total_orders int, is_fraud tinyint, notes text, city varchar(120), sub_city varchar(120), created_at timestamp null, updated_at timestamp null',
            'customer_points' => 'customer_id varchar(36), points int',
            'orders' => 'id varchar(36), product_id varchar(36), product_name varchar(255), name varchar(255), phone varchar(30), address text, quantity int, unit_price decimal(12,2), total_price decimal(12,2), payment_method varchar(30), trx_id varchar(100), status varchar(30), customer_id varchar(36), courier varchar(30), tracking_id varchar(100), delivery_charge decimal(12,2), discount decimal(12,2), admin_notes text, refunded_amount decimal(12,2), due_amount decimal(12,2), delivery_location varchar(30), coupon_code varchar(60), short_code varchar(16), ip_address varchar(64), created_at timestamp null, variant_id varchar(36), variant_label varchar(255), client_ip varchar(64), client_user_agent varchar(500), fbp varchar(100), fbc varchar(100)',
            'order_items' => 'id varchar(36), order_id varchar(36), product_id varchar(36), product_name varchar(255), variant_id varchar(36), variant_label varchar(255), quantity int, unit_price decimal(12,2), line_total decimal(12,2), created_at timestamp null',
            'order_status_history' => 'id varchar(36), order_id varchar(36), status varchar(30), note text, created_at timestamp null',
            'shipments' => 'id varchar(36), order_id varchar(36), courier varchar(30), tracking_id varchar(100), status varchar(30), raw_response longtext, created_at timestamp null, updated_at timestamp null',
            'courier_tracking' => 'id varchar(36), order_id varchar(36), courier varchar(30), tracking_id varchar(100), courier_status varchar(60), payment_status varchar(30), updated_at timestamp null',
            'transactions' => 'id varchar(36), order_id varchar(36), type varchar(20), amount decimal(12,2), status varchar(20), created_at timestamp null',
            'reviews' => 'id varchar(36), product_id varchar(36), reviewer_name varchar(255), rating int, comment text, is_approved tinyint, created_at timestamp null',
            'hero_sliders' => 'id varchar(36), title varchar(255), subtitle varchar(255), image varchar(500), eyebrow varchar(255), price_text varchar(255), button_text varchar(255), button_link varchar(500), position int, is_active tinyint, created_at timestamp null, updated_at timestamp null',
            'pages' => 'id varchar(36), title varchar(255), slug varchar(255), content longtext, is_active tinyint, position int, created_at timestamp null, updated_at timestamp null',
            'abandoned_carts' => 'id varchar(36), phone varchar(30), name varchar(255), address text, product_id varchar(36), product_name varchar(255), quantity int, recovered tinyint, created_at timestamp null',
            'sms_logs' => 'id varchar(36), order_id varchar(36), type varchar(40), phone varchar(30), message text, status varchar(20), response text, created_at timestamp null',
            'users' => 'id varchar(36), email varchar(255), password_hash varchar(255), created_at timestamp null',
            'settings' => 'id varchar(36), `key` varchar(120), value text',
            'sms_templates' => 'id varchar(36), type varchar(40), template_text text, is_active tinyint',
        ];
        foreach ($tables as $name => $cols) {
            DB::statement("CREATE TABLE {$db}.{$name} ({$cols})");
        }

        $t = '2026-11-01 10:00:00';
        $ins = fn (string $table, array $row) => DB::table("{$db}.{$table}")->insert($row);
        $ins('categories', ['id' => 'c1', 'name' => 'Bike Accessories', 'slug' => 'bike-accessories', 'position' => 1, 'created_at' => $t]);
        $ins('products', ['id' => 'p1', 'name' => 'Rain Coat', 'slug' => 'rain-coat', 'price' => 1350, 'discount_price' => 999, 'stock_qty' => 10,
            'images' => '["https://elsewhere.example/a.jpg"]', 'description' => "Line one\nLine two", 'benefits' => '["✔ Waterproof"]',
            'status' => 'active', 'is_featured' => 1, 'category_id' => 'c1', 'sku' => 'RC-1', 'position' => 0, 'created_at' => $t]);
        // দাম ০, শুধু ছাড়ের দাম; ক্যাটাগরি নেই; মুছে রাখা
        $ins('products', ['id' => 'p2', 'name' => 'Old Plate', 'slug' => 'old-plate', 'price' => 0, 'discount_price' => 350, 'stock_qty' => 5,
            'images' => '[]', 'status' => 'active', 'is_featured' => 0, 'sku' => str_repeat('x', 80), 'position' => 1, 'created_at' => $t, 'deleted_at' => $t]);
        $ins('product_variants', ['id' => 'v1', 'product_id' => 'p1', 'size' => 'XL.', 'color' => 'Blue', 'stock_qty' => 4, 'price' => 999, 'position' => 0, 'created_at' => $t]);
        $ins('product_variants', ['id' => 'v2', 'product_id' => 'p1', 'size' => 'XXL', 'color' => 'Blue', 'stock_qty' => 3, 'price' => 999, 'position' => 1, 'created_at' => $t]);
        $ins('customers', ['id' => 'k1', 'name' => 'Rahim', 'phone' => '+8801711000001', 'address' => 'Mirpur', 'is_fraud' => 0, 'city' => 'Dhaka', 'created_at' => $t]);
        $ins('customer_points', ['customer_id' => 'k1', 'points' => 120]);
        $ins('orders', ['id' => 'o1', 'name' => 'Rahim', 'phone' => '01711000001', 'address' => 'Mirpur', 'total_price' => 2068, 'payment_method' => 'cod',
            'status' => 'delivered', 'customer_id' => 'k1', 'courier' => 'steadfast', 'tracking_id' => '318499976', 'delivery_charge' => 70, 'discount' => 0,
            'due_amount' => 2068, 'delivery_location' => 'dhaka', 'short_code' => 'eab71036', 'created_at' => $t, 'fbp' => 'fb.1.x']);
        // কাস্টমার টেবিলে নেই এমন ফোন
        $ins('orders', ['id' => 'o2', 'name' => 'Karim', 'phone' => '01811000002', 'address' => 'Sylhet', 'total_price' => 480, 'payment_method' => 'cod',
            'status' => 'cancelled', 'delivery_charge' => 130, 'discount' => 0, 'delivery_location' => 'outside', 'short_code' => 'A522E07D', 'created_at' => $t]);
        $ins('order_items', ['id' => 'i1', 'order_id' => 'o1', 'product_id' => 'p1', 'product_name' => 'Rain Coat', 'variant_id' => 'v1', 'variant_label' => 'XL / Blue', 'quantity' => 2, 'unit_price' => 999, 'line_total' => 1998, 'created_at' => $t]);
        $ins('order_items', ['id' => 'i2', 'order_id' => 'o2', 'product_id' => 'p2', 'product_name' => 'Old Plate', 'quantity' => 1, 'unit_price' => 350, 'line_total' => 350, 'created_at' => $t]);
        $ins('order_status_history', ['id' => 'h1', 'order_id' => 'o1', 'status' => 'confirmed', 'created_at' => '2026-11-01 11:00:00']);
        $ins('order_status_history', ['id' => 'h2', 'order_id' => 'o1', 'status' => 'delivered', 'created_at' => '2026-11-03 11:00:00']);
        $ins('shipments', ['id' => 's1', 'order_id' => 'o1', 'courier' => 'steadfast', 'tracking_id' => '318499976', 'status' => 'created', 'created_at' => $t,
            'raw_response' => '{"consignment":{"consignment_id":318499976,"tracking_code":"SFR1","tracking_link":"https://steadfast.example/t/1"}}']);
        $ins('courier_tracking', ['id' => 'ct1', 'order_id' => 'o1', 'courier' => 'steadfast', 'tracking_id' => '318499976', 'courier_status' => 'delivered', 'payment_status' => 'paid', 'updated_at' => $t]);
        $ins('transactions', ['id' => 't1', 'order_id' => 'o1', 'type' => 'sale', 'amount' => 2068, 'status' => 'paid', 'created_at' => $t]);
        $ins('reviews', ['id' => 'r1', 'product_id' => 'p1', 'reviewer_name' => 'Rahim', 'rating' => 5, 'comment' => 'Good', 'is_approved' => 1, 'created_at' => $t]);
        $ins('hero_sliders', ['id' => 'b1', 'title' => 'Shop', 'image' => null, 'position' => 0, 'is_active' => 1, 'created_at' => $t]);
        $ins('pages', ['id' => 'pg1', 'title' => 'About Us', 'slug' => 'about', 'content' => '<p>Hello</p>', 'is_active' => 1, 'position' => 0, 'created_at' => $t]);
        $ins('abandoned_carts', ['id' => 'a1', 'phone' => '01911000003', 'name' => 'Jamal', 'product_id' => 'p1', 'product_name' => 'Rain Coat', 'quantity' => 1, 'recovered' => 0, 'created_at' => $t]);
        $ins('sms_logs', ['id' => 'l1', 'order_id' => 'o1', 'type' => 'confirmed', 'phone' => '01711000001', 'message' => 'Confirmed', 'status' => 'sent', 'created_at' => $t]);
        $ins('users', ['id' => 'u1', 'email' => 'Owner@Shop.test', 'password_hash' => '$2a$04$'.substr(Hash::make('secret-pass'), 7), 'created_at' => $t]);
        foreach ([
            'site_name' => 'Old Shop', 'phone_number' => '01700000000', 'default_courier' => 'steadfast',
            'steadfast_api_key' => 'sf-key', 'steadfast_secret_key' => 'sf-secret', 'greenweb_sms_token' => 'gw-token',
            'meta_pixel_id' => '123', 'meta_tracking_enabled' => 'true', 'delivery_charge_dhaka' => '65', 'theme_primary' => '357 84% 38%',
            'loyalty_enabled' => 'true', 'loyalty_taka_per_point' => '1', 'loyalty_min_redeem_points' => '50',
        ] as $k => $v) {
            $ins('settings', ['id' => $k, 'key' => $k, 'value' => $v]);
        }
        $ins('sms_templates', ['id' => 'st1', 'type' => 'confirmed', 'template_text' => 'Order #{order_id} confirmed, total {amount}', 'is_active' => 1]);
    }

    private function runImport(): void
    {
        putenv('LEGACY_DB_PASSWORD='.config('database.connections.mysql.password'));
        $this->artisan('import:legacy-shop', [
            '--host' => config('database.connections.mysql.host'),
            '--port' => config('database.connections.mysql.port'),
            '--database' => self::OLD_DB,
            '--username' => config('database.connections.mysql.username'),
            '--no-images' => true,
        ])->assertSuccessful();
    }

    public function test_imports_catalogue_customers_orders_couriers_and_settings_without_side_effects(): void
    {
        Queue::fake();
        Http::fake();

        $this->runImport();

        // ক্যাটালগ
        $coat = DB::table('products')->where('slug', 'rain-coat')->first();
        $this->assertSame(1350.0, (float) $coat->price);
        $this->assertSame(999.0, (float) $coat->sale_price);
        $this->assertSame(7, (int) $coat->stock); // ভ্যারিয়েন্টের স্টক যোগফল
        $this->assertTrue((bool) $coat->has_variants);
        $this->assertStringContainsString('Waterproof', $coat->description);
        $this->assertSame(['size' => 'XL', 'color' => 'Blue'], json_decode(DB::table('product_variants')->where('product_id', $coat->id)->orderBy('sort')->value('options'), true));
        $plate = DB::table('products')->where('slug', 'old-plate')->first();
        $this->assertSame(350.0, (float) $plate->price);
        $this->assertNull($plate->sku);
        $this->assertNotNull($plate->deleted_at);

        // কাস্টমার আর অর্ডার
        $rahim = DB::table('customers')->where('phone', '01711000001')->first();
        $this->assertSame(120, (int) $rahim->loyalty_points);
        $this->assertStringNotContainsString('Loyalty points', (string) $rahim->notes);
        $this->assertSame('1', (string) app(\App\Services\Settings\SettingsRepository::class)->get('general.points_taka_per_point'));
        $this->assertSame('50', (string) app(\App\Services\Settings\SettingsRepository::class)->get('general.points_min_convert'));
        $this->assertSame(1, (int) $rahim->delivered_orders);
        $this->assertSame(2068.0, (float) $rahim->total_spent);
        $this->assertTrue(DB::table('customers')->where('phone', '01811000002')->exists());

        $o1 = DB::table('orders')->where('order_no', 'EAB71036')->first();
        $this->assertSame('delivered', $o1->status);
        $this->assertSame('paid', $o1->payment_status);
        $this->assertSame('inside_dhaka', $o1->area_type);
        $this->assertSame(1998.0, (float) $o1->subtotal);
        $this->assertSame(2068.0, (float) $o1->total);
        $this->assertNotNull($o1->capi_sent_at); // পুরনো অর্ডারের Purchase আবার যাবে না
        $this->assertSame('2026-11-03 11:00:00', $o1->delivered_at);
        $this->assertSame(2, DB::table('order_status_histories')->where('order_id', $o1->id)->count());
        $this->assertSame((int) DB::table('product_variants')->where('product_id', $coat->id)->orderBy('sort')->value('id'),
            (int) DB::table('order_items')->where('order_id', $o1->id)->value('product_variant_id'));
        $o2 = DB::table('orders')->where('order_no', 'A522E07D')->first();
        $this->assertSame('cancelled', $o2->status);
        $this->assertTrue((bool) $o2->stock_released);

        $ship = DB::table('shipments')->where('order_id', $o1->id)->first();
        $this->assertSame('318499976', $ship->consignment_id);
        $this->assertSame('SFR1', $ship->tracking_code);
        $this->assertTrue((bool) $ship->is_final);
        $this->assertTrue((bool) $ship->cod_settled);
        $this->assertSame(1, DB::table('payments')->where('order_id', $o1->id)->where('status', 'completed')->count());

        // কনটেন্ট
        $this->assertSame(1, DB::table('reviews')->count());
        $this->assertSame(0, DB::table('banners')->count()); // ছবি ছাড়া স্লাইডার বাদ
        $this->assertSame(1, DB::table('pages')->where('slug', 'about')->count());
        $this->assertSame(1, DB::table('incomplete_orders')->count());
        $this->assertSame(1, DB::table('notification_logs')->where('template_key', 'order_confirmed')->count());

        // অ্যাডমিন: একই পাসওয়ার্ড
        $admin = User::where('email', 'owner@shop.test')->first();
        $this->assertTrue(Hash::check('secret-pass', $admin->password));
        $this->assertTrue($admin->isSuperAdmin());

        // সেটিংস আর API key (encrypted)
        $s = app(SettingsRepository::class);
        $s->flush();
        $this->assertSame('Old Shop', $s->get('general.site_name'));
        $this->assertSame('sf-key', $s->get('courier.steadfast.api_key'));
        $this->assertSame('gw-token', $s->get('sms.greenweb.token'));
        $this->assertTrue((bool) DB::table('settings')->where('key', 'courier.steadfast.api_key')->value('is_encrypted'));
        $this->assertStringNotContainsString('sf-key', (string) DB::table('settings')->where('key', 'courier.steadfast.api_key')->value('value'));
        $this->assertSame('greenweb', $s->get('sms.primary'));
        $this->assertSame(65.0, (float) DB::table('delivery_zones')->where('area_type', 'inside_dhaka')->value('charge'));
        // চার্জ বসলে জোন চালু (না হলে লাইভে চেকআউট বন্ধ থাকত); চার্জ না থাকা জোন বন্ধই থাকে
        $this->assertTrue((bool) DB::table('delivery_zones')->where('area_type', 'inside_dhaka')->value('is_active'));
        $this->assertFalse((bool) DB::table('delivery_zones')->where('area_type', 'outside_dhaka')->value('is_active'));
        $this->assertSame('#b21018', json_decode($s->get('theme.colors'), true)['brand']);
        $this->assertStringContainsString('{order_no}', DB::table('message_templates')->where('key', 'order_confirmed')->where('channel', 'sms')->value('body'));

        // কোনো SMS/CAPI/কুরিয়ার কল নয়
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_running_twice_does_not_duplicate(): void
    {
        $this->runImport();
        $counts = fn () => collect(['products', 'product_variants', 'customers', 'orders', 'order_items', 'order_status_histories', 'shipments', 'payments', 'reviews', 'pages', 'incomplete_orders', 'notification_logs', 'users'])
            ->mapWithKeys(fn ($t) => [$t => DB::table($t)->count()])->all();
        $first = $counts();
        // কাস্টমার পয়েন্ট রূপান্তর করে ফেলেছে — আবার চালালে পয়েন্ট ফেরত আসবে না
        DB::table('customers')->where('phone', '01711000001')->update(['loyalty_points' => 20]);

        // পুরনো সাইটে মাঝে নতুন অর্ডার এল আর একটার স্ট্যাটাস বদলাল
        DB::table(self::OLD_DB.'.orders')->insert(['id' => 'o3', 'name' => 'New', 'phone' => '01711000001', 'address' => 'X', 'total_price' => 70,
            'status' => 'pending', 'customer_id' => 'k1', 'delivery_charge' => 70, 'discount' => 0, 'delivery_location' => 'dhaka', 'short_code' => 'NEW00001', 'created_at' => now()]);
        DB::table(self::OLD_DB.'.orders')->where('id', 'o2')->update(['status' => 'confirmed']);

        $this->runImport();
        $second = $counts();

        $this->assertSame($first['orders'] + 1, $second['orders']);
        unset($first['orders'], $second['orders']);
        $this->assertSame($first, $second);
        $this->assertSame('confirmed', DB::table('orders')->where('order_no', 'A522E07D')->value('status'));
        $this->assertSame(20, (int) DB::table('customers')->where('phone', '01711000001')->value('loyalty_points'));
    }
}
