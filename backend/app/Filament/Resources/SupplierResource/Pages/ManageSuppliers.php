<?php

namespace App\Filament\Resources\SupplierResource\Pages;

use App\Filament\Resources\SupplierResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Resources\PurchaseResource;
use App\Models\Purchase;
use App\Models\Supplier;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন (ধাপ ২) */
class ManageSuppliers extends ManageRecords
{
    use NrListPage;

    protected static string $resource = SupplierResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Suppliers', 'subtitle' => 'Who you buy from, how much you bought and what you still owe', 'icon' => 'heroicon-o-building-office-2', 'unit' => 'suppliers', 'search' => 'Search by name, phone, contact...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Ledger', 'icon' => 'heroicon-o-book-open', 'url' => \App\Filament\Pages\Ledgers\SupplierLedger::getUrl()],
            ['label' => 'Purchases', 'icon' => 'heroicon-o-shopping-bag', 'url' => PurchaseResource::getUrl()],
            ['label' => 'Add Supplier', 'icon' => 'heroicon-o-plus', 'action' => 'create', 'solid' => true],
        ];
    }

    private function withDue(Builder $q): Builder
    {
        return $q->whereHas('purchases', fn ($p) => $p->where('status', Purchase::RECEIVED)->whereRaw(Purchase::DUE_SQL.' > 0.009'));
    }

    public function nrCards(): array
    {
        $received = Purchase::where('status', Purchase::RECEIVED);

        return [
            ['Total Suppliers', Supplier::count(), 'pink', 'heroicon-o-building-office-2', null],
            ['Active', Supplier::where('is_active', true)->count(), 'green', 'heroicon-o-check-circle', 'active'],
            ['With Due', $this->withDue(Supplier::query())->count(), 'red', 'heroicon-o-exclamation-triangle', 'due'],
            ['Total Due', Ui::money((clone $received)->selectRaw('coalesce(sum('.Purchase::DUE_SQL.'), 0) as d')->value('d')), 'amber', 'heroicon-o-banknotes', 'due'],
            ['Bought (Month)', Ui::money((clone $received)->where('purchase_date', '>=', now()->startOfMonth())->sum('total')), 'purple', 'heroicon-o-calendar-days', null],
            ['Inactive', Supplier::where('is_active', false)->count(), 'blue', 'heroicon-o-pause-circle', 'inactive'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'active' => $q->where('is_active', true),
            'inactive' => $q->where('is_active', false),
            'due' => $this->withDue($q),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['status' => ['All Status', ['active' => 'Active', 'inactive' => 'Inactive']], 'due' => ['Due: All', ['due' => 'Has due']]];
    }

    public function nrApply(Builder $q): Builder
    {
        if ($s = $this->fv('status')) {
            $this->nrScope($q, $s);
        }
        if ($this->fv('due')) {
            $this->withDue($q);
        }

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'phone', 'contact_person', 'email'];
    }
}
