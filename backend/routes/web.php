<?php

use App\Http\Controllers\Admin\InvoiceController;
use App\Http\Controllers\SpaController;
use Illuminate\Support\Facades\Route;

// বিকাশ পেমেন্ট শেষে ফেরা (ব্রাউজার রিডাইরেক্ট)
Route::get('/payments/bkash/callback', [\App\Http\Controllers\PaymentController::class, 'bkashCallback'])->name('payments.bkash.callback');
// মডিউল more_gateways (v1.34.0) — SSLCommerz ব্রাউজার দিয়ে POST করে, তাই CSRF-মুক্ত (bootstrap/app.php)
Route::match(['get', 'post'], '/payments/sslcommerz/return/{result}', [\App\Http\Controllers\PaymentController::class, 'sslcommerzReturn'])
    ->whereIn('result', ['success', 'fail', 'cancel'])->middleware('throttle:60,1')->name('payments.sslcommerz.return');
Route::post('/payments/sslcommerz/ipn', [\App\Http\Controllers\PaymentController::class, 'sslcommerzIpn'])->middleware('throttle:120,1')->name('payments.sslcommerz.ipn');
Route::get('/payments/nagad/callback', [\App\Http\Controllers\PaymentController::class, 'nagadCallback'])->middleware('throttle:60,1')->name('payments.nagad.callback');

// SEO + ক্যাটালগ ফিড (SPA catch-all-এর আগে)
Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots']);
Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap']);
Route::get('/llms.txt', [\App\Http\Controllers\SeoController::class, 'llms']);
// IndexNow key ফাইল (Bing ইত্যাদি যাচাই করে)
Route::get('/{key}.txt', [\App\Http\Controllers\SeoController::class, 'indexNowKey'])->where('key', '[a-f0-9]{32}');
Route::get('/feeds/facebook.csv', [\App\Http\Controllers\SeoController::class, 'facebookFeed'])->middleware('throttle:30,1');
// Customer app (PWA) — v1.31.0: manifest, service worker (রুট scope), আইকন, অফলাইন পাতা (মডিউল বন্ধ = 404)
// session ছাড়া: ব্রাউজার এগুলো নিজে থেকে চায়, তখন অন্য ফর্মের একবারের বার্তা ("No job found") খরচ হয়ে যেত
Route::withoutMiddleware([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\View\Middleware\ShareErrorsFromSession::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])->group(function () {
Route::get('/manifest.webmanifest', [\App\Http\Controllers\PwaController::class, 'manifest']);
Route::get('/sw.js', [\App\Http\Controllers\PwaController::class, 'serviceWorker']);
Route::get('/pwa-icon-{size}.png', [\App\Http\Controllers\PwaController::class, 'icon'])->whereNumber('size');
Route::get('/offline', [\App\Http\Controllers\PwaController::class, 'offline']);
});
// Android অ্যাপ (TWA, v1.41.0): Digital Asset Links
Route::get('/.well-known/assetlinks.json', [\App\Http\Controllers\PwaController::class, 'assetLinks']);

// সাবস্ক্রিপশন (v1.38.0): মেয়াদ শেষের পেজ; অ্যাডমিনের প্রিন্ট/রসিদও মেয়াদ শেষে বন্ধ (Developer ছাড়া)
Route::get('/subscription-expired', [\App\Http\Controllers\SubscriptionController::class, 'expired'])->name('subscription.expired');
Route::post('/subscription-expired/logout', [\App\Http\Controllers\SubscriptionController::class, 'logout'])->name('subscription.logout');

// দুই ধাপের লগইন (v1.49.0)
Route::get('/admin/two-step', [\App\Http\Controllers\TwoFactorController::class, 'show'])->name('two-factor.challenge');
Route::post('/admin/two-step', [\App\Http\Controllers\TwoFactorController::class, 'verify'])->middleware('throttle:20,1')->name('two-factor.verify');

Route::middleware([\App\Http\Middleware\EnsureSubscription::class, \App\Http\Middleware\EnsureTwoFactor::class])->group(function () {
    // অ্যাডমিন: প্রিন্টযোগ্য ইনভয়েস (?ids=1,2,3)
    Route::get('/admin/invoices', InvoiceController::class)->name('admin.invoices');
    // বাইরের ব্যাকআপ: Google Drive যুক্ত করা (v1.49.0)
    Route::get('/admin/backup/google', [\App\Http\Controllers\Admin\BackupGoogleController::class, 'start'])->name('backup.google.start');
    Route::get('/admin/backup/google/callback', [\App\Http\Controllers\Admin\BackupGoogleController::class, 'callback'])->name('backup.google.callback');
    // Multi-branch: উপরের "শাখা বাছাই"
    Route::post('/admin/branch', \App\Http\Controllers\Admin\BranchSwitchController::class)->name('admin.branch.switch');
    // বারকোড লেবেল (ফেজ ১১): ?items=12:2,15-7:3
    Route::get('/admin/labels', \App\Http\Controllers\Admin\LabelController::class)->name('admin.labels');
    Route::get('/admin/shelves/print', \App\Http\Controllers\Admin\ShelfLabelController::class)->name('admin.shelves.print');
    Route::get('/admin/serials/print', \App\Http\Controllers\Admin\SerialLabelController::class)->name('admin.serials.print');
    Route::get('/admin/print/{type}/{id}', \App\Http\Controllers\Admin\PrintController::class)
        ->whereIn('type', ['purchase', 'expense', 'payment', 'voucher', 'payslip', 'payroll', 'mushak63'])->whereNumber('id')->name('admin.print');
    // স্যালারি শিট (v1.43.0): A4 landscape / ?format=xlsx|csv
    Route::get('/admin/hr/salary-sheet/{run}', \App\Http\Controllers\Admin\SalarySheetController::class)->whereNumber('run')->name('admin.salary-sheet');

    // মাসের হাজিরা (v1.54.0): A4 landscape / ?format=xlsx
    Route::get('/admin/hr/attendance-month', \App\Http\Controllers\Admin\AttendancePrintController::class)->name('admin.attendance.month');

    // গিফট কার্ড প্রিন্ট (?ids=1,2,3) — মডিউল gift_cards
    Route::get('/admin/gift-cards/print', \App\Http\Controllers\Admin\GiftCardPrintController::class)->name('admin.gift-cards.print');

    // MIS রিপোর্টের A4 প্রিন্ট / PDF (?cat=&r=&from=&to=)
    Route::get('/admin/mis-reports/print', \App\Http\Controllers\Admin\MisPrintController::class)->name('admin.mis.print');
    // প্রোডাক্টের Stock movement: A4 প্রিন্ট / CSV / Excel (টেবিলের ফিল্টার সহ, v1.39.0)
    Route::get('/admin/products/{product}/stock-movement/print', \App\Http\Controllers\Admin\StockMovementPrintController::class)
        ->whereNumber('product')->name('admin.stock-movement.print');

    // POS (মালিকের অনুরোধ 2026-12-03): রসিদ আর শিফটের Z-রিপোর্ট
    Route::get('/admin/sales/receipt/{order}', [\App\Http\Controllers\Admin\SalesPrintController::class, 'receipt'])->whereNumber('order')->name('admin.sales.receipt');
    Route::get('/admin/pos/receipt/{order}', [\App\Http\Controllers\Admin\PosPrintController::class, 'receipt'])->whereNumber('order')->name('admin.pos.receipt');
    Route::get('/admin/pos/invoice/{order}', [\App\Http\Controllers\Admin\PosPrintController::class, 'invoice'])->whereNumber('order')->name('admin.pos.invoice');
    // Sales-এর A4 ইনভয়েস (মডিউল store_sales, v1.35.0)
    Route::get('/admin/sales/invoice/{order}', [\App\Http\Controllers\Admin\SalesPrintController::class, 'invoice'])->whereNumber('order')->name('admin.sales.invoice');
    Route::get('/admin/quotations/{id}/print', [\App\Http\Controllers\QuotationController::class, 'print'])->whereNumber('id')->name('admin.quotations.print');
    Route::get('/admin/purchase-orders/{id}/print', [\App\Http\Controllers\PurchaseOrderController::class, 'print'])->whereNumber('id')->name('admin.purchase-orders.print');
    Route::get('/admin/repairs/{id}/slip', [\App\Http\Controllers\RepairController::class, 'slip'])->whereNumber('id')->name('admin.repairs.slip');
    Route::get('/admin/repairs/{id}/bill', [\App\Http\Controllers\RepairController::class, 'bill'])->whereNumber('id')->name('admin.repairs.bill');
    Route::get('/admin/garage/cards/{id}/print/{what}', [\App\Http\Controllers\GarageController::class, 'print'])->whereNumber('id')->whereIn('what', ['card', 'workshop', 'estimate', 'bill', 'gate'])->name('admin.garage.print'); // v1.50.0
    Route::get('/admin/garage/photos/{id}', [\App\Http\Controllers\GarageController::class, 'photo'])->whereNumber('id')->name('admin.garage.photo');
    Route::get('/admin/pharmacy/prescriptions/{id}/photo', [\App\Http\Controllers\Admin\PharmacyController::class, 'photo'])->whereNumber('id')->name('admin.pharmacy.photo'); // v1.51.0
    Route::get('/admin/pharmacy/register', [\App\Http\Controllers\Admin\PharmacyController::class, 'register'])->name('admin.pharmacy.register');
    Route::get('/admin/pharmacy/returns/{id}/print', [\App\Http\Controllers\Admin\PharmacyController::class, 'companyReturn'])->whereNumber('id')->name('admin.pharmacy.return');
    Route::get('/admin/members/{id}/card', \App\Http\Controllers\Admin\MemberCardController::class)->whereNumber('id')->name('admin.members.card'); // v1.51.0
    Route::get('/admin/emi/{id}/print', [\App\Http\Controllers\Admin\EmiController::class, 'paper'])->whereNumber('id')->name('admin.emi.print');
    Route::get('/admin/emi/{id}/file/{i}', [\App\Http\Controllers\Admin\EmiController::class, 'file'])->whereNumber(['id', 'i'])->name('admin.emi.file');
    Route::get('/admin/contracts/{id}/print', [\App\Http\Controllers\Admin\ContractPrintController::class, 'contract'])->whereNumber('id')->name('admin.contracts.print');
    Route::get('/admin/contracts/bills/{id}/print', [\App\Http\Controllers\Admin\ContractPrintController::class, 'bill'])->whereNumber('id')->name('admin.contracts.bill');
    Route::get('/admin/rentals/{id}/print', \App\Http\Controllers\Admin\RentalPrintController::class)->whereNumber('id')->name('admin.rentals.print'); // v1.52.0
    Route::get('/admin/recruitment/applicants/{id}/cv', \App\Http\Controllers\Admin\ApplicantCvController::class)->whereNumber('id')->name('admin.applicants.cv');
    Route::get('/admin/inbox/file/{message}/{i}', \App\Http\Controllers\Admin\SocialMediaController::class)->whereNumber(['message', 'i'])->name('admin.inbox.file'); // v1.48.0
    Route::get('/admin/fixed-assets/register', \App\Http\Controllers\Admin\AssetRegisterController::class)->name('admin.assets.register'); // ?on=&format=xlsx (v1.46.0)
    // v1.36.0: মানি রিসিট (MR-) / সাপ্লায়ার ভাউচার (PV-), সাপ্লায়ারকে মাল ফেরত, কাস্টমার/সাপ্লায়ারের স্টেটমেন্ট (?from&to&format=csv)
    Route::get('/admin/payments/receipt/{no}', [\App\Http\Controllers\Admin\PartyPrintController::class, 'receipt'])->where('no', '[A-Za-z0-9\-]+')->name('admin.payments.receipt');
    Route::get('/admin/purchase-returns/{id}/print', [\App\Http\Controllers\Admin\PartyPrintController::class, 'purchaseReturn'])->whereNumber('id')->name('admin.purchase-returns.print');
    Route::get('/admin/statement/{type}/{id}', [\App\Http\Controllers\Admin\PartyPrintController::class, 'statement'])->whereIn('type', ['customer', 'supplier'])->whereNumber('id')->name('admin.statement');
    Route::get('/admin/pos/shift/{session}/print', [\App\Http\Controllers\Admin\PosPrintController::class, 'shift'])->whereNumber('session')->name('admin.pos.shift');

    // ভেন্ডরের স্টেটমেন্ট (ফেজ ১৫) — অ্যাডমিন বা সেই ভেন্ডর নিজে
    Route::get('/marketplace/statement/{vendor}', \App\Http\Controllers\Admin\VendorStatementController::class)
        ->whereNumber('vendor')->name('marketplace.statement');
});

/*
| /admin → Filament (প্যানেল প্রোভাইডার নিজে রাউট রেজিস্টার করে)
| /api   → routes/api.php
| বাকি সব পাথ → React স্টোরফ্রন্ট (SPA) + সার্ভার-সাইড meta tag
*/
// Quotation (মডিউল quotations): কাস্টমারের পাতা — দেখা, Accept / Reject
Route::get('/q/{token}', [\App\Http\Controllers\QuotationController::class, 'show'])->where('token', '[A-Za-z0-9]{20,40}')->middleware('throttle:60,1')->name('quotation.show');
Route::post('/q/{token}', [\App\Http\Controllers\QuotationController::class, 'answer'])->where('token', '[A-Za-z0-9]{20,40}')->middleware('throttle:10,1,quote-answer');
// মেরামতের অবস্থা (মডিউল repairs)
Route::get('/job/{token}', [\App\Http\Controllers\RepairController::class, 'show'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:60,1');
Route::post('/job/{token}', [\App\Http\Controllers\GarageController::class, 'answer'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:10,1,job-answer'); // গ্যারেজ: এস্টিমেটের উত্তর
// অ্যাপয়েন্টমেন্ট বুকিং (মডিউল appointments, v1.50.0)
Route::get('/book', [\App\Http\Controllers\BookingController::class, 'form'])->middleware('throttle:60,1');
Route::post('/book', [\App\Http\Controllers\BookingController::class, 'store'])->middleware(['throttle:10,1,book', 'throttle:40,60,book-hour']); // আলাদা prefix: পাতা দেখার গোনা আর পাঠানোর গোনা যেন না মেশে
Route::get('/book/verify', [\App\Http\Controllers\BookingController::class, 'code'])->middleware('throttle:60,1');
Route::post('/book/verify', [\App\Http\Controllers\BookingController::class, 'verify'])->middleware('throttle:10,1,book-verify');
Route::get('/a/{token}', [\App\Http\Controllers\BookingController::class, 'show'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:60,1');
Route::post('/a/{token}', [\App\Http\Controllers\BookingController::class, 'cancel'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:10,1,book-cancel');
Route::get('/repair', [\App\Http\Controllers\RepairController::class, 'form'])->middleware('throttle:60,1');
Route::post('/repair', [\App\Http\Controllers\RepairController::class, 'find'])->middleware('throttle:10,1,repair-find');
// চাকরির বিজ্ঞপ্তি আর আবেদন (মডিউল recruitment, v1.52.0)
Route::get('/jobs', [\App\Http\Controllers\JobsController::class, 'index'])->middleware('throttle:60,1');
Route::get('/jobs/{slug}', [\App\Http\Controllers\JobsController::class, 'show'])->where('slug', '[a-z0-9\-]+')->middleware('throttle:60,1');
Route::post('/jobs/{slug}', [\App\Http\Controllers\JobsController::class, 'apply'])->where('slug', '[a-z0-9\-]+')->middleware(['throttle:10,1,jobs', 'throttle:20,60,jobs-hour']);
// অফারের SMS বন্ধ করা (মডিউল sms_campaigns, v1.51.0)
Route::get('/stop/{code}', [\App\Http\Controllers\SmsStopController::class, 'show'])->where('code', '[A-Za-z0-9]{8}')->middleware('throttle:60,1');
Route::post('/stop/{code}', [\App\Http\Controllers\SmsStopController::class, 'stop'])->where('code', '[A-Za-z0-9]{8}')->middleware('throttle:10,1,sms-stop');
// সাপ্লায়ারের জন্য purchase order (মডিউল purchase_orders)
Route::get('/po/{token}', [\App\Http\Controllers\PurchaseOrderController::class, 'show'])->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1');
// ডেলিভারির পর ফিডব্যাক (মডিউল feedback)
Route::get('/r/{token}', [\App\Http\Controllers\FeedbackController::class, 'show'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:60,1');
Route::post('/r/{token}', [\App\Http\Controllers\FeedbackController::class, 'store'])->where('token', '[A-Za-z0-9]{12}')->middleware('throttle:10,1,feedback');
// ছোট লিংক (Abandoned carts-এর SMS): /p/{id} → /product/{slug}
Route::get('/p/{product}', [SpaController::class, 'shortProduct'])->whereNumber('product')->name('short.product');
Route::get('/l/{page}', [SpaController::class, 'shortLanding'])->whereNumber('page')->name('short.landing');

Route::get('/{path?}', SpaController::class)
    ->where('path', '^(?!api|admin|vendor|marketplace/|livewire|iclock/|filament|storage|payments/|sanctum|app/|build/|css/|js/|fonts/|images/|up$).*$')
    ->name('spa');
