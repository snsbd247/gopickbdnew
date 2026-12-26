<?php

use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\Account\AuthController;
use App\Http\Controllers\Api\Storefront\CatalogController;
use App\Http\Controllers\Api\Storefront\TrackController;
use App\Http\Controllers\Api\Storefront\CheckoutController;
use App\Http\Controllers\Api\Storefront\LandingController;
use App\Http\Controllers\Api\Storefront\NewsletterController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

/*
| স্টোরফ্রন্ট (React) API। অ্যাডমিন Filament-এ — এখানে কোনো অ্যাডমিন API নেই।
| সব রেসপন্স ?lang=en|bn অনুযায়ী অনুবাদ হয়।
*/
// অনলাইন স্টোর বন্ধ থাকলে (শুধু POS — plan.md §১৪.গ) পুরো স্টোরফ্রন্ট API 404; webhook নিচে আলাদা, চালু থাকে
Route::middleware([SetLocale::class, 'throttle:api', 'module:storefront'])->group(function () {
    Route::get('bootstrap', [CatalogController::class, 'bootstrap']);
    Route::get('home', [CatalogController::class, 'home']);
    Route::get('products', [CatalogController::class, 'products']);
    Route::get('products/{slug}', [CatalogController::class, 'product']);
    Route::get('categories/{slug}', [CatalogController::class, 'category']);
    Route::get('pages/{slug}', [CatalogController::class, 'page']);

    Route::post('newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:newsletter');
    // Affiliate লিংকে ক্লিক (মডিউল affiliate, v1.44.0)
    Route::post('aff/click', [\App\Http\Controllers\Api\Account\AffiliateController::class, 'click'])->middleware('throttle:visit');

    // কার্ট ও চেকআউট (ফেজ ২)
    Route::get('checkout/config', [CheckoutController::class, 'config']);
    Route::post('cart/quote', [CheckoutController::class, 'quote'])->middleware('throttle:quote');
    Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout');
    Route::get('orders/{orderNo}/summary', [CheckoutController::class, 'summary']);
    Route::post('orders/{orderNo}/pay', [\App\Http\Controllers\PaymentController::class, 'retry'])->middleware('throttle:checkout');

    // ল্যান্ডিং পেজ (ফেজ ৩) — স্টোরের প্রোডাক্ট API থেকে আলাদা
    Route::get('landing/{slug}', [LandingController::class, 'show'])->middleware('module:landing_pages');
    Route::post('visit', \App\Http\Controllers\Api\Storefront\VisitController::class)->middleware('throttle:pageviews');
    Route::post('landing/{slug}/visit', [LandingController::class, 'visit'])->middleware(['module:landing_pages', 'throttle:visit']);
    Route::post('landing/{slug}/quote', [LandingController::class, 'quote'])->middleware(['module:landing_pages', 'throttle:quote']);
    Route::post('landing/{slug}/order', [LandingController::class, 'order'])->middleware(['module:landing_pages', 'throttle:checkout']);
    Route::post('incomplete-order', [LandingController::class, 'incomplete'])->middleware('throttle:incomplete');

    // ওয়ারেন্টি চেক — সিরিয়াল নম্বর দিয়ে (মডিউল serials, v1.33.0)
    Route::get('warranty', [\App\Http\Controllers\Api\Storefront\WarrantyController::class, 'check'])->middleware('throttle:20,1');

    // Customer app (PWA) — push নোটিফিকেশন (v1.31.0)
    Route::prefix('push')->middleware('module:customer_app')->group(function () {
        $c = \App\Http\Controllers\Api\Storefront\PushController::class;
        Route::post('subscribe', [$c, 'subscribe'])->middleware('throttle:20,1');
        Route::post('unsubscribe', [$c, 'unsubscribe'])->middleware('throttle:20,1');
        Route::get('inbox', [$c, 'inbox'])->middleware('throttle:60,1');
    });

    // অর্ডার ট্র্যাকিং (ফেজ ৪)
    Route::post('track', [TrackController::class, 'lookup'])->middleware('throttle:track');
    Route::get('track/{orderNo}', [TrackController::class, 'show']);
    Route::post('orders/{orderNo}/cancel/otp', [TrackController::class, 'cancelOtp'])->middleware('throttle:otp');
    Route::post('orders/{orderNo}/cancel', [TrackController::class, 'cancel'])->middleware('throttle:track');

    // কাস্টমার অ্যাকাউন্ট (ফেজ ৪) — ইমেইল বা ফোন+OTP, Sanctum SPA cookie
    Route::prefix('auth')->middleware('throttle:auth')->group(function () {
        Route::post('otp', [AuthController::class, 'sendOtp'])->middleware('throttle:otp');
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('otp-login', [AuthController::class, 'otpLogin']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('password/otp-reset', [AuthController::class, 'resetWithOtp']);
        Route::post('password/forgot', [AuthController::class, 'forgotEmail']);
        Route::post('password/reset', [AuthController::class, 'resetWithEmail']);
    });

    // লগইন আছে কিনা (গেস্ট হলে user: null — 401 নয়, তাই ব্রাউজার কনসোলে এরর আসে না)
    Route::get('session', [AccountController::class, 'session']);

    Route::middleware(['auth:sanctum', \App\Http\Middleware\EnsureActiveCustomer::class])->prefix('me')->group(function () {
        Route::get('/', [AccountController::class, 'me']);
        Route::put('/', [AccountController::class, 'updateProfile']);
        Route::get('orders', [AccountController::class, 'orders']);
        Route::get('orders/{orderNo}', [AccountController::class, 'order']);
        Route::get('orders/{orderNo}/reorder', [AccountController::class, 'reorder']); // v1.18.0: কার্টে আবার
        Route::get('wallet', [AccountController::class, 'wallet']);
        // ডিলার অ্যাকাউন্ট (মডিউল wholesale, v1.27.0)
        Route::get('dealer', [\App\Http\Controllers\Api\Account\DealerController::class, 'show']);
        Route::post('dealer', [\App\Http\Controllers\Api\Account\DealerController::class, 'apply'])->middleware('throttle:checkout');
        // Affiliate / Reseller (মডিউল affiliate, v1.44.0)
        Route::get('affiliate', [\App\Http\Controllers\Api\Account\AffiliateController::class, 'show']);
        Route::post('affiliate', [\App\Http\Controllers\Api\Account\AffiliateController::class, 'apply'])->middleware('throttle:checkout');
        Route::post('affiliate/account', [\App\Http\Controllers\Api\Account\AffiliateController::class, 'account'])->middleware('throttle:checkout');
        Route::post('affiliate/payout', [\App\Http\Controllers\Api\Account\AffiliateController::class, 'payout'])->middleware('throttle:checkout');
        // সাপোর্ট টিকিট (মডিউল helpdesk, v1.26.0)
        Route::get('tickets', [\App\Http\Controllers\Api\Account\TicketController::class, 'index']);
        Route::post('tickets', [\App\Http\Controllers\Api\Account\TicketController::class, 'store'])->middleware('throttle:checkout');
        Route::get('tickets/{no}', [\App\Http\Controllers\Api\Account\TicketController::class, 'show']);
        Route::post('tickets/{no}', [\App\Http\Controllers\Api\Account\TicketController::class, 'update'])->middleware('throttle:checkout');
        // সাবস্ক্রিপশন (মডিউল preorder, v1.25.0)
        Route::get('subscriptions', [\App\Http\Controllers\Api\Account\SubscriptionController::class, 'index']);
        Route::post('orders/{orderNo}/subscribe', [\App\Http\Controllers\Api\Account\SubscriptionController::class, 'store'])->middleware('throttle:checkout');
        Route::post('subscriptions/{id}', [\App\Http\Controllers\Api\Account\SubscriptionController::class, 'update'])->whereNumber('id')->middleware('throttle:checkout');
        Route::post('wallet/convert-points', [AccountController::class, 'convertPoints'])->middleware('throttle:checkout');
        Route::post('wallet/gift-card', [AccountController::class, 'redeemGiftCard'])->middleware('throttle:5,1'); // v1.24.0 — অনুমানে কোড খোঁজা ঠেকাতে মিনিটে ৫
        Route::post('orders/{orderNo}/returns', [AccountController::class, 'requestReturn'])->middleware('throttle:checkout');
        Route::post('orders/{orderNo}/cancel/otp', [AccountController::class, 'cancelOrderOtp'])->middleware('throttle:otp');
        Route::post('orders/{orderNo}/cancel', [AccountController::class, 'cancelOrder'])->middleware('throttle:checkout');
        Route::get('addresses', [AccountController::class, 'addresses']);
        Route::post('addresses', [AccountController::class, 'saveAddress']);
        Route::put('addresses/{address}', [AccountController::class, 'saveAddress']);
        Route::delete('addresses/{address}', [AccountController::class, 'deleteAddress']);
        Route::get('wishlist', [AccountController::class, 'wishlist']);
        Route::post('wishlist/sync', [AccountController::class, 'syncWishlist']);
    });
});

// Steadfast webhook — ফেজ ৬ (Bearer token যাচাই)
Route::post('webhooks/steadfast', \App\Http\Controllers\Webhook\SteadfastWebhookController::class);
// Pathao webhook — v1.16.2 (X-PATHAO-Signature = webhook secret)
Route::post('webhooks/pathao', \App\Http\Controllers\Webhook\PathaoWebhookController::class);
// মডিউল more_couriers (v1.34.0): RedX
Route::post('webhooks/courier/{courier}', \App\Http\Controllers\Webhook\CourierWebhookController::class)->whereIn('courier', ['redx'])->middleware('throttle:120,1');
// অটো কলের ফল — v1.22.0 (X-Webhook-Token = Settings-এর গোপন token)
Route::match(['get', 'post'], 'webhooks/auto-call', \App\Http\Controllers\Webhook\AutoCallWebhookController::class)->middleware('throttle:120,1');

// WhatsApp webhook (Meta) — ফেজ ৫ (রেট লিমিট গ্রুপের বাইরে)
Route::get('webhooks/whatsapp', [\App\Http\Controllers\Webhook\WhatsAppWebhookController::class, 'verify']);
Route::post('webhooks/whatsapp', [\App\Http\Controllers\Webhook\WhatsAppWebhookController::class, 'handle']);
// Facebook Page + Instagram-এর মেসেজ (মডিউল social_inbox, v1.48.0)
Route::get('webhooks/meta', [\App\Http\Controllers\Webhook\MetaWebhookController::class, 'verify']);
Route::post('webhooks/meta', [\App\Http\Controllers\Webhook\MetaWebhookController::class, 'handle']);

// অফলাইন সিংক (plan.md §১৪.ছ) — শাখার কম্পিউটার ↔ এই সাইট। pair ছাড়া সব রুটে device token।
Route::prefix('sync')->middleware('module:offline_sync')->group(function () {
    $c = \App\Http\Controllers\Api\SyncController::class;
    Route::post('pair', [$c, 'pair'])->middleware('throttle:10,1');
    Route::middleware('throttle:600,1')->group(function () use ($c) {
        Route::get('ping', [$c, 'ping']);
        Route::post('push', [$c, 'push']);
        Route::get('pull', [$c, 'pull']);
        Route::get('begin', [$c, 'begin']);
        Route::get('snapshot', [$c, 'snapshot']);
        Route::get('stock', [$c, 'stock']);
    });
});
