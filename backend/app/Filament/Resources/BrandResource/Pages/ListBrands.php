<?php

namespace App\Filament\Resources\BrandResource\Pages;

use App\Filament\Resources\BrandResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Brand;
use App\Models\Product;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন (ধাপ ২) */
class ListBrands extends ListRecords
{
    use NrListPage;

    protected static string $resource = BrandResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Brands', 'subtitle' => 'Product brands shown on product pages and in the catalog feed', 'icon' => 'heroicon-o-tag', 'unit' => 'brands', 'search' => 'Search by brand name...'];
    }

    public function nrCards(): array
    {
        return [
            ['Total Brands', Brand::count(), 'pink', 'heroicon-o-tag', null],
            ['Active', Brand::where('is_active', true)->count(), 'green', 'heroicon-o-check-circle', 'active'],
            ['With Products', Brand::has('products')->count(), 'blue', 'heroicon-o-cube', 'used'],
            ['No Products', Brand::doesntHave('products')->count(), 'amber', 'heroicon-o-archive-box-x-mark', 'unused'],
            ['Inactive', Brand::where('is_active', false)->count(), 'red', 'heroicon-o-eye-slash', 'inactive'],
            ['Products Branded', Product::whereNotNull('brand_id')->count(), 'purple', 'heroicon-o-squares-2x2', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'active' => $q->where('is_active', true),
            'inactive' => $q->where('is_active', false),
            'used' => $q->has('products'),
            'unused' => $q->doesntHave('products'),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return ['status' => ['All Status', ['active' => 'Active', 'inactive' => 'Inactive']]];
    }

    public function nrApply(Builder $q): Builder
    {
        return ($s = $this->fv('status')) ? $this->nrScope($q, $s) : $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name', 'slug'];
    }
}
