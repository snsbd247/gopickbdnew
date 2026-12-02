<?php

namespace App\Filament\Vendor\Resources\ProductResource\Pages;

use App\Filament\Support\NrListPage;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\ProductResource;
use App\Models\Product;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListProducts extends ListRecords
{
    use NrListPage;

    protected static string $resource = ProductResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'My products', 'subtitle' => CurrentVendor::approved() ? 'Add products — the shop checks each one before it goes on the website' : 'Your shop is waiting for approval — you can add products after that', 'icon' => 'heroicon-o-cube', 'unit' => 'products', 'search' => 'Search name or SKU...'];
    }

    public function nrCards(): array
    {
        $q = fn () => Product::where('vendor_id', CurrentVendor::id());

        return [
            ['All products', $q()->count(), 'pink', 'heroicon-o-cube', null],
            ['On website', $q()->where('approval_status', 'approved')->where('status', Product::STATUS_ACTIVE)->count(), 'green', 'heroicon-o-globe-alt', 'live'],
            ['Waiting approval', $q()->where('approval_status', 'pending')->count(), 'amber', 'heroicon-o-clock', 'pending'],
            ['Sent back', $q()->where('approval_status', 'rejected')->count(), 'red', 'heroicon-o-x-circle', 'rejected'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'live' => $q->where('approval_status', 'approved')->where('status', Product::STATUS_ACTIVE),
            'pending', 'rejected' => $q->where('approval_status', $card),
            default => $q,
        };
    }

    public function nrSearchColumns(): array
    {
        return ['name->en', 'name->bn', 'sku'];
    }
}
