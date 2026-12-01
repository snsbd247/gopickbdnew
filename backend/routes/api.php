<?php

use App\Http\Controllers\Api\Storefront\CatalogController;
use App\Http\Controllers\Api\Storefront\CheckoutController;
use App\Http\Controllers\Api\Storefront\NewsletterController;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

/*
| স্টোরফ্রন্ট (React) API। অ্যাডমিন Filament-এ — এখানে কোনো অ্যাডমিন API নেই।
| সব রেসপন্স ?lang=en|bn অনুযায়ী অনুবাদ হয়।
*/
Route::middleware([SetLocale::class, 'throttle:api'])->group(function () {
    Route::get('bootstrap', [CatalogController::class, 'bootstrap']);
    Route::get('home', [CatalogController::class, 'home']);
    Route::get('products', [CatalogController::class, 'products']);
    Route::get('products/{slug}', [CatalogController::class, 'product']);
    Route::get('categories/{slug}', [CatalogController::class, 'category']);
    Route::get('pages/{slug}', [CatalogController::class, 'page']);

    Route::post('newsletter', [NewsletterController::class, 'subscribe'])->middleware('throttle:newsletter');

    // কার্ট ও চেকআউট (ফেজ ২)
    Route::get('checkout/config', [CheckoutController::class, 'config']);
    Route::post('cart/quote', [CheckoutController::class, 'quote'])->middleware('throttle:quote');
    Route::post('checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout');
    Route::get('orders/{orderNo}/summary', [CheckoutController::class, 'summary']);
});
