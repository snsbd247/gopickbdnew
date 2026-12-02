<?php

namespace App\Filament\Pages;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\Accounting\AccountingException;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use App\Support\Modules;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

/**
 * শুরুর ব্যালেন্স (ফেজ ১০): হিসাব চালুর দিনে ক্যাশ, ব্যাংক, স্টক, দেনা-পাওনা কত ছিল।
 * পার্থক্য যায় "Opening balance equity"-তে। আবার সেভ করলে আগের opening এন্ট্রি বদলে যায় (লক না থাকলে)।
 */
class OpeningBalances extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-flag';
    protected static ?string $title = 'Opening balances';
    protected static ?string $slug = 'accounting/opening-balances';
    protected static string $view = 'filament.pages.general-settings';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return Modules::enabled('accounting') && (bool) auth()->user()?->isSuperAdmin();
    }

    private function current(): ?JournalEntry
    {
        return JournalEntry::where('type', 'opening')->where('is_reversed', false)->with('lines')->latest('id')->first();
    }

    public function mount(): void
    {
        app(ChartOfAccounts::class)->ensure();
        $e = $this->current();
        $equity = app(ChartOfAccounts::class)->get('opening_equity')->id;
        $this->form->fill([
            'date' => $e?->entry_date?->toDateString() ?? now()->startOfMonth()->toDateString(),
            'lines' => $e ? $e->lines->where('account_id', '!=', $equity)->map(fn ($l) => [
                'account_id' => $l->account_id, 'amount' => (float) $l->debit ?: (float) $l->credit,
            ])->values()->all() : [],
        ]);
    }

    public function form(Form $form): Form
    {
        $opts = Account::postable()->whereIn('type', ['asset', 'liability', 'equity'])->where('system_key', '!=', 'opening_equity')
            ->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()])->all();

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Balances on the day you start using the books')
                ->description('Enter what you had (cash, bKash, bank, stock value, money couriers owe you) and what you owed (suppliers, loans). Each amount is in the account\'s normal direction — the difference goes to "Opening balance equity".')
                ->schema([
                    Forms\Components\DatePicker::make('date')->label('Start date')->required()->native(false),
                    Forms\Components\Repeater::make('lines')->label('')->columns(3)->addActionLabel('Add account')->reorderable(false)->schema([
                        Forms\Components\Select::make('account_id')->label('Account')->options($opts)->searchable()->required()->distinct()->columnSpan(2),
                        Forms\Components\TextInput::make('amount')->numeric()->minValue(0)->required()->prefix('৳'),
                    ]),
                ]),
        ]);
    }

    public function save(Ledger $ledger, ChartOfAccounts $coa): void
    {
        $state = $this->form->getState();
        $lines = [];
        $net = 0.0; // ডেবিট − ক্রেডিট
        foreach ($state['lines'] ?? [] as $l) {
            $a = Account::find($l['account_id']);
            $amt = round((float) $l['amount'], 2);
            if (! $a || $amt <= 0) {
                continue;
            }
            $debit = $a->isDebitNature();
            $lines[] = ['account' => $a, 'debit' => $debit ? $amt : 0, 'credit' => $debit ? 0 : $amt, 'memo' => 'Opening balance'];
            $net += $debit ? $amt : -$amt;
        }
        if (abs($net) > 0.004) {
            $lines[] = ['account' => $coa->get('opening_equity'), 'debit' => $net < 0 ? -$net : 0, 'credit' => $net > 0 ? $net : 0];
        }

        try {
            DB::transaction(function () use ($ledger, $lines, $state) {
                if ($old = $this->current()) {
                    if ($ledger->isLocked($old->entry_date)) {
                        throw new AccountingException('Opening balances are in a locked period and cannot be changed.');
                    }
                    $old->delete();
                }
                if (count($lines) >= 2) {
                    $ledger->post($state['date'], $lines, ['type' => 'opening', 'narration' => 'Opening balances']);
                }
            });
            Notification::make()->title('Opening balances saved')->success()->send();
        } catch (AccountingException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
