<?php

namespace App\Filament\Pages;

use App\Filament\Support\Ui;
use App\Models\PageView;
use App\Services\Analytics\VisitorStats;
use Filament\Pages\Page;
use Filament\Tables;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/**
 * সাইটের ভিজিটর: আজ, এখন অনলাইন, ইউনিক, পেজ ভিউ, সোর্স, ডিভাইস, টপ পেজ, শীর্ষ IP
 * + পূর্ণ লগ (মালিকের নির্দেশ): কোন IP কোন পেজ, কখন, কোন সোর্স/রেফারার থেকে।
 */
class Visitors extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $navigationIcon = 'heroicon-o-eye';
    protected static ?string $title = 'Visitors';
    protected static string $view = 'filament.pages.visitors';

    public int $days = 30;

    public const SOURCES = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'google' => 'Google', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'direct' => 'Direct / typed', 'search' => 'Other search', 'other' => 'Other sites'];
    public const PAGE_TYPES = ['home' => 'Home', 'product' => 'Product', 'category' => 'Category', 'landing' => 'Landing page', 'checkout' => 'Cart / checkout', 'thank_you' => 'Order placed', 'other' => 'Other'];

    public static function canAccess(): bool
    {
        return \App\Support\Modules::enabled('visitors') && \App\Support\Permissions::canOpen(static::class);
    }

    public function setDays(int $days): void
    {
        $this->days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $this->resetTable();
    }

    public function stats(): VisitorStats
    {
        return new VisitorStats($this->days);
    }

    /** শীর্ষ IP-তে ক্লিক → লগ সেই IP দিয়ে ছাঁকা */
    public function filterIp(string $ip): void
    {
        $this->tableSearch = $ip;
        $this->resetPage();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Visitor log')
            ->description('Every page view: which IP opened which page, when, and where they came from. Kept for 180 days.')
            ->query(fn () => PageView::query()->where('created_at', '>=', now()->subDays($this->days - 1)->startOfDay()))
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->searchPlaceholder('Search IP or page...')
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Time')->sortable()->html()
                    ->formatStateUsing(fn ($state, PageView $r) => new HtmlString(e($r->created_at->format('M j, h:i:s A')).'<span class="nr-sub-line muted">'.e($r->created_at->diffForHumans()).'</span>')),
                Tables\Columns\TextColumn::make('ip')->label('IP address')->searchable()->placeholder('— (old)')->copyable()
                    ->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('path')->label('Page')->searchable()->html()
                    ->formatStateUsing(fn ($state, PageView $r) => new HtmlString('<a class="nr-od-link" href="'.e(url($r->path)).'" target="_blank" rel="noopener">'.e($r->path).'</a>'
                        .'<span class="nr-sub-line muted">'.e(self::PAGE_TYPES[$r->page_type] ?? $r->page_type).'</span>')),
                Tables\Columns\TextColumn::make('source')->label('Source')->html()
                    ->formatStateUsing(fn ($state, PageView $r) => new HtmlString(Ui::pill(self::SOURCES[$r->source] ?? ucfirst((string) $r->source), match ($r->source) {
                        'facebook', 'instagram' => 'blue', 'google', 'search' => 'green', 'direct' => 'gray', default => 'violet',
                    })->toHtml().($r->referrer_host || $r->utm_campaign
                        ? '<span class="nr-sub-line muted">'.e(collect([$r->referrer_host, $r->utm_campaign ? 'campaign: '.$r->utm_campaign : null])->filter()->implode(' · ')).'</span>' : ''))),
                Tables\Columns\TextColumn::make('device')->label('Device')->html()
                    ->formatStateUsing(fn ($state, PageView $r) => new HtmlString(e(ucfirst((string) $r->device)).'<span class="nr-sub-line muted">'.e(collect([$r->browser, $r->os])->filter()->implode(' · ') ?: '—').'</span>')),
                Tables\Columns\TextColumn::make('locale')->label('Lang')->formatStateUsing(fn ($state) => $state === 'bn' ? 'বাংলা' : ($state ? 'English' : '—'))->visibleFrom('2xl'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('source')->options(self::SOURCES),
                Tables\Filters\SelectFilter::make('page_type')->label('Page type')->options(self::PAGE_TYPES),
                Tables\Filters\SelectFilter::make('device')->options(['mobile' => 'Mobile', 'tablet' => 'Tablet', 'desktop' => 'Desktop']),
                Tables\Filters\Filter::make('ordered')->label('Visitors who placed an order')
                    ->query(fn (Builder $query) => $query->whereIn('session_id', PageView::query()->where('page_type', 'thank_you')->select('session_id'))),
            ])
            ->actions([
                Tables\Actions\Action::make('journey')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('This visit (all pages in order)')
                    ->modalHeading(fn (PageView $r) => 'Visit from '.($r->ip ?: 'unknown IP'))->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (PageView $r) => view('filament.partials.visit-journey', [
                        'first' => $r,
                        'views' => PageView::where('session_id', $r->session_id)->orderBy('created_at')->orderBy('id')->limit(200)->get(),
                        'ipViews' => $r->ip ? PageView::where('ip', $r->ip)->count() : null,
                    ])),
                Tables\Actions\Action::make('sameIp')->iconButton()->icon('heroicon-o-funnel')->color('gray')->tooltip('Show only this IP')
                    ->visible(fn (PageView $r) => (bool) $r->ip)
                    ->action(fn (PageView $r, $livewire) => $livewire->filterIp($r->ip)),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
