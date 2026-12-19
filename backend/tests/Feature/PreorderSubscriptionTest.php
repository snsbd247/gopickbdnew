<?php

namespace Tests\Feature;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\SubscriptionResource;
use App\Filament\Resources\SubscriptionResource\Pages\ListSubscriptions;
use App\Models\DeliveryZone;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Order\OrderService;
use App\Services\Order\PriceCalculator;
use App\Services\Subscription\Subscriptions;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Pre-order & subscription (মডিউল preorder, মালিক 2026-12-20 "নেক্সট") */
class PreorderSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private DeliveryZone $zone;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->zone = DeliveryZone::create(['name' => ['en' => 'Inside Dhaka'], 'area_type' => 'inside_dhaka', 'charge' => 70, 'is_active' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function payload(Product $p, int $qty = 1): array
    {
        return ['name' => 'Rina', 'phone' => '01712345678', 'address' => 'House 1, Road 2, Dhanmondi', 'delivery_zone_id' => $this->zone->id,
            'payment_method' => 'cod', 'items' => [['product_id' => $p->id, 'qty' => $qty]]];
    }

    public function test_preorder_product_can_be_ordered_without_stock_only_when_module_is_on(): void
    {
        $p = Product::factory()->create(['price' => 900, 'sale_price' => null, 'stock' => 0, 'preorder' => true, 'preorder_ships_on' => now()->addDays(10)->toDateString()]);

        // মডিউল বন্ধ: আগের মতো "স্টক নেই"
        $this->postJson('/api/checkout', $this->payload($p, 2))->assertUnprocessable()->assertJsonValidationErrors('items.0');
        $this->getJson('/api/products/'.$p->slug)->assertOk()->assertJsonPath('data.preorder', null);

        Modules::save(['preorder' => true]);
        $this->getJson('/api/products/'.$p->slug)->assertOk()->assertJsonPath('data.in_stock', false)
            ->assertJsonPath('data.preorder.ships_on', now()->addDays(10)->toDateString());
        $q = app(PriceCalculator::class)->quote([['product_id' => $p->id, 'qty' => 2]], $this->zone->id);
        $this->assertSame([], $q['errors']);
        $this->assertTrue($q['preorder']);
        $this->assertTrue($q['lines'][0]['available']);
        $this->assertTrue($q['require_advance']); // ডিফল্ট: pre-order-এ ডেলিভারি চার্জ অগ্রিম

        $no = $this->postJson('/api/checkout', $this->payload($p, 2))->assertCreated()->json('order_no');
        $o = Order::where('order_no', $no)->sole();
        $this->assertTrue($o->is_preorder);
        $this->assertSame(-2.0, (float) $p->fresh()->stock); // ঋণাত্মক = কত পিস আনতে হবে
        $this->assertStringContainsString('(pre-order)', $o->histories()->first()->note);

        // pre-order নয় এমন পণ্য: আগের মতোই আটকায়
        $plain = Product::factory()->create(['stock' => 0]);
        $this->postJson('/api/checkout', $this->payload($plain))->assertUnprocessable();

        // অ্যাডমিন: তালিকায় চিহ্ন + ফিল্টার, অর্ডার পাতায় নোটিশ
        $this->actingAs($this->mgr)->get(OrderResource::getUrl().'?status=preorders')->assertOk()->assertSee(['Pre-order', $no], false);
        $this->actingAs($this->mgr)->get(OrderResource::getUrl('view', ['record' => $o]))->assertOk()
            ->assertSee(['Pre-order.', 'expected to ship around '.now()->addDays(10)->format('M j, Y')], false);
    }

    public function test_customer_subscribes_from_an_order_and_daily_run_places_orders(): void
    {
        Modules::save(['preorder' => true]);
        $me = User::factory()->create(['phone' => '01712345678', 'phone_verified_at' => now()]);
        $p = Product::factory()->create(['price' => 500, 'sale_price' => null, 'stock' => 20]);
        $first = app(OrderService::class)->place($this->payload($p, 2), Order::SOURCE_WEBSITE, ['user_id' => $me->id]);

        $this->actingAs($me, 'sanctum')->getJson('/api/me/orders/'.$first->order_no)->assertOk()->assertJsonPath('data.can_subscribe', true);
        $this->actingAs($me, 'sanctum')->postJson('/api/me/orders/'.$first->order_no.'/subscribe', ['every' => 'week'])->assertCreated()
            ->assertJsonPath('data.every', 'week')->assertJsonPath('data.next_on', today()->addWeek()->toDateString());
        $this->actingAs($me, 'sanctum')->postJson('/api/me/orders/'.$first->order_no.'/subscribe', ['every' => 'month'])
            ->assertUnprocessable()->assertJsonPath('errors.every.0', 'This order already has a subscription.');
        $this->actingAs($me, 'sanctum')->getJson('/api/me/orders/'.$first->order_no)->assertJsonPath('data.can_subscribe', false);
        $s = Subscription::sole();

        // অন্য কেউ ছুঁতে পারে না
        $other = User::factory()->create();
        $this->actingAs($other, 'sanctum')->postJson('/api/me/subscriptions/'.$s->id, ['action' => 'pause'])->assertNotFound();

        // তারিখের আগে কিছু হয় না
        $this->assertSame([0, 0], app(Subscriptions::class)->runDue());

        // তারিখে: নতুন অর্ডার (এখনকার দাম), পরের তারিখ এক সপ্তাহ পরে
        $p->update(['price' => 550]);
        $this->travelTo(today()->addWeek()->setTime(7, 0));
        $this->artisan('subscriptions:run')->expectsOutputToContain('Placed: 1')->assertSuccessful();
        $o = Order::where('subscription_id', $s->id)->sole();
        $this->assertSame(Order::SOURCE_SUBSCRIPTION, $o->source);
        $this->assertSame(Order::PENDING, $o->status);
        $this->assertSame($me->id, $o->user_id);
        $this->assertEquals(1100, $o->subtotal);
        $s->refresh();
        $this->assertSame(1, $s->orders_count);
        $this->assertSame($o->id, $s->last_order_id);
        $this->assertSame(today()->addWeek()->toDateString(), $s->next_on->toDateString());
        $this->assertSame([0, 0], app(Subscriptions::class)->runDue()); // একই দিনে আবার নয়

        // কাস্টমার: বাদ, থামানো, চালু, সময় বদল
        $this->actingAs($me, 'sanctum')->postJson('/api/me/subscriptions/'.$s->id, ['action' => 'skip'])->assertOk()
            ->assertJsonPath('data.next_on', today()->addWeeks(2)->toDateString());
        $this->actingAs($me, 'sanctum')->postJson('/api/me/subscriptions/'.$s->id, ['action' => 'pause'])->assertOk()->assertJsonPath('data.status', 'paused');
        $this->actingAs($me, 'sanctum')->postJson('/api/me/subscriptions/'.$s->id, ['action' => 'every', 'every' => 'month'])->assertOk()->assertJsonPath('data.every', 'month');
        $this->actingAs($me, 'sanctum')->getJson('/api/me/subscriptions')->assertOk()->assertJsonPath('enabled', true)
            ->assertJsonPath('data.0.status', 'paused')->assertJsonPath('data.0.orders_count', 1);

        // থামানো অবস্থায় তারিখ পার হলে অর্ডার হয় না; চালু করলে আগামীকাল থেকে
        $this->travelTo(today()->addWeeks(3)->setTime(7, 0));
        $this->assertSame([0, 0], app(Subscriptions::class)->runDue());
        $this->actingAs($me, 'sanctum')->postJson('/api/me/subscriptions/'.$s->id, ['action' => 'resume'])->assertOk()
            ->assertJsonPath('data.next_on', today()->addDay()->toDateString());

        // স্টক শেষ: অর্ডার হয় না, কারণ রাখা হয়, তারিখ এগোয়
        $p->update(['stock' => 0]);
        \App\Models\WarehouseStock::where('product_id', $p->id)->update(['qty' => 0]);
        $this->travelTo(today()->addDay()->setTime(7, 0));
        $this->assertSame([0, 1], app(Subscriptions::class)->runDue());
        $s->refresh();
        $this->assertNotNull($s->last_error);
        $this->assertSame(today()->addMonthNoOverflow()->toDateString(), $s->next_on->toDateString());

        $this->actingAs($me, 'sanctum')->postJson('/api/me/subscriptions/'.$s->id, ['action' => 'cancel'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($me, 'sanctum')->getJson('/api/me/subscriptions')->assertJsonCount(0, 'data');
    }

    public function test_admin_page_new_subscription_and_order_now(): void
    {
        $this->actingAs($this->mgr)->get(SubscriptionResource::getUrl())->assertForbidden();
        Modules::save(['preorder' => true]);
        $this->actingAs($this->mgr)->get(SubscriptionResource::getUrl())->assertOk()->assertSee(['Subscriptions', 'New subscription']);
        $this->assertContains('subscriptions', \App\Sync\Tables::ONLINE_ONLY);

        $p = Product::factory()->create(['price' => 300, 'sale_price' => null, 'stock' => 10]);
        $first = app(OrderService::class)->place($this->payload($p), Order::SOURCE_PHONE, ['created_by' => $this->mgr->id]);
        Livewire::actingAs($this->mgr)->test(ListSubscriptions::class)
            ->callAction('newSubscription', ['order_no' => '#'.$first->order_no, 'every' => '2weeks', 'next_on' => today()->addDays(3)->toDateString()])
            ->assertHasNoActionErrors();
        $s = Subscription::sole();
        $this->assertSame('2weeks', $s->every);
        $this->assertNull($s->user_id); // ফোনের কাস্টমার — অ্যাকাউন্ট নেই

        Livewire::actingAs($this->mgr)->test(ListSubscriptions::class)->assertCanSeeTableRecords([$s])->callTableAction('orderNow', $s);
        $this->assertSame(1, Order::where('subscription_id', $s->id)->count());
        $this->assertSame(today()->addDays(3)->toDateString(), $s->fresh()->next_on->toDateString()); // Order now তারিখ বদলায় না
        $this->actingAs($this->mgr)->get(OrderResource::getUrl('view', ['record' => $s->fresh()->last_order_id]))->assertOk()->assertSee('Subscription order.');

        Livewire::actingAs($this->mgr)->test(ListSubscriptions::class)->callTableAction('cancel', $s);
        $this->assertSame(Subscription::CANCELLED, $s->fresh()->status);
    }
}
