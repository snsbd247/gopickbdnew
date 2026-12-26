<?php

namespace Tests\Feature;

use App\Filament\Pages\BankReconciliation as Page;
use App\Models\Account;
use App\Models\BankLineMatch;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\Accounting\BankReconciliation;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Support\Modules;
use App\Support\SheetReader;
use App\Support\SimpleXlsx;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/** Bank reconciliation (মডিউল bank_recon, plan.md §১৪.ট-৯) */
class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private User $mgr;

    private Account $bank;

    private const CSV = "City Bank Ltd,,,,\nAccount: 1234,,,,\nTransaction Date,Particulars,Withdrawal,Deposit,Balance\n"
        ."01/12/2026,Opening balance,,,\"10,000.00\"\n02/12/2026,Cash deposit,,\"5,000.00\",\"15,000.00\"\n05/12/2026,CHQ 1021 Karim,\"3,000.00\",,\"12,000.00\"\n"
        ."10/12/2026,SMS charge,115.00,,\"11,885.00\"\n20/12/2026,Card settlement,,\"980.00\",\"12,865.00\"\nTotal,,\"3,115.00\",\"5,980.00\",\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Modules::save(['bank_recon' => true, 'accounting' => true]);
        $this->mgr = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $this->mgr->assignRole(User::ROLE_MANAGER);
        $this->travelTo('2026-12-27 10:00');
        $this->bank = app(ChartOfAccounts::class)->get('bank');
    }

    /** ব্যাংকে + হলে টাকা ঢোকে */
    private function book(string $date, float $amount, string $other = 'other_income', string $text = 'x'): JournalEntry
    {
        $v = abs($amount);

        return app(Ledger::class)->post($date, [['account' => $this->bank, 'debit' => $amount > 0 ? $v : 0, 'credit' => $amount > 0 ? 0 : $v],
            ['account' => app(ChartOfAccounts::class)->get($other), 'debit' => $amount > 0 ? 0 : $v, 'credit' => $amount > 0 ? $v : 0]], ['narration' => $text]);
    }

    private function upload(string $csv = self::CSV, string $name = 'dec.csv')
    {
        return Livewire::actingAs($this->mgr, 'web')->test(Page::class)->set('file', UploadedFile::fake()->createWithContent($name, $csv));
    }

    private function bankLine(string $like): BankStatementLine
    {
        return BankStatementLine::where('description', 'like', "%$like%")->sole();
    }

    public function test_upload_guess_columns_match_and_balance_report(): void
    {
        $this->book('2026-11-01', 10000, 'capital', 'Before');
        $dep = $this->book('2026-12-01', 5000, 'other_income', 'Deposit');
        $this->book('2026-12-07', -3000, 'supplier_payable', 'Karim');
        $this->book('2026-12-26', -700, 'supplier_payable', 'Cheque not cashed'); // স্টেটমেন্টের পরে
        $this->book('2026-12-18', -500, 'supplier_payable', 'Cheque on the way');

        $t = $this->upload()->assertHasNoErrors()->assertSee('4 lines')->assertSet('closing', '12865')->assertSet('map.out', '2')->assertSet('map.mode', 'two')->call('import')->assertNotified('4 lines added, 2 matched');
        $this->assertSame($dep->lines->firstWhere('account_id', $this->bank->id)->id, $this->bankLine('Cash deposit')->matches->sole()->journal_line_id);

        $s = app(BankReconciliation::class)->summary($this->bank);
        $this->assertEquals([12865, 11500, 865, -500, 0], [$s['bank'], $s['book'], $s['bank_open']->sum('amount'), $s['book_open']->sum('amount'), $s['gap']]);
        $t->assertSee('SMS charge')->assertSee('Cheque on the way')->assertDontSee('Cheque not cashed');

        // একই ফাইল আবার: নতুন লাইন নেই; কলাম মনে আছে
        $this->upload()->assertSet('map.in', '3')->call('import')->assertNotified('0 lines added, 0 matched');
        $this->assertSame(4, BankStatementLine::count());
    }

    public function test_one_click_charge_other_entry_match_with_difference_and_undo(): void
    {
        $card = $this->book('2026-12-15', 1000, 'other_income', 'Card sales');
        $t = $this->upload()->call('import');
        $t->call('quick', $this->bankLine('SMS charge')->id);
        $this->assertEquals(115, app(Ledger::class)->balance(app(ChartOfAccounts::class)->get('bank_charges')));

        $capital = app(ChartOfAccounts::class)->get('capital')->id;
        $t->callAction('entry', ['account_id' => $capital, 'text' => 'Owner put money'], ['line' => $this->bankLine('Cash deposit')->id])->assertHasNoActionErrors();
        $this->assertSame(['receipt', '2026-12-02', 'Owner put money'], [($e = JournalEntry::latest('id')->first())->type, $e->entry_date->toDateString(), $e->narration]);

        // ১০০০-এর কার্ড, ব্যাংকে ৯৮০ — বাকি ২০ ফি
        $line = $card->lines->firstWhere('account_id', $this->bank->id)->id;
        $set = $this->bankLine('Card settlement');
        $t->callAction('match', ['lines' => [(string) $line], 'diff' => null], ['line' => $set->id]);
        $this->assertSame(0, $set->matches()->count());
        $t->unmountAction()->callAction('match', ['lines' => [(string) $line], 'diff' => app(ChartOfAccounts::class)->get('bank_charges')->id], ['line' => $set->id])->assertHasNoActionErrors();
        $this->assertSame(2, $set->matches()->count());
        $this->assertEquals(135, app(Ledger::class)->balance(app(ChartOfAccounts::class)->get('bank_charges')));
        $this->assertSame(1, app(BankReconciliation::class)->summary($this->bank)['bank_open']->count()); // শুধু চেক

        $t->call('unmatch', $set->id);
        $this->assertSame(0, $set->matches()->count());

        // মিলে যাওয়া ভাউচার মুছলে মিলও যায়
        app(Ledger::class)->delete($e);
        $this->assertSame(0, $this->bankLine('Cash deposit')->matches()->count());
    }

    public function test_reversed_entries_edited_voucher_and_nearest_date(): void
    {
        $e = $this->book('2026-12-03', 700);
        app(Ledger::class)->reverse($e, 'mistake', '2026-12-04');
        $far = $this->book('2026-12-08', -3000);
        $near = $this->book('2026-12-05', -3000);
        $late = $this->book('2026-12-14', -115); // ৪ দিন — অটো নয়
        $this->upload()->call('import')->assertNotified('4 lines added, 1 matched');
        $svc = app(BankReconciliation::class);
        $this->assertSame($near->lines->firstWhere('account_id', $this->bank->id)->id, BankLineMatch::sole()->journal_line_id);
        $this->assertSame([$far->id, $late->id], $svc->bookOpen($this->bank, '2026-12-01', '2026-12-31')->pluck('entry_id')->all());

        // মেলানো ভাউচারের টাকা বদলালে মিল আর থাকে না
        app(Ledger::class)->update($near, '2026-12-05', [['account' => $this->bank, 'credit' => 2900], ['account' => app(ChartOfAccounts::class)->get('other_income'), 'debit' => 2900]], null);
        $this->assertSame(4, $svc->summary($this->bank)['bank_open']->count());
    }

    public function test_xlsx_one_amount_column_and_bad_files(): void
    {
        $x = SimpleXlsx::build([['Date', 'Details', 'Type', 'Amount'], ['2026-12-01', 'Sale', 'Received', 500], ['2026-12-02', 'Fee', 'Payment', 12.5]]);
        $this->upload($x, 'bkash.xlsx')->assertHasNoErrors()->assertSet('map.mode', 'one')->assertSet('map.type', '2')->call('import');
        $this->assertSame([500.0, -12.5], BankStatementLine::orderBy('id')->pluck('amount')->all());
        $this->assertNull(BankStatement::sole()->closing_balance);
        $this->get('/admin/accounting/bank-reconciliation')->assertOk()->assertSee('no balance in the statement');

        $this->upload('hello', 'a.pdf')->assertHasErrors('file');
        $this->upload('PKnot a zip', 'b.xlsx')->assertHasErrors('file');
        $this->upload("a,b\n1,2", 'c.csv')->assertSee('No transaction found')->call('import')->assertNotified('Choose the date column.');
        $this->assertSame(1, BankStatement::count());
    }

    public function test_reading_dates_and_numbers(): void
    {
        $d = fn ($v, $o = 'dmy') => BankReconciliation::date($v, $o)?->toDateString();
        $this->assertSame(['2026-04-03', '2026-03-04', '2026-12-27', '2026-12-05', '2026-12-05', '2026-12-05', '2026-12-05', '2026-12-05', null, null, null],
            [$d('03/04/2026'), $d('03/04/2026', 'mdy'), $d('27-12-26 10:22 AM'), $d('2026-12-05'), $d('05-Dec-2026'), $d('5 Dec 26'), $d('Dec 5, 2026'), $d('46361'), $d('Total'), $d('31/02/2026'), $d('')]);
        $n = fn ($v) => BankReconciliation::number($v);
        $this->assertSame([1234.5, -500.0, -500.0, -500.0, 500.0, 500.0, null, null], [$n('1,234.50'), $n('(500)'), $n('-500'), $n('500.00Dr'), $n('৳ 500'), $n('500.00 Cr'), $n('-'), $n('')]);
        $f = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($f, "\xEF\xBB\xBFDate;Amount\n01/12/2026;5\n;\n");
        $this->assertSame([['Date', 'Amount'], ['01/12/2026', '5']], SheetReader::rows($f, 'csv'));
        unlink($f);
    }

    public function test_access_delete_and_locked_books(): void
    {
        $t = $this->upload()->call('import');
        app(\App\Services\Settings\SettingsRepository::class)->set(Ledger::LOCK_KEY, '2026-12-31');
        $n = JournalEntry::count();
        $t->call('quick', $this->bankLine('SMS charge')->id)->assertNotified();
        $this->assertSame([$n, 0], [JournalEntry::count(), BankLineMatch::count()]);
        $t->callAction('deleteStatement', [], ['id' => BankStatement::sole()->id]);
        $this->assertSame(0, BankStatementLine::count());

        $cash = app(ChartOfAccounts::class)->get('cash')->id;
        $this->assertArrayNotHasKey($cash, app(BankReconciliation::class)->accounts());
        Livewire::test(Page::class, ['account' => $cash])->assertSet('account', $this->bank->id);
        $op = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $op->assignRole(User::ROLE_ORDER_STAFF);
        $this->actingAs($op)->get('/admin/accounting/bank-reconciliation')->assertForbidden();
        Modules::save(['bank_recon' => false]);
        $this->actingAs($this->mgr)->get('/admin/accounting/bank-reconciliation')->assertForbidden();
        $this->expectException(RuntimeException::class);
        SheetReader::rows(__FILE__, 'xls');
    }
}
