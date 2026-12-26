<?php

namespace Tests\Feature;

use App\Filament\Resources\FeedbackResource\Pages\ListFeedback;
use App\Jobs\SendFeedbackSms;
use App\Models\Order;
use App\Models\OrderFeedback;
use App\Models\Product;
use App\Models\Review;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Feedback\Feedback;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** ডেলিভারির পর ফিডব্যাক (মডিউল feedback, plan.md §১৪.ট-৫) */
class FeedbackTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['feedback' => true]);
        $this->travelTo(CarbonImmutable::parse('2026-12-27 12:00'));
        Queue::fake();
    }

    private function order(string $phone, int $hoursAgo, array $extra = []): Order
    {
        $c = \App\Models\Customer::firstOrCreate(['phone' => $phone], ['name' => 'Rina']);
        $o = Order::create(array_merge(['customer_id' => $c->id, 'order_no' => 'FB-'.++$this->n, 'name' => 'Rina', 'phone' => $phone, 'address' => 'Dhaka', 'source' => 'website',
            'status' => Order::DELIVERED, 'subtotal' => 500, 'total' => 500, 'cod_amount' => 500, 'delivery_charge' => 0, 'payment_method' => 'cod'], $extra));
        $o->forceFill(['delivered_at' => now()->subHours($hoursAgo)])->saveQuietly();

        return $o;
    }

    public function test_sms_goes_once_in_the_window_and_respects_the_limits(): void
    {
        $svc = app(Feedback::class);
        $due = $this->order('01811000001', 30);
        $this->order('01811000001', 28);                                   // একই নম্বর — একটাই
        $this->order('01811000002', 5);                                    // এখনো ২৪ ঘণ্টা হয়নি
        $this->order('01811000003', 24 * 10);                              // পুরনো
        $this->order('01811000004', 30, ['source' => Order::SOURCE_POS]);  // দোকানের বিক্রি — ডিফল্টে নয়
        $this->order('00000000000', 30);                                   // Walk-in
        $this->order('01811000005', 30, ['status' => Order::RETURNED]);

        $this->assertSame(0, $svc->run(CarbonImmutable::parse('2026-12-27 21:00')), 'রাতে SMS যায় না');
        $this->assertSame(1, $svc->run());
        $this->assertSame($due->id, OrderFeedback::sole()->order_id);
        Queue::assertPushed(SendFeedbackSms::class, fn ($j) => str_contains($j->message, '/r/'.OrderFeedback::sole()->token));
        $this->assertSame(0, $svc->run(), 'দ্বিতীয়বার নয়');

        app(SettingsRepository::class)->set(Feedback::SHOP, '1');
        app(SettingsRepository::class)->set(Feedback::DAILY_MAX, '1');
        $this->assertSame(0, $svc->run(), 'দিনের সীমা শেষ');
        app(SettingsRepository::class)->set(Feedback::DAILY_MAX, '10');
        $this->assertSame(1, $svc->run(), 'দোকানের বিক্রি চালু করলে');

        Modules::save(['feedback' => false]);
        $this->order('01811000009', 30);
        $this->assertSame(0, $svc->run());
        $this->get('/r/'.OrderFeedback::first()->token)->assertNotFound();
    }

    public function test_customer_answers_once_and_a_bad_rating_reaches_the_staff(): void
    {
        Modules::save(['feedback' => true, 'storefront' => true, 'helpdesk' => true]);
        $mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $mgr->assignRole(User::ROLE_MANAGER);
        $p = Product::factory()->create(['name' => 'Silk Saree']);
        $other = Product::factory()->create();
        $o = $this->order('01811000001', 30);
        $o->items()->create(['product_id' => $p->id, 'product_name' => 'Silk Saree', 'unit_price' => 500, 'qty' => 1, 'line_total' => 500]);
        app(Feedback::class)->run();
        $f = OrderFeedback::sole();

        $this->get('/r/'.$f->token)->assertOk()->assertSee('How was your order?')->assertSee('Silk Saree')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/r/abcdefghijkl')->assertNotFound();
        $this->post('/r/'.$f->token, ['comment' => 'x'])->assertSessionHasErrors('rating');
        $this->post('/r/'.$f->token, ['rating' => 1, 'comment' => 'Wrong colour',
            'p' => [$p->id => ['rating' => 2, 'comment' => 'Faded'], $other->id => ['rating' => 5, 'comment' => 'fake']]])->assertRedirect('/r/'.$f->token);

        $f->refresh();
        $this->assertSame([1, 'Wrong colour'], [$f->rating, $f->comment]);
        $r = Review::sole(); // অন্য পণ্যে রিভিউ দেয়া যায় না
        $this->assertSame([$p->id, 2, 'pending'], [$r->product_id, $r->rating, $r->status]);
        $this->assertSame($f->ticket_id, Ticket::sole()->id);
        Queue::assertPushed(\Illuminate\Notifications\SendQueuedNotifications::class);

        $this->post('/r/'.$f->token, ['rating' => 5]);
        $this->assertSame(1, $f->fresh()->rating, 'একবারই উত্তর');
        $this->get('/r/'.$f->token)->assertOk()->assertSee('Thank you!');

        Livewire::actingAs($mgr, 'web')->test(ListFeedback::class)->assertOk()->assertCanSeeTableRecords([$f])->assertSee('Wrong colour')->assertSee('1.0 / 5');
        $this->actingAs($mgr)->get('/admin/feedback')->assertOk();
    }
}
