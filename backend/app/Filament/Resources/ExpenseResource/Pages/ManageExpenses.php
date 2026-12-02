<?php

namespace App\Filament\Resources\ExpenseResource\Pages;

use App\Filament\Resources\ExpenseResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use Filament\Actions;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন (ধাপ ২) */
class ManageExpenses extends ManageRecords
{
    use NrListPage;

    protected static string $resource = ExpenseResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Expenses', 'subtitle' => 'Ads, packaging, salary, rent — used for the profit report', 'icon' => 'heroicon-o-receipt-percent', 'unit' => 'expenses', 'search' => 'Search by note or reference...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Categories', 'icon' => 'heroicon-o-tag', 'url' => \App\Filament\Resources\ExpenseCategoryResource::getUrl()],
            ['label' => 'Add Expense', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    public function createAction(): Actions\CreateAction
    {
        return Actions\CreateAction::make()->mutateFormDataUsing(fn (array $data) => $data + ['created_by' => auth()->id()]);
    }

    public function nrCards(): array
    {
        $sum = fn ($from, $to) => (float) Expense::whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])->sum('amount');
        $m0 = now()->startOfMonth();
        $top = Expense::where('expense_date', '>=', $m0->toDateString())->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->groupBy('expense_categories.name')->selectRaw('expense_categories.name n, sum(amount) s')->orderByDesc('s')->first();
        $month = $sum($m0, now());

        return [
            ['This Month', Ui::money($month), 'pink', 'heroicon-o-calendar-days', 'month'],
            ['Last Month', Ui::money($sum(now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth())), 'purple', 'heroicon-o-calendar', 'last_month'],
            ['This Year', Ui::money($sum(now()->startOfYear(), now())), 'blue', 'heroicon-o-chart-bar', 'year'],
            ['Entries (Month)', Expense::where('expense_date', '>=', $m0->toDateString())->count(), 'green', 'heroicon-o-document-text', 'month'],
            ['Top Category', $top ? $top->n : '—', 'amber', 'heroicon-o-tag', null],
            ['Avg / Day', Ui::money($month / max(1, now()->day)), 'red', 'heroicon-o-arrow-trending-up', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $this->dateFrom($card, 'expense_date', $q);

        return $q;
    }

    public function nrFilters(): array
    {
        return [
            'category' => ['All Categories', ExpenseCategory::orderBy('name')->pluck('name', 'id')->all()],
            'method' => ['All Methods', Expense::METHODS],
            'date' => ['Any time', ['today' => 'Today', 'month' => 'This month', 'last_month' => 'Last month', '30d' => 'Last 30 days', 'year' => 'This year']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('category'), fn ($q, $v) => $q->where('expense_category_id', $v));
        $q->when($this->fv('method'), fn ($q, $v) => $q->where('method', $v));
        $this->dateFrom($this->fv('date'), 'expense_date', $q);

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['note', 'reference'];
    }

    protected function dateFrom(?string $v, string $col, Builder $q): void
    {
        [$from, $to] = match ($v) {
            'month' => [now()->startOfMonth(), now()->endOfDay()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            '30d' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            'year' => [now()->startOfYear(), now()->endOfDay()],
            'today' => [now()->startOfDay(), now()->endOfDay()],
            default => [null, null],
        };
        $q->when($from, fn ($q) => $q->whereBetween($col, [$from, $to]));
    }
}
