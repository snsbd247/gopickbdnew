<?php

namespace App\Filament\Resources\LandingPageResource\Pages;

use App\Filament\Resources\LandingPageResource;
use App\Filament\Support\NrListPage;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use App\Models\LandingPage;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/** UI.md §৩.চ — সাধারণ তালিকা ডিজাইন */
class ListLandingPages extends ListRecords
{
    use NrListPage;

    protected static string $resource = LandingPageResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Landing Pages', 'subtitle' => 'Single-product pages for ads, with visits and conversion', 'icon' => 'heroicon-o-document-text', 'unit' => 'landing pages', 'search' => 'Search by title or slug...'];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Create Landing Page', 'icon' => 'heroicon-o-plus', 'url' => LandingPageResource::getUrl('create'), 'solid' => true]];
    }

    public function nrCards(): array
    {
        $since = now()->subDays(29)->startOfDay();
        $visits30 = (int) DB::table('landing_page_visits')->where('date', '>=', $since->toDateString())->sum('visits');
        $orders30 = Order::where('source', Order::SOURCE_LANDING)->where('created_at', '>=', $since)->where('status', '!=', Order::CANCELLED)->count();

        return [
            ['Total Pages', LandingPage::count(), 'pink', 'heroicon-o-document-text', null],
            ['Published', LandingPage::where('status', LandingPage::PUBLISHED)->count(), 'green', 'heroicon-o-globe-alt', 'published'],
            ['Draft', LandingPage::where('status', LandingPage::DRAFT)->count(), 'blue', 'heroicon-o-pencil-square', 'draft'],
            ['Visits Today', (int) DB::table('landing_page_visits')->where('date', today()->toDateString())->sum('visits'), 'purple', 'heroicon-o-eye', null],
            ['Orders (30 days)', $orders30, 'amber', 'heroicon-o-shopping-cart', null],
            ['Conversion (30d)', $visits30 ? round($orders30 / $visits30 * 100, 1).'%' : '—', 'mint', 'heroicon-o-arrow-trending-up', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return in_array($card, [LandingPage::PUBLISHED, LandingPage::DRAFT], true) ? $q->where('status', $card) : $q;
    }

    public function nrFilters(): array
    {
        return [
            'status' => ['All Status', [LandingPage::PUBLISHED => 'Published', LandingPage::DRAFT => 'Draft']],
            'locale' => ['All Languages', ['bn' => 'বাংলা', 'en' => 'English']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('locale'), fn ($q, $v) => $q->where('locale', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['title', 'slug'];
    }
}
