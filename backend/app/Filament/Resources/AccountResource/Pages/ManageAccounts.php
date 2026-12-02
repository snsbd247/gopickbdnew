<?php

namespace App\Filament\Resources\AccountResource\Pages;

use App\Filament\Resources\AccountResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Services\Accounting\ChartOfAccounts;
use App\Services\Accounting\Ledger;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManageAccounts extends ManageRecords
{
    use NrListPage;

    protected static string $resource = AccountResource::class;

    public function mount(): void
    {
        app(ChartOfAccounts::class)->ensure();
        parent::mount();
    }

    public function nrMeta(): array
    {
        return ['title' => 'Chart of accounts', 'subtitle' => 'Every account used in the books — add one per bKash number or bank account', 'icon' => 'heroicon-o-book-open', 'unit' => 'accounts', 'search' => 'Search by code or name...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Vouchers', 'icon' => 'heroicon-o-document-text', 'url' => \App\Filament\Resources\JournalEntryResource::getUrl()],
            ['label' => 'Reports', 'icon' => 'heroicon-o-chart-bar', 'url' => \App\Filament\Pages\AccountingReports::getUrl()],
            ['label' => 'Add Account', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        $t = app(Ledger::class)->totals();
        $all = Account::postable()->get();
        $sum = fn (string $type) => $all->where('type', $type)->sum(fn ($a) => Ledger::natural($a, $t));
        $cash = $all->where('is_cash_bank', true)->sum(fn ($a) => Ledger::natural($a, $t));

        return [
            ['Cash & bank', Ui::money($cash), 'green', 'heroicon-o-banknotes', 'cash'],
            ['Assets', Ui::money($sum('asset')), 'blue', 'heroicon-o-building-library', 'asset'],
            ['Liabilities', Ui::money($sum('liability')), 'amber', 'heroicon-o-scale', 'liability'],
            ['Equity', Ui::money($sum('equity')), 'purple', 'heroicon-o-user', 'equity'],
            ['Income', Ui::money($sum('income')), 'pink', 'heroicon-o-arrow-trending-up', 'income'],
            ['Expenses', Ui::money($sum('expense')), 'red', 'heroicon-o-arrow-trending-down', 'expense'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'cash' ? $q->where('is_cash_bank', true) : $q->where('type', $card);
    }

    public function nrFilters(): array
    {
        return [
            'type' => ['All types', Account::TYPES],
            'state' => ['Active & inactive', ['active' => 'Active only', 'inactive' => 'Inactive only']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('type'), fn ($q, $v) => $q->where('type', $v));
        $q->when($this->fv('state'), fn ($q, $v) => $q->where('is_active', $v === 'active'));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['code', 'name'];
    }
}
