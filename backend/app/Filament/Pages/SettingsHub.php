<?php

namespace App\Filament\Pages;

use App\Filament\Resources\BlockedEntryResource;
use App\Filament\Resources\DeliveryZoneResource;
use App\Filament\Resources\PageResource;
use Filament\Pages\Page;

/** Settings — সব সেটিংস এক জায়গায় (স্যাম্পলের একক "Settings" মেনু) */
class SettingsHub extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $title = 'Settings';
    protected static ?string $slug = 'settings';
    protected static string $view = 'filament.pages.settings-hub';

    public static function canAccess(): bool
    {
        return \App\Support\Permissions::canOpen(static::class);
    }

    /** @return array<int, array{string, string, string, string, bool}> [শিরোনাম, বিবরণ, আইকন, URL, দেখা যাবে] */
    public function cards(): array
    {
        $super = (bool) auth()->user()?->isSuperAdmin();
        $online = \App\Support\SalesChannels::online(); // শুধু দোকান হলে অনলাইনের কার্ড নেই

        return array_values(array_filter([
            ['General', 'Shop name, phone, WhatsApp, address, social links', 'heroicon-o-building-storefront', GeneralSettings::getUrl(), true],
            ['Payment & messaging', 'bKash, SMS, WhatsApp, couriers, fraud check, Facebook Pixel', 'heroicon-o-key', IntegrationSettings::getUrl(), $super],
            ['Delivery charges', 'Inside / outside Dhaka charges and free delivery limit', 'heroicon-o-truck', DeliveryZoneResource::getUrl(), $online],
            ['Homepage', 'Popular categories, products and category sections on the homepage', 'heroicon-o-home-modern', HomepageSettings::getUrl(), $online],
            ['Theme colors', 'Website colours: buttons, top bar, footer, badges', 'heroicon-o-swatch', ThemeSettings::getUrl(), true],
            ['Modules', 'Turn modules on or off for this shop (developer only)', 'heroicon-o-puzzle-piece', ModuleSettings::getUrl(), ModuleSettings::canAccess()],
            ['Subscription', 'Plan, expiry date, grace days and payment details (developer only)', 'heroicon-o-credit-card', SubscriptionSettings::getUrl(), SubscriptionSettings::canAccess()],
            ['Backup', 'Nightly backup status and a locked copy in Google Drive', 'heroicon-o-cloud-arrow-up', BackupSettings::getUrl(), BackupSettings::canAccess()],
            ['Offline sync', 'Branch computers that keep working without internet and sync automatically', 'heroicon-o-arrow-path', OfflineSync::getUrl(), OfflineSync::canAccess()],
            ['POS', 'Receipt paper and message, cashier discount limit, due (credit) sales, counters', 'heroicon-o-calculator', Pos\PosSettings::getUrl(), Pos\PosSettings::canAccess()],
            ['Marketplace', 'Vendor commission, holding days, minimum withdrawal, vendor sign-up', 'heroicon-o-building-storefront', MarketplaceSettings::getUrl(), MarketplaceSettings::canAccess()],
            ['Pages', 'About, policies, terms, FAQ', 'heroicon-o-document-text', PageResource::getUrl(), $online],
            ['Blocklist', 'Blocked phone numbers and IPs', 'heroicon-o-no-symbol', BlockedEntryResource::getUrl(), $online],
        ], fn ($c) => $c[4]));
    }
}
