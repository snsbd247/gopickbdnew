<?php

namespace App\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use Illuminate\Http\Request;

/**
 * বিক্রির পথ (plan.md §১৪.গ — ব্যবসার ধরন): অনলাইন স্টোর (`storefront`) আর POS (`pos`)।
 * অনলাইন স্টোর বন্ধ থাকলে নিচের অনলাইন-শুধু অ্যাডমিন অংশ মেনুতে লুকায় আর URL খুললে 404 (BlockOfflineChannel)।
 * ডাটা মোছা হয় না — আবার চালু করলে সব ফিরে আসে।
 */
class SalesChannels
{
    /** অনলাইন স্টোর ছাড়া যেগুলোর কোনো কাজ নেই */
    public const ONLINE_ONLY = [
        Resources\ShipmentResource::class,
        Resources\RiderResource::class,
        Pages\Rider\MyDeliveries::class,
        Pages\AppPush::class,
        Resources\PaymentResource::class,
        Resources\IncompleteOrderResource::class,
        Resources\BannerResource::class,
        Resources\ReviewResource::class,
        Resources\NewsletterSubscriberResource::class,
        Resources\DeliveryZoneResource::class,
        Resources\PageResource::class,
        Resources\BlockedEntryResource::class,
        Resources\LandingPageResource::class,
        Pages\HomepageSettings::class,
        Pages\Visitors::class,
    ];

    public static function online(): bool
    {
        return Modules::enabled('storefront');
    }

    public static function pos(): bool
    {
        return Modules::enabled('pos');
    }

    /** শুধু POS (অনলাইন বন্ধ) */
    public static function posOnly(): bool
    {
        return ! self::online();
    }

    /** @param class-string $class */
    public static function blocked(string $class): bool
    {
        return ! self::online() && in_array($class, self::ONLINE_ONLY, true);
    }

    /** অনলাইন বন্ধ থাকলে এই অ্যাডমিন route খোলা যাবে না */
    public static function blockedRequest(Request $request): bool
    {
        if (self::online()) {
            return false;
        }
        $names = [Resources\OrderResource::getRouteBaseName().'.create'];
        foreach (self::ONLINE_ONLY as $class) {
            $names[] = is_subclass_of($class, \Filament\Resources\Resource::class)
                ? $class::getRouteBaseName().'.*'
                : $class::getRouteName();
        }

        return $request->routeIs(...$names);
    }
}
