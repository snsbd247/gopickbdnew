<?php

namespace Tests\Feature;

use App\Filament\Resources\TicketResource;
use App\Filament\Resources\TicketResource\Pages\ListTickets;
use App\Filament\Resources\TicketResource\Pages\ViewTicket;
use App\Jobs\SendTicketSms;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Helpdesk\Helpdesk;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/** Helpdesk (মডিউল helpdesk, মালিক 2026-12-20 "next") */
class HelpdeskTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Sumi']);
        $this->mgr->assignRole(User::ROLE_MANAGER);
    }

    private function order(User $u): Order
    {
        $c = Customer::create(['name' => 'Rina', 'phone' => $u->phone, 'user_id' => $u->id]);

        return Order::create(['order_no' => 'GP-261220-7', 'customer_id' => $c->id, 'user_id' => $u->id, 'source' => 'website', 'name' => 'Rina',
            'phone' => $u->phone, 'address' => 'Dhaka', 'subtotal' => 500, 'delivery_charge' => 60, 'discount' => 0, 'total' => 560,
            'advance_paid' => 0, 'cod_amount' => 560, 'payment_method' => 'cod', 'payment_status' => 'unpaid', 'status' => Order::SHIPPED]);
    }

    public function test_module_off_hides_everything(): void
    {
        $u = User::factory()->create(['phone' => '01711111111', 'phone_verified_at' => now()]);
        $this->actingAs($this->mgr, 'web')->get(TicketResource::getUrl())->assertForbidden();
        $this->actingAs($u, 'sanctum')->getJson('/api/me/tickets')->assertOk()->assertJsonPath('enabled', false);
        $this->actingAs($u, 'sanctum')->postJson('/api/me/tickets', ['subject' => 'x', 'category' => 'order', 'body' => 'y'])->assertForbidden();
        $this->assertContains('tickets', \App\Sync\Tables::ONLINE_ONLY);
    }

    public function test_customer_opens_ticket_staff_replies_and_customer_follows_up(): void
    {
        Queue::fake([SendTicketSms::class]); // স্টাফের বেলের খবরও queue-তে যায়, সেটা চলুক
        Modules::save(['helpdesk' => true]);
        $u = User::factory()->create(['name' => 'Rina', 'phone' => '01711111111', 'phone_verified_at' => now()]);
        $o = $this->order($u);

        // কাস্টমার: অন্যের অর্ডার জোড়া যায় না
        $this->actingAs($u, 'sanctum')->postJson('/api/me/tickets', ['subject' => 'Late', 'category' => 'delivery', 'order_no' => 'GP-000000-1', 'body' => 'Where?'])
            ->assertUnprocessable()->assertJsonPath('errors.order_no.0', 'Order not found.');
        $no = $this->actingAs($u, 'sanctum')->postJson('/api/me/tickets', ['subject' => 'Parcel is late', 'category' => 'delivery', 'order_no' => $o->order_no, 'body' => "Where is my parcel?\nIt has been 5 days."])
            ->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.order_no', $o->order_no)
            ->assertJsonPath('data.messages.0.from', 'me')->json('data.no');
        $this->assertSame('TK-'.(Ticket::sole()->id + 1000), $no);
        $t = Ticket::sole();
        $this->assertSame($o->id, $t->order_id);
        $this->assertSame(1, $this->mgr->fresh()->unreadNotifications()->count()); // স্টাফের বেলে খবর

        // স্টাফ: তালিকা, পাতা, নোট (কাস্টমার দেখে না), উত্তর + SMS
        Livewire::actingAs($this->mgr, 'web')->test(ListTickets::class)->assertCanSeeTableRecords([$t]);
        $this->actingAs($this->mgr, 'web')->get(TicketResource::getUrl('view', ['record' => $t]))->assertOk()
            ->assertSee(['Parcel is late', 'Where is my parcel?', '#'.$o->order_no, 'Not yet'], false);
        Livewire::actingAs($this->mgr, 'web')->test(ViewTicket::class, ['record' => $t->getRouteKey()])
            ->set('reply', 'Courier says tomorrow — check again')->call('send', 'note')
            ->set('reply', 'Sorry for the delay! It will reach you tomorrow.')->set('sms', true)->call('send', 'reply');
        $t->refresh();
        $this->assertSame(Ticket::PENDING, $t->status);
        $this->assertNotNull($t->first_response_at);
        $this->assertSame($this->mgr->id, $t->assigned_to);
        Queue::assertPushed(SendTicketSms::class, fn ($j) => $j->ticketId === $t->id && str_contains($j->message, $t->no));
        $this->assertSame(1, TicketMessage::where('author', TicketMessage::NOTE)->count());

        $this->actingAs($u, 'sanctum')->getJson('/api/me/tickets/'.$no)->assertOk()->assertJsonCount(2, 'data.messages')
            ->assertJsonPath('data.messages.1.from', 'staff')->assertJsonMissing(['body' => 'Courier says tomorrow — check again']);

        // কাস্টমারের উত্তরে আবার Open; অন্য কেউ দেখতে পারে না
        $this->actingAs($u, 'sanctum')->postJson('/api/me/tickets/'.$no, ['body' => 'Thanks'])->assertOk()->assertJsonPath('data.status', 'open');
        $other = User::factory()->create(['phone' => '01822222222']);
        $this->actingAs($other, 'sanctum')->getJson('/api/me/tickets/'.$no)->assertNotFound();

        // উত্তর দিয়ে Solved, তারপর কাস্টমার বন্ধ করে; বন্ধের পরে উত্তর নয়
        Livewire::actingAs($this->mgr, 'web')->test(ViewTicket::class, ['record' => $t->getRouteKey()])->set('reply', 'Delivered today.')->call('send', 'solve');
        $this->assertSame(Ticket::SOLVED, $t->fresh()->status);
        $this->assertNotNull($t->fresh()->solved_at);
        $this->actingAs($u, 'sanctum')->postJson('/api/me/tickets/'.$no, ['action' => 'close'])->assertOk()->assertJsonPath('data.status', 'closed');
        $this->actingAs($u, 'sanctum')->postJson('/api/me/tickets/'.$no, ['body' => 'one more'])->assertUnprocessable();
        $this->actingAs($u, 'sanctum')->getJson('/api/me/tickets')->assertJsonPath('data.0.status', 'closed');

        $tot = Helpdesk::totals();
        $this->assertSame(1, $tot['solved_month']);
        $this->assertNotNull($tot['avg_first_reply_h']);
    }

    public function test_staff_opens_ticket_from_phone_assigns_and_late_tickets_show(): void
    {
        Modules::save(['helpdesk' => true]);
        $other = User::factory()->create(['type' => User::TYPE_ADMIN, 'name' => 'Rafi']);
        $other->assignRole(User::ROLE_MANAGER);

        Livewire::actingAs($this->mgr, 'web')->test(ListTickets::class)
            ->callAction('newTicket', ['phone' => '01911000555', 'name' => 'Karim', 'category' => 'product', 'subject' => 'Wrong size', 'body' => 'Got M, ordered L', 'priority' => 'high', 'assigned_to' => $other->id])
            ->assertHasNoActionErrors();
        $t = Ticket::sole();
        $this->assertSame('phone', $t->source);
        $this->assertSame($other->id, $t->assigned_to);
        $this->assertSame('high', $t->priority);
        $this->assertSame(1, $other->fresh()->unreadNotifications()->count()); // যাকে দেয়া হলো

        // ২৪ ঘণ্টা উত্তর নেই → Late
        $this->travel(25)->hours();
        $this->assertSame(1, Helpdesk::totals()['late']);
        Livewire::actingAs($this->mgr, 'web')->test(ListTickets::class)->assertCanSeeTableRecords([$t])->assertSee('No reply for');
        $this->actingAs($this->mgr, 'web')->get(TicketResource::getUrl('view', ['record' => $t]))->assertOk()->assertSee(['Late', 'Rafi', 'Wrong size']);

        Livewire::actingAs($this->mgr, 'web')->test(ViewTicket::class, ['record' => $t->getRouteKey()])
            ->callAction('status', ['status' => Ticket::CLOSED, 'priority' => 'normal']);
        $this->assertSame(Ticket::CLOSED, $t->fresh()->status);
        Livewire::actingAs($this->mgr, 'web')->test(ViewTicket::class, ['record' => $t->getRouteKey()])->set('reply', 'hi')->call('send', 'reply');
        $this->assertSame(0, TicketMessage::where('author', TicketMessage::STAFF)->count()); // বন্ধ টিকিটে উত্তর নয়
    }
}
