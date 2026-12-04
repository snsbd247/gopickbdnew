<?php

namespace Tests\Feature;

use App\Filament\Pages\AccountingReports;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\JournalEntry;
use App\Models\PosTerminal;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Support\Modules;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** চার্ট অফ অ্যাকাউন্টস ঠিক করা (মালিক 2026-12-04) */
class ChartOfAccountsFixTest extends TestCase
{
    use RefreshDatabase;

    private ChartOfAccounts $coa;

    private Ledger $ledger;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->coa = app(ChartOfAccounts::class);
        $this->coa->ensure();
        $this->ledger = app(Ledger::class);
    }

    public function test_plain_words_for_debit_and_credit(): void
    {
        $w = fn (string $k) => $this->coa->get($k)->sideWords();
        // আয় → ক্রেডিট, খরচ/পেমেন্ট → ডেবিট (মালিকের নিয়ম); ক্যাশে In/Out
        $this->assertSame('Earned (আয়)', $w('sales')['credit']);
        $this->assertSame('Spent (খরচ)', $w('courier_fees')['debit']);
        $this->assertSame('Paid (পরিশোধ)', $w('supplier_payable')['debit']);
        $this->assertSame(['debit' => 'In (জমা)', 'credit' => 'Out (খরচ)'], $w('cash'));

        $admin = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $admin->assignRole(User::ROLE_SUPER_ADMIN);
        $this->actingAs($admin)->get(AccountingReports::getUrl(['r' => 'cash', 'account' => $this->coa->get('cash')->id]))
            ->assertOk()->assertSee('In (জমা)')->assertSee('Out (খরচ)');
        $this->get(AccountingReports::getUrl(['r' => 'ledger', 'account' => $this->coa->get('sales')->id]))->assertOk()->assertSee('Earned (আয়)');
        $this->get(AccountingReports::getUrl(['r' => 'tb']))->assertOk()->assertSee('In plain words');
        $this->get(\App\Filament\Resources\AccountResource::getUrl())->assertOk()->assertSee('Dr: In (জমা) · Cr: Out (খরচ)');
    }

    public function test_expense_category_uses_existing_system_account_and_old_duplicates_merge(): void
    {
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Courier & Delivery']);
        // আগের মতো একটা ডুপ্লিকেট হিসাব (পুরনো ডাটা) আর তাতে খরচ
        $dup = Account::create(['code' => '6102', 'name' => 'Courier & Delivery', 'type' => 'expense', 'system_key' => 'expcat:'.$cat->id, 'parent_id' => $this->coa->get('grp_expenses')->id]);
        $this->ledger->post(now(), [['account' => $dup, 'debit' => 700], ['account' => $this->coa->get('cash'), 'credit' => 700]], ['narration' => 'old']);

        // নতুন খরচ সরাসরি সিস্টেম হিসাবে
        $this->assertSame('courier_fees', $this->coa->forExpenseCategory($cat)->system_key);
        $this->assertSame('salaries', $this->coa->forExpenseCategory(ExpenseCategory::firstOrCreate(['name' => 'Salary']))->system_key);
        $this->assertStringStartsWith('expcat:', $this->coa->forExpenseCategory(ExpenseCategory::firstOrCreate(['name' => 'Rent']))->system_key);
        Expense::create(['expense_category_id' => $cat->id, 'expense_date' => now(), 'amount' => 300, 'method' => 'cash']);
        $this->assertSame(300.0, $this->ledger->balance($this->coa->get('courier_fees')));

        // পুরনো ব্যালেন্স reclassification ভাউচারে (আগের এন্ট্রি অক্ষত)
        $entries = JournalEntry::count();
        $this->assertSame(1, $this->coa->mergeDuplicateExpenseAccounts($this->ledger));
        $this->assertSame($entries + 1, JournalEntry::count());
        $this->assertSame(1000.0, $this->ledger->balance($this->coa->get('courier_fees')));
        $this->assertSame(0.0, $this->ledger->balance($dup));
        $this->assertStringContainsString('Same as 6010', $dup->fresh()->description);
    }

    public function test_pos_shift_cash_difference_goes_to_cash_over_short(): void
    {
        Modules::save(['pos' => true]);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $t = PosTerminal::create(['name' => 'C1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        $pos = app(PosService::class);
        $s = $pos->openSession($t, $u, 500);
        $pos->closeSession($s, 450); // ৳৫০ কম
        $this->assertSame(50.0, $this->ledger->balance($this->coa->get('cash_over_short')));
        $this->assertSame(-50.0, $this->ledger->balance($this->coa->get('cash')));

        $s2 = $pos->openSession($t, $u, 100);
        $pos->closeSession($s2, 100); // মিলেছে → কোনো এন্ট্রি নয়
        $this->assertSame(50.0, $this->ledger->balance($this->coa->get('cash_over_short')));
    }

    public function test_pos_cash_in_out_with_purpose_goes_to_the_books(): void
    {
        Modules::save(['pos' => true]);
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole(User::ROLE_SUPER_ADMIN);
        $t = PosTerminal::create(['name' => 'C1', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        $pos = app(PosService::class);
        $s = $pos->openSession($t, $u, 0);
        $cat = ExpenseCategory::firstOrCreate(['name' => 'Electricity']);

        $pos->cashMovement($s, 'in', 1000, 'change', $u, 'bank');       // ব্যাংক থেকে আনা
        $pos->cashMovement($s, 'in', 500, null, $u, 'owner');           // মালিক দিলেন
        $pos->cashMovement($s, 'out', 300, 'bill', $u, 'expense', $cat->id); // খরচ
        $pos->cashMovement($s, 'out', 200, null, $u, 'owner');          // মালিক নিলেন
        $pos->cashMovement($s, 'in', 50, 'scrap', $u, 'income');        // অন্য আয়

        $bal = fn (string $k) => $this->ledger->balance($this->coa->get($k));
        $this->assertSame(1050.0, $bal('cash'));
        $this->assertSame(-1000.0, $bal('bank'));
        $this->assertSame(500.0, $bal('capital'));
        $this->assertSame(-200.0, $bal('drawings')); // ইকুইটি হিসাব: ডেবিট (মালিক নিলেন) = মাইনাস
        $this->assertSame(50.0, $bal('other_income'));
        $this->assertSame(300.0, $this->ledger->balance($this->coa->forExpenseCategory($cat)));
        // খরচটা Expenses তালিকায়ও আছে
        $this->assertSame(1, Expense::where('expense_category_id', $cat->id)->where('amount', 300)->count());
        // ড্রয়ারের হিসাব আগের মতো
        $this->assertSame(1050.0, $pos->summary($s->fresh())['expected']);

        // কারণ ছাড়া খরচ হয় না / ভুল কারণ চলে না
        $this->expectException(\RuntimeException::class);
        $pos->cashMovement($s, 'out', 10, null, $u, 'expense');
    }
}
