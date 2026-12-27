<?php

namespace Tests\Feature;

use App\Filament\Resources\LoanResource;
use App\Filament\Resources\LoanResource\Pages\CreateLoan;
use App\Filament\Resources\LoanResource\Pages\ListLoans;
use App\Filament\Resources\LoanResource\Pages\ViewLoan;
use App\Filament\Resources\OwnerMoveResource\Pages\ManageOwnerMoves;
use App\Models\Loan;
use App\Models\OwnerMove;
use App\Models\User;
use App\Services\Loans\Loans;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** ঋণ আর মালিকের টাকা (মডিউল loans, plan.md §১৪.ঠ ১৭) */
class LoansTest extends TestCase
{
    use RefreshDatabase, Stage4Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->start(['loans', 'accounting']);
    }

    private function loan(array $d = []): Loan
    {
        return app(Loans::class)->create($d + ['kind' => 'bank', 'lender' => 'City Bank', 'principal' => 120000, 'rate' => 12, 'method' => 'reducing', 'months' => 12, 'starts_on' => '2027-01-10', 'first_due_on' => '2027-02-10', 'account_id' => $this->acc('bank'), 'fee' => 1000], $this->mgr);
    }

    public function test_schedule_adds_up_to_the_loan(): void
    {
        $first = CarbonImmutable::parse('2027-01-31');
        foreach ([['reducing', 12], ['flat', 12], ['reducing', 0], ['flat', 7.35]] as [$m, $rate]) {
            $s = collect(Loans::schedule(100000, $rate, 7, $m, $first));
            $this->assertEqualsWithDelta(100000, $s->sum('principal'), 0.001);
            $this->assertCount(7, $s);
            $this->assertTrue($s->every(fn ($i) => $i['principal'] > 0 && $i['interest'] >= 0));
        }
        $this->assertSame('2027-02-28', Loans::schedule(1000, 0, 2, 'flat', $first)[1]['due_on']->toDateString());
        $this->assertEquals(12000, collect(Loans::schedule(100000, 12, 12, 'flat', $first))->sum('interest'));
        // কিস্তি সমান: 1,20,000 টাকা, বছরে 12%, 12 মাস = 10,661.85
        $r = Loans::schedule(120000, 12, 12, 'reducing', $first);
        $this->assertEquals([1200, 9461.85], [$r[0]['interest'], $r[0]['principal']]);
    }

    public function test_loan_and_instalments_go_to_the_books_with_interest_apart(): void
    {
        Livewire::test(CreateLoan::class)->fillForm(['kind' => 'bank', 'lender' => 'City Bank', 'principal' => 120000, 'rate' => 12, 'method' => 'reducing', 'months' => 12, 'starts_on' => '2027-01-10', 'first_due_on' => '2027-02-10', 'account_id' => $this->acc('bank'), 'fee' => 1000])
            ->call('create')->assertHasNoFormErrors();
        $l = Loan::sole();
        $this->assertEquals([119000, 1000, -120000], [$this->balance('bank'), $this->balance('bank_charges'), $this->balance('loans_payable')]);

        $this->travelTo(CarbonImmutable::parse('2027-02-10 10:00'));
        Livewire::test(ViewLoan::class, ['record' => $l->id])->assertSee('City Bank')->callAction('pay', ['paid_on' => '2027-02-10', 'account_id' => $this->acc('cash'), 'principal' => 9461.85, 'interest' => 1200, 'extra' => 50])->assertHasNoActionErrors();
        $this->assertEquals([-10711.85, 1200, -110538.15, 1050], [$this->balance('cash'), $this->balance('loan_interest'), $this->balance('loans_payable'), $this->balance('bank_charges')]);

        Livewire::test(ViewLoan::class, ['record' => $l->id])->callAction('undo')->assertHasNoActionErrors();
        $this->assertEquals([0, 0, -120000], [$this->balance('cash'), $this->balance('loan_interest'), $this->balance('loans_payable')]);
        // আবার দেয়া যায়, একই কিস্তির ভাউচার আটকায় না
        app(Loans::class)->pay($l->fresh(), ['paid_on' => '2027-02-10', 'account_id' => $this->acc('cash'), 'principal' => 9461.85, 'interest' => 1200], $this->mgr);
        $this->assertEquals(-10661.85, $this->balance('cash'));
    }

    public function test_other_amount_divides_the_rest_again_and_early_payoff_closes(): void
    {
        $l = $this->loan();
        app(Loans::class)->pay($l, ['paid_on' => '2027-01-10', 'account_id' => $this->acc('cash'), 'principal' => 20000, 'interest' => 0], $this->mgr);
        $l = $l->fresh();
        $this->assertEquals([100000, 12], [$l->left(), $l->instalments->count()]);
        $this->assertEquals(1000, $l->next()->interest); // 1,00,000-এর 1%
        app(Loans::class)->pay($l, ['paid_on' => '2027-01-10', 'account_id' => $this->acc('cash'), 'principal' => 100000, 'interest' => 500], $this->mgr);
        $l = $l->fresh();
        $this->assertNotNull($l->closed_at);
        $this->assertSame(['Paid off', 'green'], $l->state());
        $this->assertEquals([0, 2], [$this->balance('loans_payable'), $l->instalments->count()]);
        $this->expectExceptionMessage('already paid off');
        app(Loans::class)->pay($l, ['paid_on' => '2027-01-10', 'account_id' => $this->acc('cash'), 'principal' => 1], $this->mgr);
    }

    public function test_wrong_entries_are_stopped_and_old_loan_does_not_touch_cash(): void
    {
        foreach ([['principal' => 0], ['months' => 0], ['account_id' => $this->acc('salaries')], ['starts_on' => '2027-03-01'], ['first_due_on' => '2027-01-01'], ['fee' => 120000]] as $bad) {
            try {
                $this->loan($bad);
                $this->fail('Accepted: '.json_encode($bad));
            } catch (RuntimeException) {
                $this->assertSame(0, Loan::count());
            }
        }
        $l = $this->loan(['is_opening' => true, 'account_id' => null]);
        $this->assertEquals([0, -120000, 120000, 0], [$this->balance('bank'), $this->balance('loans_payable'), $this->balance('opening_equity'), $l->fee]);
        Livewire::test(ViewLoan::class, ['record' => $l->id])->callAction('remove')->assertHasNoActionErrors();
        $this->assertEquals([0, 0], [Loan::count(), $this->balance('loans_payable')]);
    }

    public function test_owner_money_in_and_out(): void
    {
        Livewire::test(ManageOwnerMoves::class)->callAction('create', ['kind' => 'in', 'name' => 'Rahim', 'amount' => 50000, 'moved_on' => '2027-01-10', 'account_id' => $this->acc('cash')])->assertHasNoActionErrors()
            ->callAction('create', ['kind' => 'out', 'name' => 'Rahim', 'amount' => 20000, 'moved_on' => '2027-01-10', 'account_id' => $this->acc('cash')])->assertHasNoActionErrors();
        $this->assertEquals([30000, -50000, 20000], [$this->balance('cash'), $this->balance('capital'), $this->balance('drawings')]);
        Livewire::test(ManageOwnerMoves::class)->callTableAction('delete', OwnerMove::where('kind', 'out')->sole());
        $this->assertEquals([50000, 0, 1], [$this->balance('cash'), $this->balance('drawings'), OwnerMove::count()]);
    }

    public function test_reminder_before_and_after_the_date(): void
    {
        $l = $this->loan();
        $run = fn (string $on) => tap(0, function () use ($on) {
            $this->travelTo(CarbonImmutable::parse($on.' 09:30'));
            $this->artisan('loans:remind')->assertSuccessful();
        }) + $this->mgr->notifications()->count();
        $this->assertSame(0, $run('2027-02-06'));
        $this->assertSame(1, $run('2027-02-07'));
        $this->assertSame(1, $run('2027-02-10'));
        $this->assertSame(2, $run('2027-02-11'));
        $this->assertSame(2, $run('2027-02-12'));
        Livewire::test(ListLoans::class)->assertCanSeeTableRecords([$l]);
    }

    public function test_only_people_with_permission(): void
    {
        $l = $this->loan();
        $this->actingAs($this->staff(User::ROLE_ORDER_STAFF), 'web');
        $this->get(LoanResource::getUrl())->assertForbidden();
        $this->actingAs($this->staff(User::ROLE_SHAREHOLDER), 'web');
        $this->get(LoanResource::getUrl('view', ['record' => $l]))->assertOk()->assertDontSee('Pay instalment');
        $this->actingAs($this->mgr, 'web');
        Modules::save(['loans' => false]);
        $this->get(LoanResource::getUrl())->assertForbidden();
    }
}
