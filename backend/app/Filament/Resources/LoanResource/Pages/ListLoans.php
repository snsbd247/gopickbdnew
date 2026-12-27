<?php

namespace App\Filament\Resources\LoanResource\Pages;

use App\Filament\Resources\LoanResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\Loan;
use App\Models\LoanInstalment;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListLoans extends ListRecords
{
    use NrListPage;

    protected static string $resource = LoanResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Loans', 'subtitle' => 'Money the business borrowed. Vouchers are made by themselves.', 'icon' => 'heroicon-o-building-library', 'unit' => 'loans', 'search' => 'Search lender or number...'];
    }

    public function nrCards(): array
    {
        $open = LoanInstalment::whereNull('paid_on');
        $month = (clone $open)->whereDate('due_on', '<=', today()->endOfMonth());

        return [
            ['Loan left', Ui::money((clone $open)->sum('principal')), 'pink', 'heroicon-o-banknotes', null],
            ['Running', Loan::whereNull('closed_at')->count(), 'blue', 'heroicon-o-building-library', 'open'],
            ['To pay this month', Ui::money((clone $month)->sum('principal') + (clone $month)->sum('interest')), 'amber', 'heroicon-o-calendar', null],
            ['Late', $this->nrScope(Loan::query(), 'late')->count(), 'red', 'heroicon-o-clock', 'late'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'late' ? $q->whereHas('instalments', fn ($w) => $w->whereNull('paid_on')->whereDate('due_on', '<', today())) : $q->whereNull('closed_at');
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->with('instalments');
    }

    public function nrSearchColumns(): array
    {
        return ['loan_no', 'lender', 'reference'];
    }
}
