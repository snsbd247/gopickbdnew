<?php

namespace Tests\Feature;

use App\Filament\Resources\FleetVehicleResource;
use App\Filament\Resources\FleetVehicleResource\Pages\CreateFleetVehicle;
use App\Filament\Resources\FleetVehicleResource\Pages\ListFleetVehicles;
use App\Filament\Resources\FleetVehicleResource\Pages\ViewFleetVehicle;
use App\Models\Expense;
use App\Models\FleetLog;
use App\Models\FleetVehicle;
use App\Models\User;
use App\Services\Fleet\Fleet;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** নিজেদের গাড়ি (মডিউল fleet, plan.md §১৪.ঠ ১৮) */
class FleetTest extends TestCase
{
    use RefreshDatabase, Stage4Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->start(['fleet', 'expenses', 'accounting']);
    }

    private function van(array $d = []): FleetVehicle
    {
        return FleetVehicle::create($d + ['name' => 'Delivery van', 'plate' => 'DM-TA-11-2233', 'start_km' => 10000]);
    }

    public function test_costs_go_to_expenses_and_cost_per_km_is_right(): void
    {
        Livewire::test(CreateFleetVehicle::class)->fillForm(['name' => 'Delivery van', 'plate' => 'DM-TA-11-2233', 'kind' => 'van', 'start_km' => 10000])->call('create')->assertHasNoFormErrors();
        $v = FleetVehicle::sole();
        Livewire::test(ViewFleetVehicle::class, ['record' => $v->id])
            ->callAction('addLog', ['kind' => 'fuel', 'logged_on' => '2027-01-05', 'km' => 10200, 'litres' => 20, 'amount' => 2200, 'method' => 'cash'])->assertHasNoActionErrors()
            ->callAction('addLog', ['kind' => 'repair', 'logged_on' => '2027-01-08', 'km' => 10400, 'amount' => 800, 'method' => 'cash', 'note' => 'Brake'])->assertHasNoActionErrors()
            ->assertSee('Brake');
        $this->assertEquals([3000, 2], [Expense::sum('amount'), Expense::count()]);
        $this->assertEquals(-3000, $this->balance('cash'));
        $s = app(Fleet::class)->stats($v, '2027-01-01', '2027-01-31');
        $this->assertEquals([3000, 2200, 400, 7.5, 20, 10400], [$s['cost'], $s['fuel'], $s['km'], $s['per_km'], $s['per_litre'], $s['meter']]);

        Livewire::test(ViewFleetVehicle::class, ['record' => $v->id])->callAction('removeLog', arguments: ['id' => FleetLog::where('kind', 'repair')->value('id')]);
        $this->assertEquals([1, 1, -2200], [FleetLog::count(), Expense::count(), $this->balance('cash')]);
        Livewire::test(ListFleetVehicles::class)->assertCanSeeTableRecords([$v]);
    }

    public function test_meter_cannot_go_back(): void
    {
        $v = $this->van();
        $f = app(Fleet::class);
        $f->add($v, ['kind' => 'km', 'logged_on' => '2027-01-05', 'km' => 10500], $this->mgr);
        foreach ([['2027-01-06', 10400], ['2027-01-04', 10600], ['2027-01-04', 9999], ['2027-01-11', 11000]] as [$on, $km]) {
            try {
                $f->add($v, ['kind' => 'km', 'logged_on' => $on, 'km' => $km], $this->mgr);
                $this->fail("Accepted $on $km");
            } catch (RuntimeException) {
                $this->assertSame(1, FleetLog::count());
            }
        }
        $f->add($v, ['kind' => 'km', 'logged_on' => '2027-01-04', 'km' => 10300], $this->mgr);
        $this->assertSame([2, 0], [FleetLog::count(), Expense::count()]);
    }

    public function test_paper_warning_once_for_each_date(): void
    {
        $v = $this->van(['tax_until' => '2027-02-05', 'insurance_until' => '2027-06-01']);
        $this->van(['plate' => 'OLD-1', 'tax_until' => '2027-01-15', 'is_active' => false]);
        $this->artisan('fleet:remind')->assertSuccessful();
        $this->artisan('fleet:remind')->assertSuccessful();
        $this->assertSame(1, $this->mgr->notifications()->count());
        $v->refresh()->update(['tax_until' => '2028-02-05']);
        $this->travelTo(now()->setDate(2027, 5, 10));
        $this->artisan('fleet:remind');
        $this->assertSame(2, $this->mgr->notifications()->count());
    }

    public function test_permission_and_module(): void
    {
        $v = $this->van();
        $this->actingAs($this->staff(User::ROLE_CASHIER), 'web');
        $this->get(FleetVehicleResource::getUrl())->assertForbidden();
        $this->actingAs($this->staff(User::ROLE_SHAREHOLDER), 'web');
        Livewire::test(ViewFleetVehicle::class, ['record' => $v->id])->assertActionHidden('addLog');
        $this->actingAs($this->mgr, 'web');
        Modules::save(['expenses' => false]);
        $this->get(FleetVehicleResource::getUrl())->assertForbidden();
    }
}
