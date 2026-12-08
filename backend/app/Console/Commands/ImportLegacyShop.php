<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * পুরনো দোকানের ডেটা আনা — Node/Express + knex (UUID id) স্কিমার পুরনো সাইট থেকে।
 *
 *   LEGACY_DB_PASSWORD=... php artisan import:legacy-shop --database=old_db --username=old_user --uploads=/path/to/uploads
 *
 * - পুরনো DB শুধু পড়া হয়, কিছু বদলায় না।
 * - বারবার চালানো যায়: `legacy_imports` টেবিলে পুরনো id → নতুন id থাকে, তাই আগে আনা জিনিস আবার ঢোকে না
 *   (নতুন অর্ডার/কাস্টমার যোগ হয়, পুরনোগুলোর স্ট্যাটাস হালনাগাদ হয়)।
 * - সরাসরি DB-তে লেখে (মডেল ইভেন্ট নয়), তাই কোনো SMS, CAPI, ফ্রড চেক বা স্টক কমা চলে না।
 * - গোপন মান (API key) encrypted সেটিংসে যায়। পুরনো "enc:v1:" মান খুলতে LEGACY_SETTINGS_KEY env লাগে।
 * - কোনো দোকানের নাম/তথ্য কোডে নেই — সব পুরনো DB থেকে আসে।
 */
class ImportLegacyShop extends Command
{
    protected $signature = 'import:legacy-shop
        {--host=127.0.0.1 : Old database host}
        {--port=3306 : Old database port}
        {--database= : Old database name}
        {--username= : Old database user (password from env LEGACY_DB_PASSWORD)}
        {--uploads= : Old uploads folder (the folder that holds products/, categories/ ...)}
        {--no-settings : Do not import settings and API keys}
        {--no-images : Do not copy image files}';

    protected $description = 'Import products, customers, orders, couriers, pages and API settings from the old Node/knex shop database';

    private Connection $old;

    private array $map = [];

    private array $counts = [];

    private array $warnings = [];

    public function handle(SettingsRepository $settings): int
    {
        if (! $this->option('database') || ! $this->option('username')) {
            $this->error('Give --database and --username (password in env LEGACY_DB_PASSWORD).');

            return self::FAILURE;
        }

        Config::set('database.connections.legacy', [
            'driver' => 'mysql',
            'host' => $this->option('host'),
            'port' => $this->option('port'),
            'database' => $this->option('database'),
            'username' => $this->option('username'),
            'password' => (string) getenv('LEGACY_DB_PASSWORD'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'strict' => false,
        ]);
        $this->old = DB::connection('legacy');

        foreach (DB::table('legacy_imports')->get() as $row) {
            $this->map[$row->source][$row->legacy_id] = (int) $row->target_id;
        }

        $steps = [
            'categories', 'products', 'variants', 'customers', 'orders', 'shipments', 'payments',
            'reviews', 'banners', 'pages', 'abandonedCarts', 'smsLogs', 'admins',
        ];
        if (! $this->option('no-settings')) {
            $steps[] = 'settings';
        }

        foreach ($steps as $step) {
            DB::transaction(fn () => $this->{$step}());
            $this->line('✓ '.$step);
        }

        $this->recountCustomers();
        $settings->flush();

        $this->newLine();
        $this->table(['What', 'Count'], collect($this->counts)->map(fn ($n, $k) => [$k, $n])->values()->all());
        foreach (array_unique($this->warnings) as $w) {
            $this->warn('! '.$w);
        }

        return self::SUCCESS;
    }

    // ---------------------------------------------------------------- ক্যাটালগ

    private function categories(): void
    {
        $rows = $this->old->table('categories')->orderBy('position')->get();
        foreach ($rows as $c) {
            $data = [
                'name' => $this->tr($c->name),
                'slug' => $this->uniqueSlug('categories', $c->slug ?: $c->name, $this->target('categories', $c->id)),
                'image' => $this->copyImage($c->image_url, 'categories'),
                'sort' => (int) $c->position,
                'is_active' => true,
                'show_on_home' => true,
                'seo_title' => $c->meta_title ? $this->tr($c->meta_title) : null,
                'seo_description' => $c->meta_description ? $this->tr($c->meta_description) : null,
                'created_at' => $c->created_at,
                'updated_at' => now(),
            ];
            $this->upsert('categories', $c->id, $data);
        }
        foreach ($rows as $c) {
            if ($c->parent_id && ($parent = $this->target('categories', $c->parent_id))) {
                DB::table('categories')->where('id', $this->target('categories', $c->id))->update(['parent_id' => $parent]);
            }
        }
    }

    /** ক্যাটাগরি ছাড়া পুরনো প্রোডাক্টের জন্য একটা ঘর (নতুন সিস্টেমে ক্যাটাগরি লাগে) */
    private function fallbackCategory(): int
    {
        if ($id = $this->target('categories', '_uncategorized')) {
            return $id;
        }

        return $this->upsert('categories', '_uncategorized', [
            'name' => $this->tr('Others'), 'slug' => $this->uniqueSlug('categories', 'others', null),
            'sort' => 999, 'is_active' => false, 'show_on_home' => false, // শুধু পুরনো মুছে-রাখা প্রোডাক্টের ঘর 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function products(): void
    {
        // হোমপেজের সক্রিয় সেকশনে থাকা প্রোডাক্টগুলো "Featured" হবে
        $homepage = [];
        if ($this->old->getSchemaBuilder()->hasTable('homepage_section_products')) {
            $homepage = $this->old->table('homepage_section_products as p')
                ->join('homepage_sections as s', 's.id', '=', 'p.section_id')
                ->where('s.is_active', 1)->pluck('p.product_id')->flip()->all();
        }
        // ক্যাটাগরি ছাড়া প্রোডাক্ট: পুরনো হোমপেজে যে ক্যাটাগরির সেকশনে দেখাত, সেটাই
        $sectionCategory = [];
        if ($this->old->getSchemaBuilder()->hasTable('homepage_section_products')) {
            foreach ($this->old->table('homepage_section_products as p')
                ->join('homepage_sections as s', 's.id', '=', 'p.section_id')
                ->whereNotNull('s.category_id')->orderBy('s.position')->get(['p.product_id', 's.category_id']) as $r) {
                $sectionCategory[$r->product_id] ??= $r->category_id;
            }
        }

        foreach ($this->old->table('products')->orderBy('created_at')->get() as $p) {
            $price = (float) $p->price;
            if ($price <= 0 && (float) $p->discount_price > 0) {
                $price = (float) $p->discount_price; // পুরনো সাইটে দাম ০ রেখে শুধু ছাড়ের দাম দেয়া
            }
            $sale = $p->discount_price !== null && (float) $p->discount_price > 0 && (float) $p->discount_price < $price
                ? (float) $p->discount_price : null;

            $description = (string) $p->description;
            $benefits = json_decode((string) $p->benefits, true);
            if (is_array($benefits) && $benefits) {
                $description = trim(implode("\n", array_map('strval', $benefits))."\n\n".$description);
            }

            $existing = $this->target('products', $p->id);
            $id = $this->upsert('products', $p->id, [
                'category_id' => $this->target('categories', (string) $p->category_id)
                    ?? $this->target('categories', $sectionCategory[$p->id] ?? null)
                    ?? $this->fallbackCategory(),
                'name' => $this->tr($p->name),
                'slug' => $this->uniqueSlug('products', $p->slug ?: $p->name, $existing),
                'sku' => $this->uniqueValue('products', 'sku', $p->sku, $existing),
                'barcode' => $this->uniqueValue('products', 'barcode', $p->barcode, $existing),
                'short_description' => $p->short_description ? $this->tr($p->short_description) : null,
                'description' => $description !== '' ? $this->tr($this->toHtml($description)) : null,
                'price' => $price,
                'sale_price' => $sale,
                'stock' => max(0, (int) $p->stock_qty),
                'is_featured' => $p->is_featured || isset($homepage[$p->id]),
                'status' => $p->status === 'active' ? 'active' : 'draft',
                'sort' => (int) $p->position,
                'created_at' => $p->created_at,
                'updated_at' => $p->updated_at ?? $p->created_at,
                'deleted_at' => $p->deleted_at,
            ]);

            // ছবি: আগের ছবিগুলো মুছে নতুন করে (বারবার চালালেও একই থাকে)
            if (! $this->option('no-images') || ! $existing) {
                $images = json_decode((string) $p->images, true) ?: [];
                $paths = [];
                foreach ($images as $url) {
                    if (is_string($url) && ($path = $this->copyImage($url, 'products'))) {
                        $paths[] = $path;
                    }
                }
                if ($paths || ! $existing) {
                    DB::table('product_images')->where('product_id', $id)->delete();
                    foreach ($paths as $i => $path) {
                        DB::table('product_images')->insert([
                            'product_id' => $id, 'path' => $path, 'sort' => $i, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    $this->count('product images', count($paths));
                }
            }
        }
    }

    private function variants(): void
    {
        $byProduct = [];
        foreach ($this->old->table('product_variants')->orderBy('position')->get() as $v) {
            $productId = $this->target('products', $v->product_id);
            if (! $productId) {
                continue;
            }
            $options = array_filter([
                'size' => $this->clean($v->size),
                'color' => $this->clean($v->color),
                'weight' => $this->clean($v->weight),
            ], fn ($x) => $x !== null && $x !== '');
            $existing = $this->target('product_variants', $v->id);
            $this->upsert('product_variants', $v->id, [
                'product_id' => $productId,
                'sku' => $this->uniqueValue('product_variants', 'sku', $v->sku, $existing),
                'options' => json_encode($options ?: ['option' => 'Default'], JSON_UNESCAPED_UNICODE),
                'price' => $v->price !== null ? (float) $v->price : null,
                'stock' => max(0, (int) $v->stock_qty),
                'sort' => (int) $v->position,
                'created_at' => $v->created_at,
                'updated_at' => $v->updated_at ?? $v->created_at,
            ]);
            $byProduct[$productId] = ($byProduct[$productId] ?? 0) + max(0, (int) $v->stock_qty);
        }
        foreach ($byProduct as $productId => $stock) {
            DB::table('products')->where('id', $productId)->update(['has_variants' => true, 'stock' => $stock]);
        }
    }

    // ---------------------------------------------------------------- কাস্টমার আর অর্ডার

    private function customers(): void
    {
        $points = $this->old->getSchemaBuilder()->hasTable('customer_points')
            ? $this->old->table('customer_points')->pluck('points', 'customer_id')->all() : [];

        foreach ($this->old->table('customers')->orderBy('created_at')->get() as $c) {
            $phone = $this->phone($c->phone);
            if (! $phone) {
                $this->warnings[] = "Customer without a valid phone skipped: {$c->name}";

                continue;
            }
            $notes = array_filter([
                $this->clean($c->notes),
                $c->address ? 'Address (old site): '.trim($c->address.', '.($c->sub_city ?? '').', '.($c->city ?? ''), ', ') : null,
            ]);
            $data = [
                'name' => Str::limit(trim((string) $c->name) ?: $phone, 120, ''),
                'phone' => $phone,
                'is_blocked' => (bool) $c->is_fraud,
                'block_reason' => $c->is_fraud ? 'Marked as fraud on the old site' : null,
                'notes' => $notes ? implode("\n", $notes) : null,
                'created_at' => $c->created_at,
                'updated_at' => $c->updated_at ?? $c->created_at,
            ];
            // একই ফোনে আগে থেকে কাস্টমার থাকলে সেটাই
            if (! $this->target('customers', $c->id) && ($found = DB::table('customers')->where('phone', $phone)->value('id'))) {
                $this->remember('customers', $c->id, $found);
            }
            $id = $this->upsert('customers', $c->id, $data);
            // পয়েন্ট একবারই আনা হয় (পরে কাস্টমার ওয়ালেটে রূপান্তর করলে আবার চালালেও ফেরত আসে না)
            if (! empty($points[$c->id]) && ! $this->target('customer_points', $c->id)) {
                DB::table('customers')->where('id', $id)->increment('loyalty_points', max(0, (int) $points[$c->id]));
                $this->remember('customer_points', $c->id, $id);
            }
        }
    }

    private function customerFor(object $o): int
    {
        if ($o->customer_id && ($id = $this->target('customers', $o->customer_id))) {
            return $id;
        }
        $phone = $this->phone($o->phone) ?? Str::limit(preg_replace('/\D/', '', (string) $o->phone), 15, '');
        if ($id = DB::table('customers')->where('phone', $phone)->value('id')) {
            return (int) $id;
        }
        $this->count('customers');

        return (int) DB::table('customers')->insertGetId([
            'name' => Str::limit(trim((string) $o->name) ?: $phone, 120, ''), 'phone' => $phone,
            'created_at' => $o->created_at, 'updated_at' => $o->created_at,
        ]);
    }

    private function orders(): void
    {
        $zones = DB::table('delivery_zones')->pluck('id', 'area_type')->all();
        $history = $this->old->table('order_status_history')->orderBy('created_at')->get()->groupBy('order_id');
        $items = $this->old->table('order_items')->orderBy('created_at')->get()->groupBy('order_id');
        $paid = $this->old->getSchemaBuilder()->hasTable('transactions')
            ? $this->old->table('transactions')->where('status', 'paid')->pluck('order_id')->flip()->all() : [];

        foreach ($this->old->table('orders')->orderBy('created_at')->get() as $o) {
            $status = isset(Order::STATUSES[$o->status]) ? $o->status : Order::PENDING;
            if (! isset(Order::STATUSES[$o->status])) {
                $this->warnings[] = "Order {$o->short_code}: unknown status '{$o->status}' set to pending";
            }
            $area = $o->delivery_location === 'dhaka' ? 'inside_dhaka' : 'outside_dhaka';

            $lines = $items[$o->id] ?? collect();
            if ($lines->isEmpty() && $o->product_name) {
                // পুরনো এক-প্রোডাক্টের অর্ডার (order_items আসার আগের)
                $lines = collect([(object) [
                    'id' => $o->id.'-line', 'product_id' => $o->product_id, 'product_name' => $o->product_name,
                    'variant_id' => $o->variant_id, 'variant_label' => $o->variant_label, 'quantity' => $o->quantity,
                    'unit_price' => $o->unit_price ?? (((float) $o->total_price - (float) $o->delivery_charge + (float) $o->discount) / max(1, (int) $o->quantity)),
                    'line_total' => (float) $o->total_price - (float) $o->delivery_charge + (float) $o->discount,
                ]]);
            }
            $subtotal = round($lines->sum(fn ($l) => (float) $l->line_total), 2);

            // স্ট্যাটাস বদলের সময়গুলো হিস্ট্রি থেকে
            $times = [];
            foreach ($history[$o->id] ?? [] as $h) {
                $times[$h->status] ??= $h->created_at;
            }

            $isPaid = isset($paid[$o->id]) || $status === Order::DELIVERED;
            $code = Str::limit(strtoupper((string) ($o->short_code ?: substr(str_replace('-', '', $o->id), 0, 8))), 20, '');

            $existing = $this->target('orders', $o->id);
            $orderId = $this->upsert('orders', $o->id, [
                'order_no' => $this->uniqueValue('orders', 'order_no', $code, $existing),
                'customer_id' => $this->customerFor($o),
                'source' => Order::SOURCE_WEBSITE,
                'name' => Str::limit(trim((string) $o->name) ?: '-', 120, ''),
                'phone' => $this->phone($o->phone) ?? Str::limit((string) $o->phone, 15, ''),
                'address' => (string) $o->address,
                'delivery_zone_id' => $zones[$area] ?? null,
                'area_type' => $area,
                'subtotal' => $subtotal,
                'delivery_charge' => (float) $o->delivery_charge,
                'discount' => (float) $o->discount,
                'total' => (float) $o->total_price,
                'advance_paid' => 0,
                'cod_amount' => (float) ($o->due_amount ?? $o->total_price),
                'payment_method' => 'cod',
                'payment_status' => $isPaid ? 'paid' : 'unpaid',
                'status' => $status,
                'stock_released' => in_array($status, Order::STOCK_RELEASING, true),
                'coupon_code' => $o->coupon_code,
                'admin_note' => trim(implode("\n", array_filter([
                    $this->clean($o->admin_notes),
                    (float) $o->refunded_amount > 0 ? 'Refunded on old site: '.$o->refunded_amount : null,
                    $o->trx_id ? 'Trx ID: '.$o->trx_id : null,
                ]))) ?: null,
                'ip' => Str::limit((string) ($o->client_ip ?: $o->ip_address), 45, '') ?: null,
                'user_agent' => $o->client_user_agent ? Str::limit($o->client_user_agent, 255, '') : null,
                'fbp' => $o->fbp, 'fbc' => $o->fbc,
                // পুরনো অর্ডারের জন্য Facebook-এ আবার Purchase পাঠানো যাবে না
                'capi_sent_at' => $o->created_at,
                'confirmed_at' => $times['confirmed'] ?? null,
                'shipped_at' => $times['shipped'] ?? null,
                'delivered_at' => $times['delivered'] ?? null,
                'cancelled_at' => $times['cancelled'] ?? null,
                'created_at' => $o->created_at,
                'updated_at' => collect($times)->max() ?? $o->created_at,
            ]);

            // আইটেম: প্রতিবার নতুন করে
            DB::table('order_items')->where('order_id', $orderId)->delete();
            foreach ($lines as $l) {
                DB::table('order_items')->insert([
                    'order_id' => $orderId,
                    'product_id' => $l->product_id ? $this->target('products', $l->product_id) : null,
                    'product_variant_id' => $l->variant_id ? $this->target('product_variants', $l->variant_id) : null,
                    'product_name' => Str::limit((string) $l->product_name ?: 'Product', 255, ''),
                    'variant_label' => $l->variant_label ? Str::limit($l->variant_label, 255, '') : null,
                    'unit_price' => (float) $l->unit_price,
                    'qty' => max(1, (int) $l->quantity),
                    'line_total' => (float) $l->line_total,
                    'created_at' => $o->created_at, 'updated_at' => $o->created_at,
                ]);
                $this->count('order items');
            }

            // স্ট্যাটাস হিস্ট্রি
            DB::table('order_status_histories')->where('order_id', $orderId)->delete();
            $from = null;
            foreach ($history[$o->id] ?? [] as $h) {
                DB::table('order_status_histories')->insert([
                    'order_id' => $orderId, 'from_status' => $from, 'to_status' => Str::limit((string) $h->status, 30, ''),
                    'note' => $h->note, 'source' => 'system', 'created_at' => $h->created_at,
                ]);
                $from = $h->status;
                $this->count('status history');
            }
        }
    }

    private function shipments(): void
    {
        $tracking = $this->old->getSchemaBuilder()->hasTable('courier_tracking')
            ? $this->old->table('courier_tracking')->get()->keyBy('order_id') : collect();
        // একই অর্ডারে একাধিক পার্সেল (আবার পাঠানো) থাকতে পারে — সবগুলো আসে
        $rows = $this->old->table('shipments')->orderBy('created_at')->get();
        $hasShipment = $rows->pluck('order_id')->flip();

        // শিপমেন্ট টেবিলে না থাকা কিন্তু অর্ডারে ট্র্যাকিং থাকা
        foreach ($this->old->table('orders')->whereNotNull('tracking_id')->where('tracking_id', '!=', '')->get() as $o) {
            if (! $hasShipment->has($o->id)) {
                $rows[] = (object) ['id' => 'order-'.$o->id, 'order_id' => $o->id, 'courier' => $o->courier,
                    'tracking_id' => $o->tracking_id, 'raw_response' => null, 'created_at' => $o->created_at, 'updated_at' => $o->created_at];
            }
        }

        foreach ($rows as $s) {
            $orderId = $this->target('orders', $s->order_id);
            if (! $orderId) {
                continue;
            }
            $order = DB::table('orders')->where('id', $orderId)->first();
            $raw = json_decode((string) $s->raw_response, true) ?: [];
            $t = $tracking[$s->order_id] ?? null;
            $courier = in_array($s->courier, ['pathao', 'steadfast'], true) ? $s->courier : 'manual';

            $consignment = (string) ($raw['consignment']['consignment_id'] ?? $raw['data']['consignment_id'] ?? $s->tracking_id);
            $code = (string) ($raw['consignment']['tracking_code'] ?? $raw['data']['consignment_id'] ?? $s->tracking_id);
            $url = $raw['consignment']['tracking_link'] ?? null;
            $courierStatus = $t->courier_status ?? $s->status ?? null;
            $final = in_array($order->status, [Order::DELIVERED, Order::CANCELLED, Order::RETURNED, Order::PARTIAL_DELIVERED], true);

            $this->upsert('shipments', $s->id, [
                'order_id' => $orderId,
                'courier' => $courier,
                'courier_name' => $courier === 'manual' ? ($s->courier ?: null) : null,
                'consignment_id' => $consignment ?: null,
                'tracking_code' => $code ?: null,
                'tracking_url' => $url,
                'cod_amount' => $order->cod_amount,
                'delivery_fee' => isset($raw['data']['delivery_fee']) ? (float) $raw['data']['delivery_fee'] : null,
                'courier_status' => $courierStatus ? Str::limit(Str::headline((string) $courierStatus), 50, '') : null,
                'is_final' => $final,
                'sent_at' => $s->created_at,
                'last_synced_at' => $t->updated_at ?? $s->updated_at,
                'cod_settled' => ($t->payment_status ?? null) === 'paid',
                'created_at' => $s->created_at,
                'updated_at' => $s->updated_at ?? $s->created_at,
            ]);
        }
    }

    private function payments(): void
    {
        if (! $this->old->getSchemaBuilder()->hasTable('transactions')) {
            return;
        }
        foreach ($this->old->table('transactions')->where('status', 'paid')->get() as $t) {
            $orderId = $this->target('orders', (string) $t->order_id);
            if (! $orderId) {
                continue;
            }
            $this->upsert('payments', $t->id, [
                'order_id' => $orderId, 'method' => 'cod', 'purpose' => 'full', 'amount' => (float) $t->amount,
                'status' => 'completed', 'created_at' => $t->created_at, 'updated_at' => $t->created_at,
            ]);
        }
    }

    // ---------------------------------------------------------------- কনটেন্ট

    private function reviews(): void
    {
        foreach ($this->old->table('reviews')->get() as $r) {
            $productId = $this->target('products', (string) $r->product_id);
            if (! $productId) {
                continue;
            }
            $this->upsert('reviews', $r->id, [
                'product_id' => $productId, 'name' => Str::limit((string) $r->reviewer_name ?: 'Customer', 120, ''),
                'rating' => max(1, min(5, (int) $r->rating)), 'comment' => (string) $r->comment,
                'status' => $r->is_approved ? 'approved' : 'pending', 'created_at' => $r->created_at, 'updated_at' => $r->created_at,
            ]);
        }
    }

    private function banners(): void
    {
        foreach ($this->old->table('hero_sliders')->orderBy('position')->get() as $b) {
            $image = $this->copyImage($b->image, 'banners');
            if (! $image) {
                $this->warnings[] = "Slider '{$b->title}' has no image on the old site and was skipped";

                continue;
            }
            $this->upsert('banners', $b->id, [
                // পুরনো সাইটে স্লাইডারে শুধু ছবি দেখাত (লেখা ছবির ভেতরেই) → শিরোনাম ছাড়া = শুধু ছবি
                'position' => 'hero',
                'kicker' => null,
                'title' => $this->tr(''),
                'subtitle' => null,
                'button_text' => null,
                'badge_text' => null,
                'link' => $b->button_link,
                'image' => $image,
                'sort' => (int) $b->position,
                'is_active' => (bool) $b->is_active,
                'created_at' => $b->created_at, 'updated_at' => $b->updated_at ?? $b->created_at,
            ]);
        }
    }

    private function pages(): void
    {
        foreach ($this->old->table('pages')->orderBy('position')->get() as $p) {
            $existing = $this->target('pages', $p->id) ?? DB::table('pages')->where('slug', $p->slug)->value('id');
            if ($existing) {
                $this->remember('pages', $p->id, (int) $existing);
            }
            $this->upsert('pages', $p->id, [
                'title' => $this->tr($p->title),
                'slug' => $this->uniqueSlug('pages', $p->slug ?: $p->title, $existing ? (int) $existing : null),
                'content' => $this->tr($this->toHtml((string) $p->content)),
                'is_active' => (bool) $p->is_active,
                'created_at' => $p->created_at, 'updated_at' => $p->updated_at ?? $p->created_at,
            ]);
        }
    }

    private function abandonedCarts(): void
    {
        foreach ($this->old->table('abandoned_carts')->orderBy('created_at')->get() as $a) {
            $phone = $this->phone($a->phone);
            if (! $phone) {
                continue;
            }
            $this->upsert('incomplete_orders', $a->id, [
                'phone' => $phone, 'name' => $a->name, 'address' => $a->address,
                'cart' => json_encode([[
                    'product_id' => $a->product_id ? $this->target('products', $a->product_id) : null,
                    'name' => $a->product_name, 'qty' => (int) $a->quantity ?: 1,
                ]], JSON_UNESCAPED_UNICODE),
                'source' => 'website',
                'status' => $a->recovered ? 'converted' : 'new',
                'created_at' => $a->created_at, 'updated_at' => $a->created_at,
            ]);
        }
    }

    private function smsLogs(): void
    {
        $keys = ['order_received' => 'order_placed', 'confirmed' => 'order_confirmed', 'shipped' => 'order_shipped', 'delivered' => 'order_delivered'];
        foreach ($this->old->table('sms_logs')->orderBy('created_at')->get() as $l) {
            $phone = $this->phone($l->phone);
            if (! $phone) {
                continue;
            }
            $this->upsert('notification_logs', $l->id, [
                'order_id' => $l->order_id ? $this->target('orders', $l->order_id) : null,
                'phone' => $phone, 'channel' => 'sms', 'provider' => 'greenweb',
                'template_key' => $keys[$l->type] ?? Str::limit((string) $l->type, 40, ''),
                'message' => $l->message, 'status' => $l->status === 'sent' ? 'sent' : 'failed',
                'error' => $l->status === 'sent' ? null : Str::limit((string) $l->response, 250, ''),
                'created_at' => $l->created_at, 'updated_at' => $l->created_at,
            ]);
        }
    }

    /** পুরনো অ্যাডমিন: একই ইমেইল আর পাসওয়ার্ডে লগইন (bcrypt hash যেমন আছে) */
    private function admins(): void
    {
        foreach ($this->old->table('users')->get() as $u) {
            $email = Str::lower(trim((string) $u->email));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || ! str_starts_with((string) $u->password_hash, '$2')) {
                $this->warnings[] = "Admin {$email} skipped (no usable password)";

                continue;
            }
            // bcryptjs-এর $2a$/$2b$ আর PHP-র $2y$ একই অ্যালগরিদম; Laravel $2y$ চেনে
            $hash = preg_replace('/^\$2[ab]\$/', '\$2y\$', (string) $u->password_hash);
            $existing = DB::table('users')->where('email', $email)->value('id');
            if ($existing) {
                $this->remember('users', $u->id, (int) $existing);
            }
            $id = $this->upsert('users', $u->id, [
                'name' => Str::headline(Str::before($email, '@')),
                'email' => $email,
                'password' => $hash,
                'type' => User::TYPE_ADMIN,
                'is_active' => true,
                'email_verified_at' => now(),
                'created_at' => $u->created_at, 'updated_at' => now(),
            ]);
            // পুরনো সাইটের users টেবিলে শুধু দোকানের অ্যাডমিনরা থাকেন → Super admin (আগে রোল থাকলে বদলায় না)
            $user = User::find($id);
            if (! $user->roles()->exists()) {
                $user->syncRoles([User::ROLE_SUPER_ADMIN]);
            }
        }
    }

    // ---------------------------------------------------------------- সেটিংস আর API

    private function settings(): void
    {
        $settings = app(SettingsRepository::class);
        $old = $this->old->table('settings')->pluck('value', 'key')->map(fn ($v) => $this->decrypt((string) $v))->all();
        $v = fn (string $k) => isset($old[$k]) && trim((string) $old[$k]) !== '' ? trim((string) $old[$k]) : null;

        $plain = array_filter([
            'general.site_name' => $v('site_name') ?? $v('store_name'),
            'general.phone' => $v('phone_number') ?? $v('support_phone') ?? $v('admin_phone'),
            'general.email' => $v('email'),
            'general.address_en' => $v('address'),
            'general.facebook_url' => $v('facebook_url'),
            'general.instagram_url' => $v('instagram_url'),
            'general.youtube_url' => $v('youtube_url'),
            'general.tiktok_url' => $v('tiktok_url'),
            'courier.default' => in_array($v('default_courier'), ['pathao', 'steadfast'], true) ? $v('default_courier') : null,
            'courier.pathao.store_id' => $v('pathao_store_id'),
            'marketing.pixel_id' => $v('meta_tracking_enabled') !== 'false' ? $v('meta_pixel_id') : null,
            'marketing.capi_test_code' => $v('meta_test_event_code'),
            'marketing.ga4_id' => $v('ga4_measurement_id'),
            'sms.primary' => $v('greenweb_sms_token') ? 'greenweb' : null,
            // লয়্যালটি: পুরনো সাইটের রিডিম রেট আর সর্বনিম্ন পয়েন্ট
            'general.points_taka_per_point' => $v('loyalty_enabled') !== 'false' ? $v('loyalty_taka_per_point') : null,
            'general.points_min_convert' => $v('loyalty_min_redeem_points'),
        ], fn ($x) => $x !== null);

        $secret = array_filter([
            'sms.greenweb.token' => $v('greenweb_sms_token'),
            'courier.steadfast.api_key' => $v('steadfast_api_key'),
            'courier.steadfast.secret_key' => $v('steadfast_secret_key'),
            'courier.pathao.client_id' => $v('pathao_client_id'),
            'courier.pathao.client_secret' => $v('pathao_client_secret'),
            'courier.pathao.username' => $v('pathao_username'),
            'courier.pathao.password' => $v('pathao_password'),
            'marketing.capi_token' => $v('meta_tracking_enabled') !== 'false' ? $v('meta_access_token') : null,
            // পুরনো সাইটের BDCourier ফ্রড-চেক key (server .env থেকে, শুধু রেখে দেয়া)
            'fraud.bdcourier.api_key' => getenv('LEGACY_BDCOURIER_KEY') ?: null,
        ], fn ($x) => $x !== null);

        foreach ($plain as $k => $val) {
            $settings->set($k, $val);
        }
        foreach ($secret as $k => $val) {
            $settings->set($k, $val, encrypted: true);
        }
        if ($v('pathao_username')) {
            $settings->set('courier.pathao.mode', 'live');
        }
        $this->counts['settings'] = count($plain) + count($secret);
        $this->counts['API keys (encrypted)'] = count($secret);

        // লোগো আর favicon
        foreach (['brand.logo' => 'logo_url', 'brand.favicon' => 'favicon_url'] as $key => $oldKey) {
            if ($path = $this->copyImage($v($oldKey), 'branding')) {
                $settings->set($key, $path);
            }
        }

        // ডেলিভারি চার্জ — পুরনো সাইটে এই চার্জে অর্ডার চলছিল, তাই চার্জ বসলে জোনও চালু
        // (নতুন ইনস্টলে জোন বন্ধ থাকে; চালু না করলে চেকআউট বন্ধ থাকত — 2026-12-09)
        foreach (['inside_dhaka' => 'delivery_charge_dhaka', 'outside_dhaka' => 'delivery_charge_outside'] as $area => $oldKey) {
            if (is_numeric($v($oldKey)) && (float) $v($oldKey) > 0) {
                DB::table('delivery_zones')->where('area_type', $area)
                    ->update(['charge' => (float) $v($oldKey), 'is_active' => true, 'updated_at' => now()]);
            }
        }

        // মূল রং (পুরনো সাইট HSL "357 84% 38%")
        if ($v('theme_primary') && ($hex = $this->hslToHex($v('theme_primary')))) {
            $colors = json_decode((string) $settings->get('theme.colors', '{}'), true) ?: [];
            $colors['brand'] = $hex;
            $settings->set('theme.colors', json_encode($colors));
        }

        // SMS টেমপ্লেট: পুরনো লেখা, নতুন placeholder
        $templates = ['order_received' => 'order_placed', 'confirmed' => 'order_confirmed', 'shipped' => 'order_shipped', 'delivered' => 'order_delivered'];
        $placeholders = ['{order_id}' => '{order_no}', '{amount}' => '{total}', '{tracking_link}' => '{track_url}'];
        foreach ($this->old->table('sms_templates')->get() as $t) {
            if (! isset($templates[$t->type])) {
                continue;
            }
            $body = strtr((string) $t->template_text, $placeholders);
            $n = DB::table('message_templates')->where('key', $templates[$t->type])->where('channel', 'sms')
                ->update(['body' => $body, 'is_active' => (bool) $t->is_active, 'updated_at' => now()]);
            $this->count('sms templates', $n ? 1 : 0);
        }
    }

    // ---------------------------------------------------------------- সাহায্যকারী

    private function target(string $source, ?string $legacyId): ?int
    {
        return $legacyId !== null ? ($this->map[$source][$legacyId] ?? null) : null;
    }

    private function remember(string $source, string $legacyId, int $id): void
    {
        DB::table('legacy_imports')->updateOrInsert(
            ['source' => $source, 'legacy_id' => $legacyId],
            ['target_id' => $id, 'updated_at' => now(), 'created_at' => now()],
        );
        $this->map[$source][$legacyId] = $id;
    }

    /** আগে আনা হলে হালনাগাদ, না হলে নতুন — নতুন id ফেরত দেয় */
    private function upsert(string $table, string $legacyId, array $data): int
    {
        $id = $this->target($table, $legacyId);
        if ($id && DB::table($table)->where('id', $id)->exists()) {
            DB::table($table)->where('id', $id)->update($data);
        } else {
            $id = (int) DB::table($table)->insertGetId($data);
            $this->remember($table, $legacyId, $id);
        }
        $this->count($table);

        return $id;
    }

    private function count(string $what, int $n = 1): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + $n;
    }

    private function tr(?string $text): string
    {
        return json_encode(['en' => (string) $text], JSON_UNESCAPED_UNICODE);
    }

    private function clean(?string $s): ?string
    {
        $s = trim((string) $s, " \t\n\r\0\x0B.");

        return $s === '' ? null : $s;
    }

    /** সাধারণ লেখা হলে লাইন ভাঙা রেখে HTML; আগে থেকেই HTML হলে যেমন আছে */
    private function toHtml(string $text): string
    {
        if ($text === '' || preg_match('/<(p|div|br|ul|h\d|img|span|strong)\b/i', $text)) {
            return $text;
        }

        return collect(preg_split("/\n\s*\n/", str_replace("\r", '', $text)))
            ->map(fn ($p) => '<p>'.nl2br(e(trim($p)), false).'</p>')->implode('');
    }

    private function phone(?string $raw): ?string
    {
        $d = preg_replace('/\D/', '', (string) $raw);
        if (str_starts_with($d, '880')) {
            $d = substr($d, 2);
        }

        return preg_match('/^01\d{9}$/', $d) ? $d : null;
    }

    private function uniqueSlug(string $table, string $base, ?int $ignoreId): string
    {
        $slug = Str::limit(Str::slug($base) ?: Str::lower(Str::random(8)), 180, '');
        $try = $slug;
        for ($i = 2; DB::table($table)->where('slug', $try)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists(); $i++) {
            $try = $slug.'-'.$i;
        }

        return $try;
    }

    private function uniqueValue(string $table, string $column, ?string $value, ?int $ignoreId): ?string
    {
        $value = trim((string) $value);
        if ($value === '' || mb_strlen($value) > 64) { // লম্বা হলে (যেমন নামটাই SKU) বাদ
            return null;
        }
        $clash = DB::table($table)->where($column, $value)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();

        return $clash ? null : $value;
    }

    /** পুরনো "/uploads/x/y.jpg" ফাইল public ডিস্কে imported/x/y.jpg-এ কপি; ফেরত দেয় নতুন path */
    private function copyImage(?string $url, string $kind): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }
        if (! str_starts_with($url, '/uploads/')) {
            $this->warnings[] = "Image not on the old server, not copied: {$url}";

            return null;
        }
        $relative = ltrim(Str::after($url, '/uploads/'), '/');
        if (str_contains($relative, '..')) {
            return null;
        }
        $target = 'imported/'.$relative;
        if (Storage::disk('public')->exists($target)) {
            return $target;
        }
        if ($this->option('no-images')) {
            return null;
        }
        $source = rtrim((string) $this->option('uploads'), '/\\').'/'.$relative;
        if (! $this->option('uploads') || ! is_file($source)) {
            $this->warnings[] = "Image file missing on the old server ({$kind}): {$url}";

            return null;
        }
        Storage::disk('public')->put($target, file_get_contents($source));
        $this->count('image files copied');

        return $target;
    }

    /** পুরনো সাইটের AES-256-GCM ("enc:v1:"), key = sha256(LEGACY_SETTINGS_KEY) */
    private function decrypt(string $stored): string
    {
        if (! str_starts_with($stored, 'enc:v1:')) {
            return $stored;
        }
        $key = (string) getenv('LEGACY_SETTINGS_KEY');
        if ($key === '') {
            $this->warnings[] = 'Some old settings are encrypted; set LEGACY_SETTINGS_KEY to bring them over';

            return '';
        }
        $buf = base64_decode(substr($stored, 7), true) ?: '';
        $plain = openssl_decrypt(substr($buf, 28), 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, substr($buf, 0, 12), substr($buf, 12, 16));
        if ($plain === false) {
            $this->warnings[] = 'An encrypted old setting could not be opened (wrong LEGACY_SETTINGS_KEY?)';

            return '';
        }

        return $plain;
    }

    private function hslToHex(string $hsl): ?string
    {
        if (! preg_match('/^\s*([\d.]+)\s+([\d.]+)%\s+([\d.]+)%\s*$/', $hsl, $m)) {
            return null;
        }
        [$h, $s, $l] = [(float) $m[1] / 360, (float) $m[2] / 100, (float) $m[3] / 100];
        $f = function ($n) use ($h, $s, $l) {
            $k = fmod($n + $h * 12, 12);
            $a = $s * min($l, 1 - $l);

            return (int) round(255 * ($l - $a * max(-1, min($k - 3, 9 - $k, 1))));
        };

        return sprintf('#%02x%02x%02x', $f(0), $f(8), $f(4));
    }

    /** কাস্টমারের মোট অর্ডার, ডেলিভারি, বাতিল আর মোট কেনা আবার হিসাব */
    private function recountCustomers(): void
    {
        DB::statement("UPDATE customers c SET
            total_orders = (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.deleted_at IS NULL),
            delivered_orders = (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status = 'delivered' AND o.deleted_at IS NULL),
            returned_orders = (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status = 'returned' AND o.deleted_at IS NULL),
            cancelled_orders = (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id AND o.status = 'cancelled' AND o.deleted_at IS NULL),
            total_spent = (SELECT COALESCE(SUM(o.total), 0) FROM orders o WHERE o.customer_id = c.id AND o.status = 'delivered' AND o.deleted_at IS NULL)");
    }
}
