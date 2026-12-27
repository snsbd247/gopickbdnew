<?php

namespace Tests\Feature;

use App\Filament\Pages\Rentals\RentalCalendar;
use App\Filament\Resources\RentalItemResource\Pages\ManageRentalItems;
use App\Filament\Resources\RentalResource;
use App\Filament\Resources\RentalResource\Pages\CreateRental;
use App\Filament\Resources\RentalResource\Pages\EditRental;
use App\Filament\Resources\RentalResource\Pages\ListRentals;
use App\Filament\Resources\RentalResource\Pages\ViewRental;
use App\Models\Order;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Models\User;
use App\Services\Rentals\Rentals;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** ভাড়া (মডিউল rentals, plan.md §১৪.ঠ ২০) */
class RentalsTest extends TestCase
{
    use RefreshDatabase, Stage4Helpers;

    private RentalItem $cam;

    protected function setUp(): void
    {
        parent::setUp();
        Repeater::fake();
        $this->start(['rentals', 'accounting', 'pos', 'due_book', 'inventory']);
        $this->cam = RentalItem::create(['name' => 'Camera', 'code' => 'CAM', 'qty' => 2, 'day_price' => 1000, 'hour_price' => 200, 'deposit' => 5000]);
    }

    private function book(string $from, string $to, int $qty = 1, array $d = []): Rental
    {
        return app(Rentals::class)->save(null, $d + ['phone' => '01811000111', 'name' => 'Karim', 'unit' => 'day', 'starts_at' => $from, 'ends_at' => $to, 'lines' => [['rental_item_id' => $this->cam->id, 'qty' => $qty]]], $this->mgr);
    }

    private function free(string $from, string $to): int
    {
        return app(Rentals::class)->free($this->cam, CarbonImmutable::parse($from), CarbonImmutable::parse($to));
    }

    public function test_never_more_than_you_have_at_the_same_time(): void
    {
        $this->book('2027-01-12 10:00', '2027-01-14 10:00');
        $this->book('2027-01-14 10:00', '2027-01-16 10:00'); // একটা ফেরে, একই সময়ে আরেকটা যায়
        $this->assertSame([1, 1, 2, 2], [$this->free('2027-01-13 00:00', '2027-01-15 00:00'), $this->free('2027-01-12 10:00', '2027-01-12 11:00'), $this->free('2027-01-16 10:00', '2027-01-17 10:00'), $this->free('2027-01-11 10:00', '2027-01-12 10:00')]);
        $this->book('2027-01-13 10:00', '2027-01-15 10:00');
        try {
            $this->book('2027-01-13 12:00', '2027-01-13 15:00');
            $this->fail('Double booking');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not free', $e->getMessage());
        }
        Livewire::test(CreateRental::class)->fillForm(['phone' => '01811000222', 'name' => 'Rahim', 'unit' => 'day', 'starts_at' => '2027-01-13 10:00', 'ends_at' => '2027-01-14 10:00', 'lines' => [['rental_item_id' => $this->cam->id, 'qty' => 1]]])
            ->call('create')->assertNotified('Camera (CAM): not free at that time.');
        $this->assertSame(3, Rental::count());
        // নিজের বুকিং বদলাতে নিজেই বাধা হয় না
        $r = Rental::first();
        Livewire::test(EditRental::class, ['record' => $r->id])->assertFormSet(['lines' => [['rental_item_id' => $this->cam->id, 'qty' => 1]]])->fillForm(['starts_at' => '2027-01-12 08:00'])->call('save')->assertHasNoFormErrors();
        $this->assertSame([3, 3000.0], [$r->fresh()->units, $r->fresh()->amount]);
        app(Rentals::class)->cancel($r->fresh(), null, $this->mgr);
        $this->assertSame(1, $this->free('2027-01-13 12:00', '2027-01-13 15:00'));
    }

    public function test_full_way_deposit_bill_late_damage_and_money_back(): void
    {
        Livewire::test(CreateRental::class)->fillForm(['phone' => '01811000111', 'name' => 'Karim', 'unit' => 'day', 'starts_at' => '2027-01-10 10:00', 'ends_at' => '2027-01-12 10:00', 'discount' => 200, 'lines' => [['rental_item_id' => $this->cam->id, 'qty' => 1]]])
            ->call('create')->assertHasNoFormErrors();
        $r = Rental::sole();
        $this->assertEquals(['RN-00001', 2, 1800, 5000], [$r->rental_no, $r->units, $r->amount, $r->deposit]);
        $page = fn () => Livewire::test(ViewRental::class, ['record' => $r->id]);
        $page()->callAction('takeDeposit', ['amount' => 5000, 'method' => 'bkash'])->assertHasNoActionErrors();
        $this->assertEquals([5000, -5000, 0], [$this->balance('bkash'), $this->balance('rental_deposit'), $this->balance('service_income')]); // আয় নয়
        $page()->assertActionHidden('takeDeposit')->callAction('handOut', ['paid' => 1000, 'method' => 'cash'])->assertHasNoActionErrors();
        $r->refresh();
        $this->assertEquals(['out', 1800, 800], [$r->status, $r->order->total, $r->due()]);
        $this->assertSame('rental', $r->order->service_kind);
        $this->assertEquals([1000, -2000, 200, 800], [$this->balance('cash'), $this->balance('service_income'), $this->balance('sales_discount'), $this->balance('customer_receivable')]);

        $this->travelTo(CarbonImmutable::parse('2027-01-13 09:00')); // এক দিনের কম দেরি = এক দিন
        $this->assertTrue($r->isLate());
        $this->assertEquals([1000, 1], [Rentals::lateCharge($r), $this->free('2027-01-13 09:00', '2027-01-13 10:00')]);
        $page()->mountAction('takeBack')->assertActionDataSet(['late' => 1000, 'back_method' => 'bkash'])->setActionData(['late' => 1000, 'damage' => 500, 'damage_note' => 'Lens cap', 'back_method' => 'cash'])->callMountedAction()->assertHasNoActionErrors();
        $r->refresh();
        $this->assertEquals(['returned', 1500, 0, 2700], [$r->status, $r->extraOrder->total, $r->due(), $r->deposit_back]);
        // জামানত শেষ; bKash-এ 5000 এসেছিল (2300 বিলে), হাতে 2700 ফেরত
        $this->assertEquals([0, 5000, -1700, -3500, 0], [$this->balance('rental_deposit'), $this->balance('bkash'), $this->balance('cash'), $this->balance('service_income'), $this->balance('customer_receivable')]);
        $page()->assertOk()->assertActionHidden('takeBack')->assertActionHidden('cancelBooking');
        $this->assertSame(2, Order::count());
        $this->get(route('admin.rentals.print', $r->id))->assertOk()->assertSee('RENTAL AGREEMENT')->assertSee('Camera (CAM)');
    }

    public function test_cancel_gives_the_deposit_back_and_late_item_stays_taken(): void
    {
        $r = $this->book('2027-01-10 10:00', '2027-01-11 10:00', 2);
        app(Rentals::class)->takeDeposit($r, 10000, 'cash');
        Livewire::test(ViewRental::class, ['record' => $r->id])->callAction('cancelBooking', ['back_method' => 'cash'])->assertHasNoActionErrors();
        $this->assertEquals(['cancelled', 10000, 0, 0], [$r->fresh()->status, $r->fresh()->deposit_back, $this->balance('cash'), $this->balance('rental_deposit')]);

        $r = $this->book('2027-01-10 10:00', '2027-01-11 10:00', 2);
        app(Rentals::class)->handOut($r, ['paid' => 2000, 'method' => 'cash'], $this->mgr);
        $this->travelTo(CarbonImmutable::parse('2027-01-12 12:00'));
        $this->assertSame(0, $this->free('2027-01-12 12:00', '2027-01-12 18:00'));
        $this->assertSame(2, $this->free('2027-01-13 10:00', '2027-01-14 10:00')); // পরের দিনের বুকিং আটকায় না
        $next = $this->book('2027-01-13 10:00', '2027-01-14 10:00');
        try {
            app(Rentals::class)->handOut($next, ['paid' => 0], $this->mgr);
            $this->fail('Given out while not here');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not here now', $e->getMessage());
        }
        $this->artisan('rentals:remind')->assertSuccessful();
        $this->artisan('rentals:remind')->assertSuccessful();
        $this->assertSame(1, $this->mgr->notifications()->count());
        Livewire::test(ListRentals::class)->assertSee('Late')->assertCanSeeTableRecords([$r]);
        Livewire::test(RentalCalendar::class)->assertSee('Full')->call('step', 1)->assertSet('from', '2027-01-26')->assertDontSee('Full');
    }

    public function test_hour_price_items_and_permissions(): void
    {
        Livewire::test(ManageRentalItems::class)->callAction('create', ['name' => 'Projector', 'qty' => 1, 'day_price' => 0, 'hour_price' => 300, 'deposit' => 0])->assertHasNoActionErrors();
        $p = RentalItem::where('name', 'Projector')->sole();
        $r = $this->book('2027-01-10 10:00', '2027-01-10 12:30', 1, ['unit' => 'hour', 'lines' => [['rental_item_id' => $p->id, 'qty' => 1]]]);
        $this->assertEquals([3, 900, 0], [$r->units, $r->amount, $r->deposit]);
        try {
            $this->book('2027-01-20 10:00', '2027-01-21 10:00', 1, ['lines' => [['rental_item_id' => $p->id, 'qty' => 1]]]);
            $this->fail('No day price');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no price by day', $e->getMessage());
        }
        $this->actingAs($this->staff(User::ROLE_CASHIER), 'web');
        $this->get(RentalResource::getUrl())->assertForbidden();
        $this->get(route('admin.rentals.print', $r->id))->assertForbidden();
        $this->actingAs($this->mgr, 'web');
        Modules::save(['rentals' => false]);
        $this->get(RentalResource::getUrl())->assertForbidden();
        $this->get('/admin/rental-calendar')->assertForbidden();
    }
}
