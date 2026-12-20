<?php

namespace App\Filament\Resources\WarrantyClaimResource\Pages;

use App\Filament\Resources\WarrantyClaimResource;
use App\Filament\Support\NrListPage;
use App\Models\WarrantyClaim;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListWarrantyClaims extends ListRecords
{
    use NrListPage;

    protected static string $resource = WarrantyClaimResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Warranty claims', 'subtitle' => 'Faulty products brought back by customers — repair, replace or send to the supplier', 'icon' => 'heroicon-o-wrench-screwdriver', 'unit' => 'claims', 'search' => 'Search claim no., customer, phone...'];
    }

    public function nrButtons(): array
    {
        return \App\Support\Permissions::can('warranty', 'create')
            ? [['label' => 'New claim (warranty check)', 'icon' => 'heroicon-o-plus', 'url' => \App\Filament\Pages\WarrantyCheck::getUrl(), 'solid' => true]]
            : [];
    }

    public function nrCards(): array
    {
        $q = fn () => WarrantyClaim::query();

        return [
            ['Open', $q()->whereIn('status', [WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING])->count(), 'blue', 'heroicon-o-inbox', 'open'],
            ['With supplier', $q()->where('status', WarrantyClaim::AT_SUPPLIER)->count(), 'purple', 'heroicon-o-truck', 'supplier'],
            ['Ready for customer', $q()->where('status', WarrantyClaim::READY)->count(), 'green', 'heroicon-o-check-circle', 'ready'],
            ['This month', $q()->where('created_at', '>=', now()->startOfMonth())->count(), 'amber', 'heroicon-o-calendar-days', 'month'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'open' => $q->whereIn('status', [WarrantyClaim::RECEIVED, WarrantyClaim::CHECKING]),
            'supplier' => $q->where('status', WarrantyClaim::AT_SUPPLIER),
            'ready' => $q->where('status', WarrantyClaim::READY),
            'month' => $q->where('created_at', '>=', now()->startOfMonth()),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['status' => ['All statuses', WarrantyClaim::STATUSES]];
    }

    public function nrApply(Builder $q): Builder
    {
        return $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
    }

    public function nrSearchColumns(): array
    {
        return ['claim_no', 'name', 'phone'];
    }
}
