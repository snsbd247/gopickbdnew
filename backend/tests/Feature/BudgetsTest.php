<?php

namespace Tests\Feature;

use App\Filament\Pages\BudgetPage;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\Budget\Budgets;
use App\Support\Modules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** বাজেট (মডিউল budgets, plan.md §১৪.ঠ ১৬) */
class BudgetsTest extends TestCase
{
    use RefreshDatabase, Stage4Helpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->start(['budgets', 'accounting', 'expenses']);
        $this->acc('cash'); // হিসাবের তালিকা (লাইভে app:update বানায়)
    }

    private function spend(float $amount, string $on = '2027-01-10', string $cat = 'Shop rent'): Expense
    {
        return Expense::create(['expense_category_id' => ExpenseCategory::firstOrCreate(['name' => $cat])->id, 'expense_date' => $on, 'amount' => $amount, 'method' => 'cash', 'created_by' => $this->mgr->id]);
    }

    private function rent(): int
    {
        return (int) \App\Models\JournalEntry::where('source_type', (new Expense)->getMorphClass())->latest('id')->first()->lines->firstWhere('debit', '>', 0)->account_id;
    }

    public function test_limit_is_compared_with_the_real_expense_of_the_month(): void
    {
        $this->spend(3000);
        $this->spend(9000, '2026-12-31'); // আগের মাস
        $id = $this->rent();
        Livewire::test(BudgetPage::class)->set("limits.$id", '10000')->call('save')->assertNotified('Budget saved')->assertSet("limits.$id", '10000');
        $r = app(Budgets::class)->rows(Budgets::month('2027-01-01'))->firstWhere('account.id', $id);
        $this->assertEquals([10000, 3000, 7000, 30], [$r['limit'], $r['spent'], $r['left'], $r['pct']]);
        Livewire::test(BudgetPage::class)->set("limits.$id", '-5')->call('save')->assertNotified('Write each limit as a number.');
        Livewire::test(BudgetPage::class)->set("limits.$id", '')->call('save');
        $this->assertSame(0, Budget::count());
        // পণ্যের কেনা দামের খাত বাজেটে নেই, অচেনা খাতও ঢোকে না
        $this->assertNotContains($this->acc('cogs'), app(Budgets::class)->accounts()->modelKeys());
        app(Budgets::class)->save(Budgets::month('2027-01-01'), [$this->acc('cash') => 500], $this->mgr);
        $this->assertSame(0, Budget::count());
    }

    public function test_warns_once_at_80_and_once_at_100(): void
    {
        $this->spend(7000);
        $id = $this->rent();
        app(Budgets::class)->save(Budgets::month('2027-01-01'), [$id => 10000], $this->mgr);
        $n = fn () => tap(0, fn () => $this->artisan('budgets:check')->assertSuccessful()) + $this->mgr->notifications()->count();
        $this->assertSame(0, $n());
        $this->spend(1000);
        $this->assertSame(1, $n());
        $this->assertSame(1, $n());
        $this->spend(3000);
        $this->assertSame(2, $n());
        $this->assertSame(2, $n());
        app(Budgets::class)->save(Budgets::month('2027-01-01'), [$id => 12000], $this->mgr); // সীমা বাড়লে নতুন করে (৯২%)
        $this->assertSame(3, $n());
    }

    public function test_copy_last_month_keeps_what_is_already_written(): void
    {
        $s = app(Budgets::class);
        [$a, $b] = [$this->acc('salaries'), $this->acc('bank_charges')];
        $s->save(Budgets::month('2026-12-01'), [$a => 5000, $b => 300], $this->mgr);
        $s->save(Budgets::month('2027-01-01'), [$a => 6000], $this->mgr);
        Livewire::test(BudgetPage::class)->call('copyLast')->assertSet("limits.$a", '6000')->assertSet("limits.$b", '300')->call('step', -1)->assertSet('month', '2026-12');
    }

    public function test_viewer_cannot_save_and_module_needs_accounting(): void
    {
        $this->actingAs($this->staff(User::ROLE_SHAREHOLDER), 'web');
        Livewire::test(BudgetPage::class)->assertOk()->call('save')->assertForbidden();
        $this->actingAs($this->mgr, 'web');
        Modules::save(['accounting' => false]);
        $this->assertFalse(Modules::enabled('budgets'));
        $this->get('/admin/budget')->assertForbidden();
    }
}
