<?php

namespace App\Filament\Resources\CategoryResource\Pages;

use App\Filament\Resources\CategoryResource;
use App\Filament\Support\NrListPage;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Category;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন */
class ListCategories extends ListRecords
{
    use NrListPage;

    protected static string $resource = CategoryResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Categories', 'subtitle' => 'Organise products into main and sub-categories', 'icon' => 'heroicon-o-squares-2x2', 'unit' => 'categories', 'search' => 'Search by name or slug...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Add Category', 'icon' => 'heroicon-o-plus', 'url' => CategoryResource::getUrl('create'), 'solid' => true]];
    }

    public function nrCards(): array
    {
        return [
            ['Total Categories', Category::count(), 'pink', 'heroicon-o-squares-2x2', null],
            ['Main', Category::whereNull('parent_id')->count(), 'purple', 'heroicon-o-folder', 'main'],
            ['Sub-categories', Category::whereNotNull('parent_id')->count(), 'blue', 'heroicon-o-folder-open', 'sub'],
            ['On Homepage', Category::where('show_on_home', true)->count(), 'green', 'heroicon-o-home', 'home'],
            ['Empty', Category::doesntHave('products')->doesntHave('children')->count(), 'amber', 'heroicon-o-archive-box-x-mark', 'empty'],
            ['Hidden', Category::where('is_active', false)->count(), 'red', 'heroicon-o-eye-slash', 'hidden'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'main' => $q->whereNull('parent_id'),
            'sub' => $q->whereNotNull('parent_id'),
            'home' => $q->where('show_on_home', true),
            'empty' => $q->doesntHave('products')->doesntHave('children'),
            'hidden' => $q->where('is_active', false),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'parent' => ['All Parents', Category::whereNull('parent_id')->orderBy('sort')->get()->mapWithKeys(fn ($c) => [$c->id => $c->name])->all()],
            'status' => ['All Status', ['active' => 'Active', 'hidden' => 'Hidden']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        if ($p = $this->fv('parent')) {
            $q->where(fn ($w) => $w->where('categories.id', $p)->orWhere('parent_id', $p));
        }
        match ($this->fv('status')) {
            'active' => $q->where('is_active', true),
            'hidden' => $q->where('is_active', false),
            default => null,
        };

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['name->en', 'name->bn', 'slug'];
    }
}
