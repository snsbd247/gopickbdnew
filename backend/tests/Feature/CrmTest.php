<?php

namespace Tests\Feature;

use App\Filament\Resources\LeadResource;
use App\Filament\Resources\LeadResource\Pages\CreateLead;
use App\Filament\Resources\LeadResource\Pages\ListLeads;
use App\Filament\Resources\LeadResource\Pages\ViewLead;
use App\Filament\Resources\QuotationResource\Pages\CreateQuotation;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Crm\Crm;
use App\Support\Modules;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** লিড (মডিউল crm, plan.md §১৪.ঠ ১৫) */
class CrmTest extends TestCase
{
    use RefreshDatabase, Stage4Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->start(['crm', 'quotations', 'store_sales', 'pos']);
    }

    private function lead(array $d = [], ?User $by = null): Lead
    {
        return app(Crm::class)->save(null, $d + ['name' => 'Karim', 'phone' => '01811000111', 'source' => 'facebook', 'value' => 5000], $by ?? $this->mgr);
    }

    public function test_lead_is_written_called_and_won_as_a_customer(): void
    {
        Livewire::test(CreateLead::class)->fillForm(['name' => 'Karim', 'phone' => '+8801811000111', 'source' => 'facebook', 'value' => 5000, 'interest' => 'AC', 'email' => 'k@test.local'])->call('create')->assertHasNoFormErrors();
        $l = Lead::sole();
        $this->assertSame(['01811000111', 'new', $this->mgr->id], [$l->phone, $l->stage, $l->owner_id]);

        Livewire::test(ViewLead::class, ['record' => $l->id])->callAction('logCall', ['body' => 'Wants a price', 'next' => '2027-01-12 11:00'])->assertHasNoActionErrors();
        $this->assertSame(['talked', '2027-01-12 11:00'], [$l->fresh()->stage, $l->fresh()->next_call_at->format('Y-m-d H:i')]);
        Livewire::test(ViewLead::class, ['record' => $l->id])->assertSee('Wants a price')->call('stage', 'offer')->callAction('won')->assertHasNoActionErrors();
        $l->refresh();
        $this->assertSame(['won', null], [$l->stage, $l->next_call_at]);
        $c = Customer::sole();
        $this->assertSame(['01811000111', 'Karim', 'k@test.local', $c->id], [$c->phone, $c->name, $c->email, $l->customer_id]);
        Livewire::test(ViewLead::class, ['record' => $l->id])->assertActionHidden('won')->call('stage', 'new')->assertForbidden();
    }

    public function test_same_number_cannot_have_two_open_leads(): void
    {
        $l = $this->lead();
        Livewire::test(CreateLead::class)->fillForm(['name' => 'Other', 'phone' => '01811000111', 'source' => 'phone'])->call('create')->assertNotified();
        $this->assertSame(1, Lead::count());
        Livewire::test(ViewLead::class, ['record' => $l->id])->callAction('lost', ['why' => ''])->assertHasActionErrors(['why']);
        Livewire::test(ViewLead::class, ['record' => $l->id])->callAction('lost', ['why' => 'Price'])->assertHasNoActionErrors();
        $this->assertSame(['lost', 'Price'], [$l->fresh()->stage, $l->fresh()->lost_reason]);
        $this->lead(['name' => 'Karim again']);
        Livewire::test(ViewLead::class, ['record' => $l->id])->callAction('reopen')->assertNotified('This number already has another open lead.');
        $this->assertSame('lost', $l->fresh()->stage);
    }

    public function test_staff_without_everyones_permission_sees_only_own_leads(): void
    {
        $theirs = $this->lead();
        $u = $this->staff(User::ROLE_ORDER_STAFF);
        $own = $this->lead(['name' => 'Rahima', 'phone' => '01811000222', 'owner_id' => $this->mgr->id], $u);
        $this->assertSame($u->id, $own->owner_id); // অন্যের নামে দিতে পারে না
        $this->actingAs($u, 'web');
        Livewire::test(ListLeads::class)->assertCanSeeTableRecords([$own])->assertCanNotSeeTableRecords([$theirs]);
        $this->get(LeadResource::getUrl('view', ['record' => $theirs]))->assertNotFound();
        $this->get(LeadResource::getUrl('view', ['record' => $own]))->assertOk();
        // কোটেশনের ফর্মেও অন্যের লিডের নম্বর আসে না
        Livewire::withQueryParams(['lead' => $theirs->id])->test(CreateQuotation::class)->assertFormSet(['phone' => null]);
        Livewire::withQueryParams(['lead' => $own->id])->test(CreateQuotation::class)->assertFormSet(['phone' => '01811000222', 'name' => 'Rahima']);
    }

    public function test_quotation_made_from_a_lead_moves_it_to_offer(): void
    {
        Repeater::fake();
        $l = $this->lead();
        $p = Product::factory()->create(['price' => 100, 'sale_price' => null, 'stock' => 5]);
        Livewire::withQueryParams(['lead' => $l->id])->test(CreateQuotation::class)->fillForm(['items' => [['item' => (string) $p->id, 'qty' => 2]]])->call('create')->assertHasNoFormErrors();
        $this->assertSame([Quotation::sole()->id, 'offer'], [$l->fresh()->quotation_id, $l->fresh()->stage]);
        Livewire::test(ViewLead::class, ['record' => $l->id])->assertSee(Quotation::sole()->quote_no);
    }

    public function test_owner_is_reminded_once_a_day(): void
    {
        $l = $this->lead(['next_call_at' => '2027-01-10 15:00']);
        $this->artisan('crm:remind')->expectsOutputToContain('1')->assertSuccessful();
        $this->artisan('crm:remind')->assertSuccessful();
        $this->assertSame(1, $this->mgr->notifications()->count());
        $this->travelTo(now()->addDay());
        $this->artisan('crm:remind');
        $this->assertSame(2, $this->mgr->notifications()->count());
        app(Crm::class)->note($l->fresh(), 'call', 'Later', '2027-02-01 10:00', $this->mgr);
        $this->artisan('crm:remind');
        $this->assertSame(2, $this->mgr->notifications()->count());
    }

    public function test_module_off_hides_everything(): void
    {
        $l = $this->lead();
        Modules::save(['crm' => false]);
        $this->get('/admin/leads')->assertForbidden();
        $this->assertSame(0, app(Crm::class)->remind());
        Livewire::withQueryParams(['lead' => $l->id])->test(CreateQuotation::class)->assertFormSet(['phone' => null]);
    }
}
