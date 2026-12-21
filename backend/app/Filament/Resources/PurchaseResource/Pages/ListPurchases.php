<?php

namespace App\Filament\Resources\PurchaseResource\Pages;

use App\Filament\Resources\PurchaseResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Filament\Resources\SupplierResource;
use App\Models\Purchase;
use App\Models\Supplier;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন (ধাপ ২) */
class ListPurchases extends ListRecords
{
    use NrListPage;

    protected static string $resource = PurchaseResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Purchases', 'subtitle' => 'Stock bought from suppliers — receive to add stock, track what you owe', 'icon' => 'heroicon-o-shopping-bag', 'unit' => 'purchases', 'search' => 'Search by PO number or supplier...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Suppliers', 'icon' => 'heroicon-o-building-office-2', 'url' => SupplierResource::getUrl()],
            ['label' => 'New Purchase', 'icon' => 'heroicon-o-plus', 'url' => PurchaseResource::getUrl('create'), 'solid' => true],
        ];
    }

    public function nrCards(): array
    {
        $received = Purchase::where('status', Purchase::RECEIVED);

        return [
            ['Total Purchases', Purchase::count(), 'pink', 'heroicon-o-shopping-bag', null],
            ['This Month', Ui::money((clone $received)->where('purchase_date', '>=', now()->startOfMonth())->sum('total')), 'purple', 'heroicon-o-calendar-days', 'month'],
            ['Pending', Purchase::whereIn('status', [Purchase::DRAFT, Purchase::ORDERED])->count(), 'blue', 'heroicon-o-clock', 'pending'],
            ['Received', (clone $received)->count(), 'green', 'heroicon-o-inbox-arrow-down', 'received'],
            ['Total Due', Ui::money((clone $received)->selectRaw('coalesce(sum('.\App\Models\Purchase::DUE_SQL.'), 0) as d')->value('d')), 'red', 'heroicon-o-banknotes', 'due'],
            ['Suppliers', Supplier::where('is_active', true)->count(), 'amber', 'heroicon-o-building-office-2', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'month' => $q->where('status', Purchase::RECEIVED)->where('purchase_date', '>=', now()->startOfMonth()),
            'pending' => $q->whereIn('status', [Purchase::DRAFT, Purchase::ORDERED]),
            'received' => $q->where('status', Purchase::RECEIVED),
            'due' => $q->where('status', Purchase::RECEIVED)->whereRaw(Purchase::DUE_SQL.' > 0.009'),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All Status', Purchase::STATUSES],
            'supplier' => ['All Suppliers', Supplier::orderBy('name')->pluck('name', 'id')->all()],
            'date' => ['Any time', ['today' => 'Today', 'month' => 'This month', 'last_month' => 'Last month', '30d' => 'Last 30 days', 'year' => 'This year']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('supplier'), fn ($q, $v) => $q->where('supplier_id', $v));
        $this->dateFrom($this->fv('date'), 'purchase_date', $q);

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['purchase_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('purchase_no', 'like', $like)->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', $like)->orWhere('phone', 'like', $like)));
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
