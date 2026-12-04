<?php

namespace App\Filament\Pages;

use App\Models\Account;
use App\Services\Accounting\AccountingReports as Reports;
use App\Support\Modules;
use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** হিসাবের রিপোর্ট (ফেজ ১০): Ledger · Cash book · Trial balance · Profit & Loss · Balance sheet · Aging */
class AccountingReports extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $title = 'Accounting reports';
    protected static ?string $slug = 'accounting/reports';
    protected static string $view = 'filament.pages.accounting-reports';
    protected static bool $shouldRegisterNavigation = false;

    public const REPORTS = [
        'pl' => 'Profit & Loss', 'bs' => 'Balance sheet', 'tb' => 'Trial balance', 'ledger' => 'Ledger',
        'cash' => 'Cash / bank book', 'aging' => 'Receivable & payable',
    ];

    #[Url]
    public string $r = 'pl';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    #[Url]
    public ?int $account = null;

    public static function canAccess(): bool
    {
        return Modules::enabled('accounting') && \App\Support\Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        app(\App\Services\Accounting\ChartOfAccounts::class)->ensure();
        $this->r = array_key_exists($this->r, self::REPORTS) ? $this->r : 'pl';
        $this->from ??= Reports::fiscalYearStart()->toDateString();
        $this->to ??= now()->toDateString();
        if (in_array($this->r, ['ledger', 'cash'], true) && ! $this->account) {
            $this->account = Account::postable()->when($this->r === 'cash', fn ($q) => $q->where('is_cash_bank', true))->orderBy('code')->value('id');
        }
    }

    public function updatedR(): void
    {
        if (in_array($this->r, ['ledger', 'cash'], true)) {
            $a = $this->account ? Account::find($this->account) : null;
            if (! $a || ($this->r === 'cash' && ! $a->is_cash_bank)) {
                $this->account = Account::postable()->when($this->r === 'cash', fn ($q) => $q->where('is_cash_bank', true))->orderBy('code')->value('id');
            }
        }
    }

    public function preset(string $p): void
    {
        [$f, $t] = match ($p) {
            'month' => [now()->startOfMonth(), now()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'fy' => [Reports::fiscalYearStart(), now()],
            'last_fy' => [Reports::fiscalYearStart()->subYear(), Reports::fiscalYearStart()->subDay()],
            default => [now()->startOfDay(), now()],
        };
        $this->from = $f->toDateString();
        $this->to = $t->toDateString();
    }

    public function data(): array
    {
        $s = app(Reports::class);
        $acc = $this->account ? Account::find($this->account) : null;

        return match ($this->r) {
            'bs' => $s->balanceSheet($this->to),
            'tb' => $s->trialBalance($this->to),
            'ledger', 'cash' => $acc ? $s->ledger($acc, $this->from, $this->to) + ['acc' => $acc] : [],
            'aging' => ['receivable' => $s->receivableAging(), 'payable' => $s->payableAging()],
            default => $s->profitLoss($this->from, $this->to),
        };
    }

    public function accountOptions(): array
    {
        return Account::postable()->when($this->r === 'cash', fn ($q) => $q->where('is_cash_bank', true))->orderBy('code')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
    }
}
