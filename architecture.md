# architecture.md — টেকনিক্যাল আর্কিটেকচার

> **শেষ আপডেট:** 2026-12-28 (v1.56.0: `payments:recheck`, private ব্যাকআপ zip, live-check-এ কাজের সারি। v1.55.1–৩: `Storefront\FirstPaint`, `Media\SmallImage`, নিজেদের ফন্ট, §৯। v1.55.0: `media:webp`, `ImageOptimizer::shareable()`। v1.54.0: `AttendanceMonth`, `/admin/hr/attendance-month`। v1.53.0: `ImageOptimizer::storeUpload()`, `Permissions::NOTES`, `deploy/branch-pc/stop-server.ps1`। v1.52.0: `Crm\Crm`, `Budget\Budgets`, `Loans\Loans`, `Fleet\Fleet`, `Recruitment\Recruitment`, `Rentals\Rentals`, পাবলিক `/jobs`। v1.51.0: `Pharmacy\*`, `Membership\Membership`, `Emi\Emi`, `Campaigns\Campaigns`, `Support\PrivateUploads`, queue `low`। v1.50.0: `Garage\*`, `Appointments\Appointments`, `Contracts\Contracts`, `Sales\ServiceBill`, `garage:remind`, `appointments:remind`, `contracts:bill`। v1.49.0: `Inventory\Batches`, `Inventory\Locations`, `Security\*`, `Backup\OffsiteBackup`, `backup:check`, প্যাকেজ `bacon/bacon-qr-code`। v1.48.0: `App\Services\Social\*`, `App\Services\Ai\*`, `POST /api/webhooks/meta`, প্যাকেজ `anthropic-ai/sdk`, Graph API v25.0। v1.47.0: `App\Services\Hrm\Roster`, `App\Services\Hrm\Commissions`, job `SendPayslipSms`। v1.46.0: `App\Services\Accounting\FixedAssets`, `App\Services\Accounting\BankReconciliation`, `App\Support\SheetReader`; cron `assets:depreciate`; `/admin/fixed-assets/register`। v1.45.0: `App\Services\Quotation\Quotations`, `App\Services\Feedback\Feedback`, `App\Services\Inventory\PurchaseOrders`, `App\Services\Repair\Repairs`; পাবলিক পাতা `/q/{token}`, `/r/{token}`, `/po/{token}`, `/job/{token}`, `/repair`; cron `feedback:send`; `/api/home`-এ `repair_check`। v1.44.0: `App\Services\Affiliate\Affiliates`, `App\Services\Marketing\Offers` (scoped; `PriceCalculator::quote(..., offers: 'web'|'pos'|null)`), `App\Services\Report\OwnerReport` + job `SendOwnerReport`; এন্ডপয়েন্ট `POST /api/aff/click`, `GET|POST /api/me/affiliate`, `POST /api/me/affiliate/account`, `POST /api/me/affiliate/payout`; `checkout`/`landing order`-এ ঐচ্ছিক `ref`, `ref_at`; `/api/home`-এ `flash`, প্রোডাক্ট কার্ডে `flash`; cron `affiliate:release` (02:15), `owner-report:send` (প্রতি ৫ মিনিট); অ্যাডমিন রুট `marketing/affiliates`, `marketing/affiliate-payouts`, `marketing/offers`; পার্মিশন এরিয়া `affiliates`, `offers`। v1.43.0: `GET /admin/hr/salary-sheet/{run}` (`admin.salary-sheet`, `SalarySheetController`, A4 / `?format=xlsx|csv`, Payroll পার্মিশন); `App\Services\Hrm\TaskService`; `PayrollService::payOne/pay/festivalBonus/summary`; অ্যাডমিন রুট `hr/employees/{record}` (প্রোফাইল), `hr/tasks`, `hr/tasks/{record}`; পার্মিশন এরিয়া `tasks`; সেটিং `general.overtime_auto`/`overtime_min`। v1.42.0: হাজিরা মেশিন — `routes/iclock.php` (web middleware ছাড়া, `bootstrap/app.php` → `then`): `GET|POST /iclock/cdata`, `/iclock/getrequest`, `/iclock/devicecmd` (+ `.aspx`) → `IclockController` (ZKTeco ADMS push); `App\Services\Hrm\{Biometric, ZkClient}` (ZK TCP 4370 pull, pyzk-এর মতো, শুধু পড়া); `biometric:pull` প্রতি ৫ মিনিট → `PullAttendanceDevice` job; `public/.htaccess`-এ `/iclock/` https redirect থেকে বাদ। v1.41.0: Android অ্যাপ (TWA) — `GET /.well-known/assetlinks.json` (`PwaController@assetLinks`, `App\Support\AndroidApp`), সেটিং key `android.customer_package` / `android.staff_package` / `android.fingerprints`; অ্যাপ বানানো `deploy/android/make-apk.mjs` (Bubblewrap, JDK 17, Android SDK build-tools 36.1.0) — সার্ভারে কিছু চলে না; v1.39.3: অ্যাডমিন মেনুর নাম `Brand::adminName()` — সেটিং key `brand.admin_name_mode` / `brand.admin_name`, ভিউ `filament/brand.blade.php`-এ এক লাইনে রাখার ছোট স্ক্রিপ্ট। v1.39.1: job `SendCartSms` (Abandoned carts-এর SMS, ডেমো/Converted বাদ, NotificationLog `template_key=abandoned_cart`, সফল হলে Contacted — updated_at ছাড়া); `IncompleteOrder::smsVars()`; `SmsManager::ready()` (প্রোডাকশনে গেটওয়ে আছে কি না), `parts()`, `plain()`, `isPlain()`; `MessageTemplate::STAFF`/`CART_VARIABLES`/`abandonedCartText()`; নতুন রাউট `short.product` `GET /p/{product}` → `/product/{slug}` (`SpaController@shortProduct`) আর v1.39.2-এ `short.landing` `GET /l/{page}` → `/lp/{slug}` (`SpaController@shortLanding`); `nr-list` লেআউটে ঐচ্ছিক `nrBulk()` (টেবিলের Alpine `mountBulkAction`); Message log-এর Event = `MessageTemplate::label()`। v1.39.0: শুধু ইংরেজি — `SetLocale` সবসময় `en`, `/bn/*` → 301, `Translatable::fallback(en, fallbackAny)` (AppServiceProvider), sitemap/hreflang শুধু ইংরেজি, `lang/bn` আর `frontend/src/i18n/bn.json` বাদ; নতুন রাউট `admin.stock-movement.print` `GET /admin/products/{product}/stock-movement/print?format=csv|xlsx` (`StockMovementPrintController`, EnsureSubscription গ্রুপে, পার্মিশন stock_movements/stock)। v1.38.0: `Support/Subscription`, middleware `EnsureSubscription` (দুই প্যানেলে persistent auth middleware + `/admin/*` প্রিন্ট রাউট গ্রুপ), `SubscriptionController` — রাউট `subscription.expired` (GET `/subscription-expired`, 402), `subscription.logout`; `Filament/Pages/SubscriptionSettings` (`/admin/subscription`), কমান্ড `app:developer`, `app:install --developer-email`; `User::isDeveloper()`, `scopeVisibleToStaff`, `roleLabel()`। v1.37.0: `Services/Sales/{GroupPricing,Cheques}`, `PriceCalculator::quote(group:)`, `PosService::quoteAt(groupId:)`/`sell` (sale_type, cheque, customer_group_id), `ChequeResource`, `CustomerGroupResource`; সিংক MASTER `customer_groups`, `product_group_prices`, BRANCH `cheques`। v1.36.0: `Services/Payments/{CustomerPayments,SupplierPayments}`, `Services/Inventory/PurchaseReturnService`, `AutoPoster::purchaseReturned`, `Filament/Support/{PartyPayment,PurchaseReturnAction,StatementTab}`, `SupplierResource/Pages/ViewSupplier` + RM, Customer RM Sales/Returns/Payments/Statement, `Admin/PartyPrintController` — রাউট `admin.payments.receipt/{no}`, `admin.purchase-returns.print/{id}`, `admin.statement/{customer|supplier}/{id}?from&to&format=csv`; সিংক টেবিল `purchase_returns`, `purchase_return_items`। v1.35.2: env `APP_ADMIN_FOOTER` (অ্যাডমিন ফুটার)। v1.35.1: `Product::serials()`, `ProductResource/RelationManagers/SerialsRelationManager`। v1.35.0: `Services/Product/ProductHistory`, রুট `admin/products/{record}` (ডিটেইলস), ProductResource RelationManagers Sales/Purchases/StockMovements। v1.34.2: রুট `admin/sales/receipt/{order}` (Sales-এর থার্মাল রসিদ); `admin/sales/invoice/{order}` এখন POS-এর বিক্রিও। v1.34.1: নতুন সেটিং key `sales.invoice_terms`, `sales.service_center`, `sales.warranty_hours`; New sale-এর Livewire মেথড `searchProducts/enterCode/addItem/…`। v3.52: More couriers — `RedxDriver`/`PaperflyDriver`/`ECourierDriver`, RedX webhook `/api/webhooks/courier/redx?token=`; More gateways — `Payment/Gateways/*` + `OnlinePayments`, রুট `payments/sslcommerz/return/{result}` (CSRF-মুক্ত), `payments/sslcommerz/ipn`, `payments/nagad/callback`; Sales — `Services/Sales/StoreSales`, `PosService::sell()`, রুট `admin/sales/invoice/{order}`; নতুন সেটিং key `payment.sslcommerz.*`, `payment.nagad.*`, `courier.redx.*`, `courier.paperfly.*`, `courier.ecourier.*`, `sales.number_prefix`, `sales.invoice_footer`। আগে: v3.51: Serial numbers & warranty — `Services/Serial/Serials` (`checkPurchase` → `PurchaseService::receive`, `receiveItem` ← `StockService::receivePurchase`, `generate` (প্রিফিক্স সেটিং, শাখার PC-তে `-B{id}`), `assign`, `missing` ← `CourierManager::send` + `OrderStatusService::change` (admin → shipped/delivered), `startWarranty` ← delivered + POS, `clearWarranty` ← undoDelivery, `releaseOrder` ← `StockService::unsellOrder`, `returnItem` ← `ReturnService::receive`, `checkTransfer`/`moveTransfer` ← ট্রান্সফার, `checkPosLine`/`inStock` ← POS, `audit`, `setCondition`, `addExisting`, `lookup`, `invoiceLines`), `Services/Serial/Warranty` (ক্লেইম: open, checking, toSupplier, backFromSupplier, resolve, replace — স্টক মুভ `warranty`, deliver — `AutoPoster::warrantyCharge`, cancel; SMS job `SendWarrantySms`); পাতা `ProductSerialResource` (`/admin/inventory/serials`), `WarrantyCheck` (`/admin/warranty-check`), `WarrantyClaimResource` (`/admin/warranty-claims`), `SerialReport` (`/admin/serial-report`); স্টিকার `/admin/serials/print?purchase=|ids=` (`SerialLabelController`); API `GET /api/warranty?code=` (`Storefront\WarrantyController`, throttle 20/মিনিট, কাস্টমারের তথ্য নয়), bootstrap-এ `warranty_check`; অনুমতি `serials`, `warranty`; সিংক product_serials BRANCH (wh), serial_events SHARED, warranty_claims ONLINE_ONLY; v3.50: Field sales — `Services/FieldSales/FieldSales` (`routes`, `outlets`, `takeOrder` → `OrderService::place` source `field`, created_by = SR, সেটিং `field.zone_id`/`field.free_delivery`; `noOrder`, `addOutlet`, `setTarget`, `progress`), রোল `sr` + এরিয়া `my_route` (লগইনের পরে `homeUrl` → My route), `sr_routes`, `field_sales`; পাতা `Field\MyRoute` (`/admin/my-route`), `FieldSalesReport` (`/admin/field-sales`), `SrRouteResource` (`/admin/sr-routes`); `Order::SOURCE_FIELD` (অনলাইন সোর্স নয় — স্টক শাখার গুদাম থেকে); সিংক sr_* টেবিল ONLINE_ONLY; v3.49: Customer app / PWA — `PwaController` (`/manifest.webmanifest`, `/sw.js` রুট scope + `Service-Worker-Allowed`, `/pwa-icon-{192|512}.png` GD দিয়ে লোগো থেকে, public ডিস্কে cache, `/offline`; মডিউল বন্ধ = 404), `SpaController` manifest/theme-color/SW রেজিস্টার বসায়, bootstrap-এ `app.push_key`; Web Push নিজে লেখা `Services/Push/WebPush` (VAPID ES256 JWT, openssl দিয়ে — gmp/প্যাকেজ নয়; Windows-এ openssl.cnf খুঁজে নেয়; payload ছাড়া push, হোস্ট allowlist = SSRF বন্ধ), `Services/Push/Push` (subscribe, `orderStatus` — `OrderStatusService` থেকে confirmed/shipped/delivered/cancelled, `campaign`, `inbox`), job `SendPush` (404/410 → মুছে, ৫ বার ব্যর্থ → মুছে); API `POST /api/push/subscribe`, `POST /api/push/unsubscribe`, `GET /api/push/inbox?h=sha256` (`module:customer_app`); service worker push পেলে inbox থেকে লেখা আনে; পাতা `AppPush` (`/admin/app-push`), অনুমতি `app_push`; সিংক push টেবিল ONLINE_ONLY; v3.48b: `EditOrder::handleRecordUpdate` → `OrderItemsEditor::update(…, discount, delivery, zone)` / `updateCharges` (পণ্য না বদলালে স্টকে হাত নেই, `linesEditable` — পুরনো অর্ডার), ফর্মে `lines` রিপিটার, ViewOrder-এর আলাদা বাটন বাদ; v3.48a: `Services/Order/OrderItemsEditor` — অর্ডারের লাইন বদল (Pending/On hold/Confirmed): `unsellOrder` → নতুন লাইন → `sellOrder`, subtotal/VAT/total/COD আবার, পরিশোধিত অংশ ঠিক; `ViewOrder` অ্যাকশন `editProducts`, `Filament/Support/ProductPicker`; v3.48: VAT Mushak — `Services/Vat/Mushak` (`split`: অর্ডারের পণ্যমূল্য/VAT/inclusive, `sales` 6.2 = মাসে delivered_at, `purchases` 6.1 = মাসে received_at, `summary` 9.1, `lines` 6.3-এর লাইনে ভাগ), পাতা `VatMushak` (`/admin/vat-mushak`, `?month=&tab=`, CSV), প্রিন্ট `admin.print` type `mushak63` (অনুমতি orders), সেটিং `mushak.bin`; v3.47: Production / BOM — `Services/Production/Production` (`materialsFor`, `make`: স্টক যাচাই, `StockService::move` production_use/production, weighted-average cost_price), `AutoPoster::productionMade` (Dr Inventory / Cr ক্যাশ-বিকাশ বা Salaries payable), `ProductionRunResource` (`/admin/production`, Make products), প্রোডাক্ট ফর্মে `bomItems` রিপিটার, সিংক `production_runs`, `production_run_items` ONLINE_ONLY; v3.46: Own delivery riders — `Services/Rider/Riders` (delivered/failed/returned/deposit, `cashInHand`), `CourierManager::send(..., 'rider', [rider_id])` বাইরের API ছাড়া, `CourierActions::bulkRider`, রোল `rider` + এরিয়া `my_deliveries` (লগইনের পরে `homeUrl` → My deliveries), `RiderResource` (`/admin/riders`), পাতা `Rider\MyDeliveries` (`/admin/my-deliveries`), `AutoPoster::codSettled` রাইডারের জমা যে মাধ্যমে (cash/bkash…) সেই খাতে, সেটিং `riders.fee`, সিংক `rider_deposits` ONLINE_ONLY; v3.45: Wholesale & dealer — `Services/Wholesale/Wholesale` (`forOrder`: ওয়েবসাইটে শুধু লগইন করা OTP-যাচাই করা ডিলার, ফোন/POS-এ নম্বর দিয়ে, ল্যান্ডিং কখনো নয়; `unitPrice`: ভ্যারিয়েন্ট → পণ্য → ডিফল্ট %; `creditProblem`), `PriceCalculator::quote(..., wholesale)` লাইনে `wholesale`/`retail_price`, `DealerResource` (`/admin/dealers`, ListDealers), API `GET|POST /api/me/dealer`, পণ্যের API-তে `dealer` (শুধু ডিলারকে), সেটিং `wholesale.discount`, `wholesale.min_order`; v3.44: Helpdesk — `Services/Helpdesk/Helpdesk` (open/customerReply/staffReply/assign/setStatus/totals, স্টাফকে database notification), job `SendTicketSms`, `TicketResource` (`/admin/helpdesk`, ListTickets + ViewTicket), API `GET|POST /api/me/tickets`, `GET|POST /api/me/tickets/{no}` (body বা action=close), সিংক `tickets`, `ticket_messages` ONLINE_ONLY; v3.43: Pre-order & subscription — `Services/Order/PreOrders` (`PriceCalculator`-এ স্টক ছাড়া লাইন, quote-এ `preorder`), `Services/Subscription/Subscriptions` (fromOrder/pause/resume/skip/cancel/placeNow/runDue), কমান্ড `subscriptions:run` (দৈনিক ০৭:০০, ক্লাউড), `SubscriptionResource`, API `GET /api/me/subscriptions`, `POST /api/me/orders/{no}/subscribe`, `POST /api/me/subscriptions/{id}` (action), `/api/me/orders/{no}`-এ `can_subscribe`, প্রোডাক্ট API-তে `preorder`, `Branches::ONLINE_SOURCES`-এ `subscription`, সিংক `subscriptions` ONLINE_ONLY, সেটিং `preorder.advance`; v3.42: Gift cards — `Services/GiftCard/GiftCards` (issue/redeem/disable/enable/totals), `GiftCardResource` (Marketing), প্রিন্ট `GET /admin/gift-cards/print?ids=`, API `POST /api/me/wallet/gift-card` (throttle ৫/মিনিট), `/api/me/wallet`-এ `gift_cards`, POS-এ Gift card বাটন, সিংক `gift_cards` ONLINE_ONLY, খাত `gift_card_liability`; v3.41: Due book — `Services/Due/DueBook`, job `SendDueReminder`, কমান্ড `due:remind` (দৈনিক ১০:৩০, ক্লাউড), পাতা `/admin/due-book`, সেটিং `due.auto_remind|overdue_days|remind_every|reminder_message`, সিংক টেবিল `due_instalments` (BRANCH); v3.40: অটো কল ePBX — `Services/AutoCall/EpbxVoiceCaller` (`POST https://epbx.bd/api/v1/calls/verify`, Bearer), সেটিং `autocall.epbx.token` (encrypted), `autocall.epbx.url`, `autocall.epbx.caller_id`; `/api/webhooks/auto-call` এখন GET+POST, token query `token`-এও, কল `ref`; v3.39: `App\Support\DuplicateOrders` — একই ফোন ±৭২ ঘণ্টা, তালিকায় `dup_nos` subquery, `ListOrders` ফিল্টার `duplicates`; v3.38: অটো কল — `AutoCallService`, `autocall:run`, `/api/webhooks/auto-call`, `autocall.*`; v3.37: `general.order_list_products`; v3.36: কুরিয়ারের স্ট্যাটাস → Processing ম্যাপ (`SteadfastDriver`/`PathaoDriver::mapStatus`); Livewire আপলোড সীমা ৫০ MB + `public/.user.ini`; v3.35: `App\Sync\LocalWeb` — শাখার PC sub-folder/IP/HTTP ঠিকানায়; v3.34: শাখার PC — `App\Sync\Files` (মূল সাইটের `/storage`-এর ছবি নামায়), `Node::httpOptions()` + `resources/certs/cacert.pem`, `deploy/branch-pc/run-hidden.vbs` + `run-scheduler.bat`; v3.33: অফলাইন সিংক — `App\Sync\{Node,Tables,SyncBuilder,Capture,Changes,Applier,Merger,Effects,Agent,Cloud}` (সব Eloquent লেখা `SyncBuilder` দিয়ে — `Model::$builder`, সিংক বন্ধ হলে সরাসরি; নোডের পরিচয় `storage/app/sync/node.json`; ID ভাগ PDO init command `auto_increment_increment=100`/offset=slot), API `/api/sync/{pair,ping,push,pull,begin,snapshot,stock}` (`SyncController`, middleware `module:offline_sync`, Bearer device token, header `X-Sync-Schema` = শেষ মাইগ্রেশন, না মিললে 409), কমান্ড `sync:pair|run|status|backup` (শাখার PC-তে `sync:run` প্রতি মিনিটে, `sync:backup` দৈনিক ১৩:৩০; কুরিয়ার/বাতিল/ব্যাকআপ/মার্কেটপ্লেসের schedule শুধু ক্লাউডে), শাখার PC-তে `Http::globalRequestMiddleware` মূল সাইট ছাড়া বাইরের HTTP বন্ধ, `Branches::currentId()/allowedIds()` PC-তে নিজের শাখা, পেজ `Filament/Pages/OfflineSync` (`/admin/offline-sync`), ইনস্টলার `deploy/branch-pc/` (install.ps1, update.ps1, start-server.bat, README-bn.md); v3.32: Multi-branch — `App\Support\Branches` (শাখার ফিল্টার/ট্যাগ, অনলাইনের গুদাম, অন্য শাখার স্টক), `Models\Concerns\BelongsToBranch` / `ScopedByWarehouse` / `ScopedByEmployee` (global scope "branch"), `Branch` মডেল, `BranchResource`, `POST /admin/branch` (উপরের শাখা বাছাই, session `branch_id`), `StockService::sendTransfer/receiveTransfer/branchWarehouse`, `ChartOfAccounts::cashFor`, `OrderNumberGenerator::next(branchId)`, `PriceCalculator::quote(warehouses:)`, মডিউল `branches` + আসন্ন `offline_sync` ইত্যাদি; v3.31: `OrderStatusService::undoDelivery()`, `AutoPoster::orderDeliveryUndone`, `App\Services\Order\Reorder`, `GET /api/me/orders/{orderNo}/reorder` (sanctum, নিজের অর্ডার) → `{items, skipped}`; v3.30: `App\Support\BdLocations` + `resources/data/bd-locations.json` (জেলা/উপজেলা, MIT ডেটা), `CourierManager::locationDefaults()`, `PathaoDriver::matchCity()/matchZone()`, `RefreshPathaoLocations` job + `pathao:locations` (সাপ্তাহিক শুক্রবার ৪:৩০, Settings-এ বাটন), Steadfast `recipient_address`-এ জেলা/থানা জোড়া; v3.29: `/api/webhooks/pathao` (`PathaoWebhookController`, `X-PATHAO-Signature` = `courier.pathao.webhook_secret`, `webhook_integration` → 202 + হেডার ফেরত), সেটিং `courier.pathao.integration_secret`; Steadfast ট্র্যাকিং লিংক API-র `tracking_link` থেকে; v3.28: `UploadGuard::isRasterImage()` (getimagesize + MIME মিললে কনটেন্ট স্ক্যান নয়, আটকালে `security` লগ); `OrderNumberGenerator` → `PREFIX-YYMMDD-N` (শূন্য ছাড়া, সংখ্যা হিসেবে MAX); `PathaoDriver::customerSuccess()` v2 `customer_rating` → `rating`, `FraudCheckService::riskyRating()`; v3.27: ফ্রড চেক — `SteadfastDriver::customerSuccess()` (`GET https://portal.packzy.com/api/v1/fraud_check/score/{phone}`, Api-Key/Secret-Key; পুরনো `/fraud_check/{phone}` 2026-09-27 থেকে সব ০ দেয়, ব্যবহার হয় না) আর `parseScore()` (delivered_count/cancelled_count, না থাকলে হার × volume_range → আনুমানিক `estimated`, `total_reports` → `reports`); সার্চের কোটা ছোট, তাই ২৪ ঘণ্টা ক্যাশ জরুরি; `FraudCheckService::attach()`/`cached()`; job `RunFraudCheck($orderId, $actions = true)` — false হলে শুধু তথ্য; `ViewOrder::mount()` → `autoFraudCheck()` (ক্যাশ থাকলে সাথে সাথে, নইলে queue, `Cache` key `fraud-view:{id}` ১০ মিনিট); v3.26: env `APP_DEVELOPED_BY` → config `app.developed_by` → `/api/bootstrap` `brand.developed_by` (ফুটারের কপিরাইট); v3.25: middleware `PanelAuthenticate` (Filament Authenticate + কাস্টমার সেশন হলে লগআউট → প্যানেলের লগইন পেজ; admin ও vendor প্যানেলের authMiddleware); v3.24: বাতিলে OTP — `CustomerCancellation::sendOtp()` (অর্ডারের ফোনে, purpose `cancel`) আর `cancel(..., $otp)`, API `POST /api/orders/{no}/cancel/otp {phone}` আর `POST /api/me/orders/{no}/cancel/otp` (throttle:otp; উত্তর `sent`, `phone_hint`), দুই cancel API-তে `otp` বাধ্যতামূলক; v3.23: কাস্টমারের বাতিল — `Services/Order/CustomerCancellation` (`allowed()`: pending/on_hold + advance_paid 0; `rules()`; `cancel()` → `OrderStatusService` source customer + `order_cancellations` + database notification), API `POST /api/orders/{no}/cancel` (phone, reason, note; throttle:track) আর `POST /api/me/orders/{no}/cancel`; `POST /api/track {q}` (অর্ডার নম্বর বা মোবাইল, `OrderTracking::presentPublic`), ট্র্যাকিংয়ে `can_cancel`; রিসোর্স `OrderCancellationResource` (`/admin/order-cancellations`, পার্মিশন `cancellations`); `MessageTemplate::SYSTEM` (otp); `Page::localized()`/`footerLinks()`, `/api/bootstrap`-এ `pages`; v3.22: IndexNow — `Services/Seo/IndexNow` (key `seo.indexnow_key`, অন/অফ `seo.indexnow`, শুধু production), job `SubmitIndexNow`, `Observers/IndexNowObserver` (Product/Category/Page), রুট `GET /{key}.txt`, কমান্ড `seo:indexnow`; সেটিং `theme.mobile_cols` ('3' → `<html data-mcols="3">`, CSS variant `m3`), `general.product_whatsapp` / `general.product_call` (পাবলিক, '0' = বন্ধ); OTP লগইন নতুন নম্বরে অ্যাকাউন্ট তৈরি করে; GreenWeb API `api.bdbulksms.net`; v3.21: SEO অডিট — `Services/Seo/SeoSnapshot` (`<div id="root">`-এ সার্ভারের HTML: H1, ব্রেডক্রাম্ব, দাম, বিবরণ, লিংক; React চালু হলে বদলে যায়), `MetaInjector`: `KNOWN`/`NOINDEX` পাথ, `status` 404 আর `robots` noindex, `title()` (৬০ অক্ষরের বেশি হলে দোকানের নাম বাদ), `describe()` (১৫৫ অক্ষর), `e164()`, schema OnlineStore(`@id`, contactPoint, areaServed) + WebSite(SearchAction) + Product(`@id`, url, category; ব্র্যান্ড না থাকলে বাদ) + CollectionPage/ItemList + BreadcrumbList, `og:image:alt`; `SpaController`: `/en/...` → 301, অজানা পাথে 404; `GET /llms.txt` (`SeoController::llms`, ১ ঘণ্টা ক্যাশ); sitemap-এ সত্যিকারের lastmod, x-default, image:image, track-order বাদ; robots `Disallow: /bn/lp/`; middleware `CanonicalHost` (web, শুধু production: http→https, www→APP_URL হোস্ট, GET/HEAD); সেটিং `seo.home_title_{en,bn}`, `seo.home_description_{en,bn}`; `/api/home`-এ `title` (হোমপেজের sr-only H1); v3.20: লয়্যালটি — `WalletService::convertPoints()`, `pointsRate()`, `pointsMin()`, API `POST /api/me/wallet/convert-points` (`{points}`, throttle:checkout; উত্তর = নতুন ওয়ালেট), `GET /api/me/wallet`-এ points/points_rate/points_min; `/api/home`-এ `show.categories`/`show.popular` (সেটিং `homepage.show_popular_*`); v3.19: gopickbd — কমান্ড `import:legacy-shop` (পুরনো Node/knex DB → আমাদের টেবিল; অপশন --host --port --database --username --uploads --no-settings --no-images; env `LEGACY_DB_PASSWORD`, `LEGACY_SETTINGS_KEY`; মানচিত্র `legacy_imports`; DB-তে সরাসরি লেখে, কোনো job/ইভেন্ট নয়; পুরনো অর্ডারে `capi_sent_at` বসে; সেটিং কী: general.*, courier.steadfast.*, courier.pathao.*, sms.greenweb.token, sms.primary, marketing.pixel_id/capi_token/capi_test_code, brand.logo/favicon, theme.colors, delivery_zones.charge, SMS টেমপ্লেট); HeroSlider: শিরোনাম খালি = শুধু ছবি; v3.18: অ্যাডমিন মনোক্রোম — সেটিং `theme.admin_style` (`mono` / খালি = brand), `ThemeColors::ADMIN_STYLE`, `MONO`, `adminMono()`, `adminBrand()` (অ্যাডমিনের primary, চার্ট, অ্যাভাটার), `adminStyleTag()` মনোক্রোমে zinc শেড + সাজানোর রং ধূসর করার CSS; AdminPanelProvider-এ primary/gray; v3.17: রোলের পার্মিশন — `App\Support\Permissions` (এরিয়ার তালিকা `areas()`: key → লেবেল, মেন্যু গ্রুপ, মডিউল, ক্লাস, কাজ, ডিফল্ট রোল; পার্মিশনের নাম `{key}.{view|create|edit|delete|export|discount}` spatie টেবিলে; `sync()` নতুনগুলো তৈরি করে ডিফল্ট রোলকে দেয় — মাইগ্রেশন `create_default_role_permissions` আর `RolesSeeder` থেকে; `allows()`, `canOpen(class)`, `keyForModel()`, `actionAllowed()`), `Gate::before` (রিসোর্সের CRUD → পার্মিশন, Super Admin বাদে), Filament action `configureUsing` (নিজস্ব বাটন = Edit, export = Export), `CatalogAccess`/`PosAccess`/`ModuleAccess` আর পেজের `canAccess` → `Permissions::canOpen`, পেজ `Filament/Pages/Roles` (এডিটর), middleware `CashierOnly` → `LandingRedirect` (Dashboard টিক না থাকলে `AdminNavigation::homeUrl()`), `ReadOnlyAccess::isReadOnly` = শুধু Shareholder রোল; POS Cash in/out — `PosCashMovement::PURPOSES`, `PosService::cashMovement(..., $purpose, $expenseCategoryId)` (খরচ হলে `Expense` তৈরি), `AutoPoster::posCashMoved()` (event `pos.cash_in`/`pos.cash_out`); v3.16: হিসাব — `Account::SIDE_WORDS` / `sideWords()` (স্ক্রিনে ডেবিট/ক্রেডিটের সহজ নাম), `ChartOfAccounts::EXPENSE_ALIASES` / `aliasFor()` / `mergeDuplicateExpenseAccounts()`, নতুন সিস্টেম হিসাব `cash_over_short`, `AutoPoster::posShiftClosed()` (`PosService::closeSession` থেকে, event `pos.shift_difference`); v3.15: প্রিন্টে দোকানের পরিচয় একটাই partial `print/brand` (name, logo; লোগো থাকলে শুধু লোগো); টপবার — `AdminNavigation::title()` সব পেজে নাম দেয়, `hooks/topbar-title` সবসময় ☰ + নাম, `hooks/visit-website` এখন `GLOBAL_SEARCH_AFTER`-এও (`top`), `hooks/user-meta` চাপলে Filament user menu-র trigger চাপে; v3.14: পণ্য খোঁজা — `App\Support\ProductSearch::apply($q, $term, $table, $variants)` (প্রতিটা শব্দ আলাদা, `LOWER(JSON_EXTRACT(name))` — লাইভ MariaDB-র JSON কলাম `utf8mb4_bin`, তাই আগে বড়-ছোট অক্ষর আলাদা ধরত), POS, স্টোরফ্রন্ট `ProductQuery`, অ্যাডমিনের সব প্রোডাক্ট সার্চ এটাই ব্যবহার করে; POS বিক্রির A4 ইনভয়েস — রুট `admin/pos/invoice/{order}?auto=1` (`admin.pos.invoice`, `PosPrintController@invoice`, রসিদের মতোই অনুমতি, ভিউ `invoices/print` POS অর্ডার চিনে ঠিকানা/COD বাদ দেয়), `PointOfSale::printInvoice()`, সেটিং `pos.print_type` (`receipt`/`a4`); অ্যাডমিন CSS cache-bust — `FilamentAsset::appVersion(md5_file(shop-admin.css))` (AppServiceProvider); v3.13: MIS A4 প্রিন্ট — রুট `admin/mis-reports/print?cat=&r=&from=&to=&auto=1` (`admin.mis.print`, `Admin/MisPrintController`, ভিউ `print/mis`), একই অনুমতি `MisReports::canAccess/allowed/ownOnly`, PDF ব্রাউজারে; v3.12: MIS — `Services/Report/MisReport` (CATALOG, প্রতিটা রিপোর্ট একই আকারে cols/types/rows/total, ক্যাশিয়ারের জন্য `$userId`), পেজ `Filament/Pages/MisReports` (`/admin/mis-reports?cat=&r=&from=&to=`), `App\Support\SimpleXlsx` (ZipArchive দিয়ে .xlsx), `CashierOnly` এই পেজ খুলতে দেয়; মোবাইল ট্যাব বার হুক `filament.hooks.mobile-tabs` (BODY_END); v3.11, রিপো smartpos365 — মুদি দোকান: `App\Support\Qty` (পরিমাণের ফরম্যাট/রাউন্ড, `weighed()`), মডিউল `loose`; `PriceCalculator` (`online:` প্যারামিটার, সেটিং `delivery.min_order`, `delivery.free_over`, `sales.round_down_total`); `PosService::fromScaleLabel` (সেটিং `pos.scale_barcode`, `pos.scale_prefix`, `pos.scale_code_len`, `pos.scale_value`); POS `confirmWeight`; `App\Support\ReadOnlyAccess` (Shareholder: Gate::before, action authorize, eloquent saving/deleting গার্ড) আর `User::canViewBusiness()`, `CatalogAccess`/`PosAccess`-এ `managersOnly()`; API কার্ডে unit/weighed/qty_min/qty_step, কোটে min_order/free_delivery; v3.10: অ্যাকাউন্ট — পেজ `Filament/Pages/Account/MyProfile` (`/admin/profile`) আর `ChangePassword` (`/admin/profile/password`), ভেন্ডর প্যানেলে `Filament/Vendor/Pages/Account/` (একই ক্লাসের subclass); দুই প্যানেলে `userMenuItems` + হুক `USER_MENU_PROFILE_BEFORE` (`filament.hooks.user-menu-header`); `CashierOnly` এই দুই পেজ খুলতে দেয়; পাসওয়ার্ড বদলে `logoutOtherDevices` + `remember_token` নতুন, RateLimiter `change-password:{id}` (১০ মিনিটে ৫), লগ চ্যানেল `security`; `User::getFilamentAvatarUrl` ছবি বা অক্ষর; v3.9: POS স্ক্যান/প্রিন্ট — `PosService::findByCode` (barcode → SKU → `P{id}-{variant}`), `PointOfSale::scan(code)` (`N*CODE`, রসিদের বিল নম্বর → অর্ডার), ইভেন্ট `pos-scan` / `pos-print`, `printReceipt()`; রুট `admin/pos/receipt/{order}?auto=1` (লুকানো iframe, কপি, বিলের Code128); `App\Rules\UniqueBarcode`; সেটিং `pos.auto_print`, `pos.copies`, `pos.receipt_logo`, `pos.scan_sound`; কাউন্টার সেটআপ `deploy/deploy.md` §১৪; v3.8: ব্যবসার ধরন — নতুন মডিউল `storefront`; `Modules::MODES` / `MODE_KEYS` / `NEEDS` / `modeStates()` / `currentMode()` / `validate()`, `states()` নির্ভরতা মানে, `save()` আগের মানের সাথে মেশায়; `App\Support\SalesChannels` (`ONLINE_ONLY` ক্লাস তালিকা, `blocked()`, `blockedRequest()`) + অ্যাডমিন middleware `BlockOfflineChannel` (404); স্টোরফ্রন্ট API গ্রুপে `module:storefront` (webhook আর বিকাশ callback বাইরে); `SpaController` অনলাইন বন্ধ থাকলে `storefront/shop-info` blade দেখায়; `SeoController` robots `Disallow: /`, sitemap খালি, ফিড 404; সেটিং `general.opening_hours`, `general.map_url`; `app:install --mode`; `PosService::totalDue()`; v3.7: POS — `Services/Pos/PosService` (শিফট, দাম/দোকানের স্টক যাচাই, checkout এক ট্রানজ্যাকশনে, বাকি আদায়, Z-সারাংশ), পেজ `Filament/Pages/Pos/` (`PointOfSale` `/admin/pos`, `PosReport`, `PosSettings`), রিসোর্স `PosTerminalResource` (`pos/counters`), `PosSessionResource` (`pos/shifts`), রুট `admin/pos/receipt/{order}` আর `admin/pos/shift/{session}/print` (`PosPrintController`), middleware `CashierOnly`, `StockService::sellOrder` অর্ডারের `warehouse_id` আগে নেয়, `PriceCalculator::quote` + `maxQty`/`extraDiscount`, `AutoPoster::orderPaymentReceived`; v3.6: `Services/Ledger/PartyLedger` — কাস্টমার/সাপ্লায়ার লেজার অর্ডার, পেমেন্ট আর পারচেজের আসল ডাটা থেকে (Accounting মডিউল ছাড়াও); পেজ `Filament/Pages/Ledgers/` (`/admin/customers-ledger`, `/admin/suppliers/ledger`); v3.5: সেটিং `seo.google_verification` / `seo.facebook_domain_verification` / `seo.bing_verification` → `<head>` meta; v3.4: নিরাপত্তা অডিট — `EnsureActiveCustomer` middleware (`/api/me`), `Support/UploadGuard` (সব FileUpload-এ), লগ চ্যানেল `security`, env `BACKUP_ZIP_PASSWORD`, `.htaccess`-এ স্ট্যাটিক হেডার/CSP sandbox/`/storage` স্ক্রিপ্ট বন্ধ; v3.3: ফেজ ১৫ Multi-vendor — দ্বিতীয় Filament প্যানেল `VendorPanelProvider` (`/vendor`, ক্লাস `app/Filament/Vendor/`), `Services/Marketplace/CommissionService` (হারের অগ্রাধিকার) আর `VendorService` (রেজিস্ট্রেশন, অনুমোদন, আয়, সেটেলমেন্ট, payout, স্টেটমেন্ট — হিসাবসহ), কমান্ড `marketplace:settle` (scheduler দৈনিক ০২:৩০), রুট `marketplace/statement/{vendor}`, API `GET /api/products?vendor=slug` (+ `vendor` তথ্য) আর প্রোডাক্টে `sold_by`; v3.2: ফেজ ১৪ HRM — `Services/Hrm/HrService` (কাজের দিন, হাজিরা, ছুটি, অগ্রিম) আর `PayrollService` (বেতনের হিসাব, অনুমোদন, পেমেন্ট — হিসাবসহ), প্রিন্ট `admin/print/payslip|payroll/{id}`; ফেজ ১৩ Wallet — `Services/Wallet/WalletService` (সব ওয়ালেট লেনদেন + হিসাব), API `GET /api/me/wallet`, checkout-এ `use_wallet`; ফেজ ১২ Returns — `Services/Returns/ReturnService` (অনুরোধ, RTO, QC, রিফান্ড, ড্যামেজ ও নিষ্পত্তি — হিসাবসহ), API `POST /api/me/orders/{no}/returns` (multipart, ছবি ৩টা); ফেজ ১১ Inventory — `Services/Inventory/StockService` (সব স্টক বদল, গুদাম ভাগ, লেজার, FEFO, weighted average), `ReorderService`, `StockObserver`, `Support/Barcode128`, রুট `admin/labels`; ফেজ ১০ Accounting — `Services/Accounting/` (Ledger, ChartOfAccounts, AutoPoster + `AccountingObserver`, AccountingReports, Vat, CostResolver), প্রিন্ট `admin/print/voucher/{id}`; ফেজ ৯ White-label — `App\Support\Brand` (নাম/লোগো/favicon সেটিং থেকে; SPA-তে `window.__BRAND__`), `App\Support\Modules` + `ModuleAccess` trait + `module:` middleware, Platform owner, কমান্ড `app:install` / `app:update` / `app:platform-owner`, `backend/VERSION` + `CHANGELOG.md`, ক্লায়েন্ট প্রোফাইল `database/seeders/Clients/`; থিম রং — `Services/Theme/ThemeColors` (সেটিং `theme.colors`), `SpaController` `<head>`-এ `<style id="nr-theme">` বসায়; অর্ডার পপ-আপ Livewire `NewOrderAlert` (BODY_END হুক, ১৫s poll) + `notifyStaff` database notification; `/api/visit` IP সেভ করে; অ্যাডমিন v3, পারচেজ/খরচ/ভিজিটর, ডেমো ডাটা)
> কী বানানো হবে তা [plan.md](plan.md)-এ। এখানে আছে **কিভাবে** বানানো হবে।

## ১. টেক স্ট্যাক

| অংশ | টেকনোলজি |
|---|---|
| Storefront + Landing | React 18 + Vite, React Router, TanStack Query, Tailwind CSS, React Hook Form + Zod, **react-i18next (EN ডিফল্ট, BN)** |
| **Admin Panel** | **Laravel Filament v3** (Livewire), কাস্টম থিম (primary #8F2252) |
| Backend | **Laravel 12** (PHP 8.2+; Laravel 11 সিকিউরিটি আপডেট পায় না), REST JSON API (শুধু স্টোরফ্রন্টের জন্য) |
| Auth (কাস্টমার) | Laravel Sanctum (SPA cookie auth, একই ডোমেইন) |
| Auth (অ্যাডমিন) | Filament-এর নিজস্ব লগইন (`web` guard, `users.type = admin`) |
| রোল/পারমিশন | spatie/laravel-permission — রোল: super_admin, manager, order_staff; রিসোর্সে `canAccess()` দিয়ে চেক |
| বহুভাষা কনটেন্ট | spatie/laravel-translatable; Filament ফর্মে EN/BN ঘর পাশাপাশি (`App\Filament\Support\Bilingual`) (প্রোডাক্ট/ক্যাটাগরি/ল্যান্ডিং পেজের JSON কলামে `en`, `bn`) |
| Database | MySQL 8 / MariaDB 10.6+ |
| Queue | `database` driver |
| Cache | `file` বা `database` |
| ছবি | Intervention Image (WebP + থাম্বনেইল), Filament FileUpload |
| ইনভয়েস | Blade HTML + ব্রাউজার প্রিন্ট (`/admin/invoices?ids=`) — dompdf বাংলা যুক্তাক্ষর ভাঙে, তাই PDF লাইব্রেরি নেই |
| Activity log | spatie/laravel-activitylog |
| Backup | spatie/laravel-backup |
| Test | PHPUnit (Laravel ডিফল্ট) + Livewire টেস্ট হেল্পার, টেস্ট DB `nokshirong_test`; ফ্রন্টএন্ডে `tsc` + oxlint |

## ২. রিপো স্ট্রাকচার (মনোরিপো)

```
nokshirong/
  plan.md  architecture.md  database_schema.md  UI.md  chat_history.md  development_history.md  CLAUDE.md
  design/                  ← রেফারেন্স ডিজাইন, লোগো
  backend/                 ← Laravel + Filament
    app/
      Filament/
        Resources/   OrderResource, ProductResource, CategoryResource, LandingPageResource, CustomerResource,
                     CouponResource, DeliveryZoneResource, ReviewResource, BannerResource, PageResource, IncompleteOrderResource
        Pages/       Dashboard, Settings/{General, Payment(bKash), Courier, Sms, WhatsApp, Fraud, Tracking}, CallQueue, CodReconciliation
        Widgets/     StatsOverview, OrdersBySourceChart, LowStock, TopLandingPages
        Actions/     SendToCourierAction (Pathao/Steadfast, bulk), RunFraudCheckAction, PrintInvoiceAction
      Http/Controllers/Api/{Public,Customer,Webhook}/
      Http/Requests/  Models/  Policies/  Jobs/  Events/  Listeners/
      Services/
        Courier/      CourierDriver (interface), PathaoDriver, SteadfastDriver, CourierManager
        Fraud/        FraudCheckService (Pathao success API + Steadfast `fraud_check/score` + নিজস্ব হিস্ট্রি + রিস্ক স্কোর; `attach()` = শুধু তথ্য, `cached()`)
        Notification/ NotificationService, WhatsAppCloudChannel, Sms/{SmsInterface, BulkSmsBdSms, GreenWebSms, SmsManager(primary→backup)}
        Payment/      BkashTokenized
        Order/        OrderService, OrderNumberGenerator, PriceCalculator
        Settings/     SettingsRepository (encrypted values, cache)
        Seo/          MetaInjector
    database/migrations/  seeders/
    routes/api.php  routes/web.php (SPA catch-all, /admin বাদে)
    tests/
  frontend/                ← React (Vite): শুধু স্টোর, ল্যান্ডিং আর কাস্টমার অ্যাকাউন্ট
    src/
      apps/store/  apps/landing/  apps/account/
      components/  hooks/  lib/api.ts  lib/pixel.ts
      i18n/en.json  i18n/bn.json
    vite.config.ts  → build output: ../backend/public/build
  deploy/  deploy.md
```

## ৩. রিকোয়েস্ট ফ্লো

```
Browser ──► nokshirong.com/*  ──► Laravel (public_html/index.php)
              │
              ├─ /admin/*          → Filament (Livewire, সার্ভার-রেন্ডার্ড) → Services → MySQL
              ├─ /api/*            → API Controllers → Services → MySQL
              ├─ /api/webhooks/*   → Webhook Controllers (signature যাচাই) → Jobs
              ├─ /build/*, /css/filament, /js/filament → static assets
              └─ বাকি সব (/, /product/x, /lp/x, /bn/...) 
                     → SpaController: index.html + MetaInjector (title/OG, ভাষা অনুযায়ী) → React Router
```

- **একই ডোমেইন:** CORS লাগবে না। Sanctum cookie দিয়ে কাস্টমার auth হবে। অ্যাডমিনের session আলাদা guard-এ থাকবে।
- **ভাষা:**
  - ডিফল্ট ইংরেজি, URL প্রিফিক্স ছাড়া (`/product/x`)। বাংলা `/bn/product/x`-এ।
  - কাস্টমার যে ভাষা বাছাই করবে, তা cookie-তে মনে থাকবে।
  - API কোন ভাষায় উত্তর দেবে, তা ঠিক হবে `Accept-Language` হেডার বা `?lang=` দিয়ে। বাংলা লেখা না থাকলে ইংরেজিতে ফিরে যাবে।
- **SEO meta:** MetaInjector প্রোডাক্ট/ল্যান্ডিং/ক্যাটাগরির meta আর OG tag বসাবে। `hreflang` (en/bn) আর canonical-ও যোগ করবে।
- **ল্যান্ডিং পেজের ভাষা:** প্রতিটা পেজের নিজস্ব ভাষা সেটিং থাকবে, কারণ অ্যাড ক্যাম্পেইন বাংলায় হতে পারে।
- **Code splitting:** ল্যান্ডিং পেজের bundle আলাদা আর হালকা থাকবে। অ্যাডমিন যেহেতু Filament-এ, React bundle-এ অ্যাডমিনের কোনো কোড নেই।

## ৪. সার্ভিস লেয়ার: মূল নীতি

- **একই লজিক সব জায়গায়:** Controller আর Filament Resource/Action দুটোই পাতলা থাকবে। ব্যবসার লজিক থাকবে Services-এ। ফলে React API আর Filament একই লজিক ব্যবহার করবে।
- **দাম:** সবসময় সার্ভারে হিসাব হবে (`PriceCalculator`)। ডেলিভারি চার্জ আসবে `delivery_zones` টেবিল থেকে, যা অ্যাডমিন সেট করবে।
- **বাইরের API:** সব কল queue job-এ যাবে।
- **প্রোভাইডার বদলানো সহজ:** প্রতিটা বাইরের সার্ভিস interface + driver আকারে থাকবে। টেস্টে `Http::fake()` ব্যবহার হবে।
- **Credential:** বিকাশ, কুরিয়ার, SMS আর WhatsApp-এর credential থাকবে `settings` টেবিলে encrypted অবস্থায়। এগুলো Filament সেটিংস পেজ থেকে দেয়া যাবে, আর `SettingsRepository` দিয়ে পড়া হবে। `.env` শুধু fallback।
- **লগ:** সব বাইরের API রিকোয়েস্ট আর রেসপন্স লগ হবে।
- **ব্র্যান্ড (White-label):** দোকানের নাম, লোগো, favicon `App\Support\Brand` দিয়ে সেটিং থেকে — কোডে কোনো নাম নয়। অ্যাডমিন সাইডবার আর লগইন পেজে লোগোর পাশের নাম `Brand::adminName()` (v1.39.3): `brand.admin_name_mode` = `custom` আর `brand.admin_name` খালি না হলে সেই নাম, নইলে কোম্পানির নাম (`general.site_name`)। বিক্রেতার প্যানেলে সবসময় `Brand::name()`।

### অর্ডার তৈরির ফ্লো
```
POST /api/checkout বা /api/landing/{slug}/order বা Filament "ম্যানুয়াল অর্ডার"
  → validation (BD ফোন, রেট লিমিট, honeypot)
  → OrderService::create()  [DB transaction]
  → payment_method = bkash হলে → BkashTokenized::create() → কাস্টমারকে বিকাশে redirect → callback → execute → verify
  → event OrderPlaced
       ├─ Job RunFraudCheck         → <৫০% হলে: on_hold + ডেলিভারি চার্জ অগ্রিম বাধ্যতামূলক (সেটিংস অনুযায়ী)
       ├─ Job SendOrderNotification → WhatsApp → (ব্যর্থ) → SMS (প্রধান গেটওয়ে → ব্যাকআপ)
       └─ Job SendCapiEvent
```

### কুরিয়ারে পাঠানো (শুধু ম্যানুয়াল)
```
Filament OrderResource → "Send to Pathao" (ডিফল্ট) / "Send to Steadfast" Action (single বা bulk)
  → ঝুঁকিপূর্ণ অর্ডার হলে কনফার্মেশন মডাল
  → Job CreateShipment → CourierManager->driver(x)->createOrder()
  → shipments + courier_logs → orders.status = shipped → কাস্টমারকে ট্র্যাকিং মেসেজ
```
কোনো অটো-পোস্টিং নেই (মালিকের সিদ্ধান্ত)। মডিউল `more_couriers` চালু থাকলে RedX, Paperfly, eCourier-ও একই পথে (`CourierManager::driver()`), polling `syncPending()` সব API কুরিয়ারে।

### ফ্রড চেক ফ্লো
```
RunFraudCheck(phone)
  → fraud_checks-এ ২৪ ঘণ্টার ক্যাশ আছে? → থাকলে সেটা ব্যবহার
  → না থাকলে: SteadfastFraud + PathaoFraud (শুধু অফিসিয়াল API) + InternalHistory
       একটা driver ব্যর্থ হলেও বাকিগুলো দিয়ে ফলাফল (partial result)
  → RiskScorer → risk_score + level
  → সেটিংস অনুযায়ী অ্যাকশন (ডিফল্ট: <৫০% → on_hold + অগ্রিম)
```

### নোটিফিকেশন fallback
```
SendOrderNotification
  → whatsapp_status == 'no' → SMS
  → না হলে WhatsApp template পাঠানো
       → Meta error → whatsapp_status='no' → SMS
       → ১০ মিনিটে 'delivered' আসেনি → SMS
SMS: SmsManager → প্রধান (BulkSMSBD বা GreenWeb, সেটিংস অনুযায়ী) → ব্যর্থ হলে ব্যাকআপ
```

## ৫. API এন্ডপয়েন্ট (React স্টোরফ্রন্টের জন্য)

**Public**
```
GET  /api/home
GET  /api/categories            GET /api/categories/{slug}/products
GET  /api/products (?category, cats=a,b, q, sort, min/max_price, in_stock)   GET /api/products/{slug}        GET /api/search?q=
GET  /api/landing/{slug}        POST /api/landing/{slug}/visit  POST /api/landing/{slug}/order
GET  /api/checkout/config       (ডেলিভারি জোন + পেমেন্ট মেথড)
POST /api/cart/quote            (সার্ভারে দাম/স্টক/কুপন/ডেলিভারি হিসাব)
POST /api/checkout              (throttle: মিনিটে ৫, ঘণ্টায় ২০ প্রতি IP; honeypot)
GET  /api/orders/{no}/summary?t=  (থ্যাংক-ইউ পেজ; HMAC টোকেন)
POST /api/incomplete-order      (ফেজ ৩)      GET /api/pathao/locations?type=&parent= (ফেজ ৬)
POST /api/track
POST /api/payments/bkash/create GET /api/payments/bkash/callback
POST /api/auth/register  /login  /logout  /otp/send  /otp/verify  /password/forgot  /password/reset
```
(সব public রেসপন্স ভাষা অনুযায়ী আসবে, `?lang=en|bn`)

**Customer (auth:sanctum):** `/api/me`, `/api/me/orders`, `/api/me/orders/{no}`, `/api/me/addresses`, `/api/me/wishlist`

**Affiliate আর অফার (v1.44.0, মডিউল `affiliate`, `offers`):**
- `POST /api/aff/click` (throttle:visit) — `?ref=CODE` লিংকে প্রথম ঢোকায় ক্লিক গোনা (ফ্রন্টএন্ড সেশনে একবার)। কোড আর সময় ব্রাউজারের localStorage `nr_ref`-এ; `POST /api/checkout` আর ল্যান্ডিং অর্ডারে `ref`, `ref_at` যায় → `Affiliates::attach()` (কুকির দিন, নিজের নম্বরে নয়, শুধু website/landing)।
- `GET|POST /api/me/affiliate` (তথ্য/আবেদন), `POST /api/me/affiliate/account`, `POST /api/me/affiliate/payout` — OTP-যাচাই করা ফোন লাগে।
- কমিশন: `OrderStatusService` Delivered → earned, Cancelled/Returned → cancelled; `affiliate:release` (রোজ 02:15) hold দিন পার হলে available + হিসাব (affiliate_commission Dr / affiliate_payable Cr)। টাকা দেয়া: bKash/Nagad/Bank/Cash হিসাবে, অথবা Wallet (`WalletService::move`, type `affiliate`)।
- অফার: `Offers::running(channel)` (রিকোয়েস্টে একবার পড়া), `flashFor()` লাইনের দাম, `apply()` BOGO/Combo (লোভী, যেটায় বেশি বাঁচে) + গিফট লাইন (৳০), `record()` অর্ডার সেভে flash-এর পিস গোনা (সীমা পার হলে CheckoutException)। ল্যান্ডিং পেজ, price override আর শাখার PC-তে অফার চলে না। কুপন বসে অফারের পরের দামে (`allow_coupon` বন্ধ থাকলে কুপন নয়)।

**PHP ভার্শন:** `backend/composer.json`-এ `config.platform.php` = 8.2, কারণ gopickbd.com PHP 8.2-তে। সব সাইট 8.3-তে গেলে তবেই বদলাতে হবে।

**আগের ছবি WebP (v1.55.0):** `media:webp [--apply|--undo|--limit=N]`। `x.jpg`-এর পাশে `x.jpg.webp`; ডাটাবেসে (`product_images.path`, `categories.image`, `banners.image`, `landing_pages.sections`) নতুন পাথ বসে।
- বাইরে যাওয়া লিংক (ফিড, og:image, JSON-LD, sitemap) `ImageOptimizer::shareable()` দিয়ে আসল JPG/PNG পায়। তাই আসল ফাইল মোছা যাবে না।
- Offline sync চালু থাকলে চলে না (শাখার PC এই বদল পেত না)।

**মাসের হাজিরা (v1.54.0):** `App\Services\Hrm\AttendanceMonth::build()` একবারে সব কর্মীর মাস বানায়; পেজ, ছাপা আর Excel তিনটাই এটা থেকে নেয়।
- route `admin.attendance.month` = `/admin/hr/attendance-month?month=YYYY-MM&q&dept&format=xlsx`, `attendance` মেনুর View লাগে।
- দেরি আর আগে যাওয়া রোস্টারের শিফট ধরে; Half day বাদ। "?" (Not marked) শুধু পেরিয়ে যাওয়া কাজের দিনে।

**রোল আর মডিউলের পেজ (v1.53.0):**
- `Permissions::areas()`-এর গ্রুপ আর ক্রম সাইডবারের (`AdminNavigation`) সাথে এক; `RolePermissionsTest` মিলিয়ে দেখে। নতুন মেনু যোগ করলে দুই জায়গায় একই গ্রুপ দিতে হবে।
- `Roles::save()` যেকোনো টিকের সাথে `view` বসায়। Shareholder-এ `Permissions::VIEW_ONLY` (`view`, `all`) চলে।
- `AdminNavigation::homeUrl()`: চেনা পেজগুলো না পেলে মেনুর প্রথম খোলা যায় এমন লাইন।
- `ModuleSettings::GROUPS`: `ভাগ => [icon, বিবরণ, [মডিউল]]`; প্রতিটা তৈরি মডিউল ঠিক এক ভাগে।

**শাখার PC-র সার্ভার (v1.53.0):** `Stop-ScheduledTask` শুধু `wscript` থামায়, তার `cmd` আর `php` চলতে থাকে। `stop-server.ps1 -AppDir ... -Port ...` শুধু ওই ফোল্ডারের `start-server.bat` আর তার php বন্ধ করে (`-List` দিলে শুধু দেখায়)। `update.ps1` এখন zip থেকে `deploy/branch-pc`-এর স্ক্রিপ্টও নতুন করে।

**লিড, বাজেট, ঋণ, গাড়ি, নিয়োগ, ভাড়া (v1.52.0):**
- প্রতিটা মডিউলের সব নিয়ম এক সার্ভিসে: `Crm\Crm`, `Budget\Budgets`, `Loans\Loans`, `Fleet\Fleet`, `Recruitment\Recruitment`, `Rentals\Rentals`। পেজ থেকে ডাকা হয় `Filament\Support\RunsService::go()` দিয়ে (পার্মিশন, ভুলের বার্তা, পাতা তাজা করা)।
- `Crm`: `CreateQuotation?lead=ID` লিডের তথ্য বসায়; কোটেশন সেভ হলে লিড "Offer sent"। পার্মিশন `crm.all` ("Everyone's") না থাকলে `Crm::mine()` শুধু নিজের লিড দেয়।
- `Budgets` শুধু পড়ে `journal_lines` (closing এন্ট্রি বাদে)। `Loans` নিজে `Ledger`-এ পোস্ট করে; ভুল হলে পুরো কাজ বাতিল (AutoPoster-এর মতো চুপ থাকে না)।
- `Fleet`: খরচ `Expense` মডেলে, তাই হিসাবে আগের পথেই যায়।
- `Recruitment`: পাবলিক `GET /jobs`, `GET|POST /jobs/{slug}` (মিনিটে ১০, ঘণ্টায় ২০; লুকানো ঘর `website`)। CV `admin/recruitment/applicants/{id}/cv` (পার্মিশন দেখে, সবসময় ডাউনলোড)।
- `Rentals`: বুক করার সময় `rental_items` সারি lock; বিল `ServiceBill` (kind `rental`); জামানত `AutoPoster::rentalDeposit()` আর `rentalDepositBack()`। কাগজ `admin/rentals/{id}/print`।
- `StaffBell::tell()`: নির্দিষ্ট স্টাফকে ঘণ্টা; `ring()` এলাকার সবাইকে।

**ফার্মেসি, মেম্বারশিপ, কিস্তি, ক্যাম্পেইন (v1.51.0):**
- `Pharmacy\Pharmacy` (জেনেরিকে খোঁজা, বক্স/পাতা/পিস, MRP, প্রেসক্রিপশন), `CompanyReturns`, `Refills` (`pharmacy:refill-remind`), `MedicineImport`। প্রেসক্রিপশনের ছবি `admin/pharmacy/prescriptions/{id}/photo` (পার্মিশন দেখে)।
- `Membership\Membership`: ধাপ আর ছাড়ের হিসাব; ছাড় বসে `PriceCalculator::quote(memberPercent:)`-এ। `membership:tiers` রোজ রাতে। মডেল `Member` = `customers`-এর subclass, কারণ পার্মিশন মডেল ধরে মেলে।
- `Emi\Emi`: সূচি `DueBook::makePlan(emi: true)`; জরিমানা `ServiceBill` (kind `late_fee`)। NID আর চুক্তির ছবি `admin/emi/{id}/file/{i}`।
- `Campaigns\Campaigns`: `sms:campaigns` প্রতি মিনিটে ৪০ জন, job `SendCampaignSms` (`low` queue)। পাবলিক `/stop/{code}`।
- **`Support\PrivateUploads`:** Filament ব্রাউজার থেকে আসা ফাইলের পাথ যাচাই করে না। তাই সব `FileUpload`-এ (AppServiceProvider থেকে) শুধু ঘরের নিজের `directory()`-র ফাইল নেয়া আর দেখানো হয়। নতুন private আপলোডে `directory()` দিতেই হবে।

**গ্যারেজ (v1.50.0):**
- `Garage\Garage`: জব কার্ড থেকে গেট পাস; স্টক, অগ্রিম আর বিল `Repair\Repairs` করে। `Garage\Reminders` (`garage:remind`, রোজ ১১টা), `Garage\Fitment`। মডেল `GarageJob` = `repair_jobs`-এর যেগুলোর কার্ড আছে।
- প্রিন্ট `admin/garage/cards/{id}/print/{card|workshop|estimate|bill|gate}`, ছবি `admin/garage/photos/{id}` (পার্মিশন দেখে)। কাস্টমারের উত্তর `POST /job/{token}`।

**অ্যাপয়েন্টমেন্ট আর চুক্তি (v1.50.0):**
- `Appointments\Appointments`: `slots()`, `save()` (সার্ভিসের row lock করে আবার দেখা হয়)। পাবলিক `/book`, `/book/verify`, `/a/{token}`। `appointments:remind` ১৫ মিনিট পর পর।
- `Contracts\Contracts`: `contracts:bill` রোজ ৬:৩০, বাদ পড়লে পরদিন বসে।
- **সাধারণ অংশ, নতুন মডিউলে এগুলোই ব্যবহার করতে হবে:** `Sales\ServiceBill::make()` (পণ্য ছাড়া বিল), job `SendShopSms` (SMS + লগ), `Support\StaffBell::ring()`, `Filament\Support\CustomerPick`, ব্লেড `<x-public-page>`।
- Throttle: `throttle:10,1,prefix` — prefix ছাড়া সব পাতার গোনা এক আইপিতে মিশে যায়।

**ব্যাচ আর তাক (v1.49.0):**
- `Inventory\Batches`: `StockService::move()` প্রতিটা লাইনে `track()` ডাকে, তাই নতুন কোনো কাজ স্টক বদলালে ব্যাচ নিজে থেকে মেলে; আলাদা করে `qty_left` বদলানো যাবে না।
- `Inventory\Locations`: তাক তৈরি, বসানো, খোঁজা, `pickOrder()` (র‍্যাকের ক্রম)। স্টিকার `admin/shelves/print`।

**নিরাপত্তা (v1.49.0):**
- `Security\Totp` (RFC 6238), `Security\TwoFactor`, middleware `EnsureTwoFactor` (অ্যাডমিন প্যানেল, Livewire আর প্রিন্ট route-এর গ্রুপে), পাতা `/admin/two-step`। নতুন অ্যাডমিন route ওই গ্রুপেই রাখতে হবে।
- `Security\ActivityLogger::watched()`: কোন মডেলের কোন ঘর লেখা হবে। নতুন টাকার বা দামের মডেল হলে এখানে যোগ করতে হবে।
- `Support\Qr::svg()`: QR কোড, বাইরের সার্ভিস ছাড়া।

**বাইরের ব্যাকআপ (v1.49.0):**
- `backup:run` শেষে `Backup\OffsiteBackup::queue()` → job `UploadBackup` (AES-256 zip, Drive resumable upload, ৪০ সেকেন্ডের টুকরো)। `backup:check` প্রতি ঘণ্টার ২০ মিনিটে: বাদ পড়া ব্যাকআপ, আটকে থাকা আপলোড, ২ দিনের সতর্কতা।
- OAuth ফেরার ঠিকানা: `/admin/backup/google/callback`।

**Social inbox (v1.48.0):**
- **Webhook:** `GET/POST /api/webhooks/meta` (Page + Instagram; verify token, `X-Hub-Signature-256` বাধ্যতামূলক)। WhatsApp-এর মেসেজ আগের `/api/webhooks/whatsapp` থেকেই `SocialInbox::ingestWhatsApp()`-এ যায়।
- `Social\SocialInbox`: মেসেজ নেয়া, উত্তর, নোট, assign, নম্বর, অর্ডারের সাথে যোগ। `Social\MetaInboxClient`: Graph API কল।
- **Job:** `SendSocialMessage`, `FetchSocialProfile`, `FetchSocialMedia` (শুধু Meta-র নিজের host থেকে), `ConnectSocialPage` (সেটিংয়ের "Connect Facebook page")। cron `social-prune` রোজ ০৪:১০ (১৮০ দিনের পুরনো ফাইল)।
- ফাইল `storage/app/private`-এ, দেখা যায় `admin/inbox/file/...` route দিয়ে অনুমতি থাকলে।
- Graph API ভার্শন এক জায়গায়: `App\Support\Meta::GRAPH` (**v25.0**, চলবে ২০২৮-০৭ পর্যন্ত)। v21.0 বন্ধ হবে 2027-01-21।

**AI assistant (v1.48.0):**
- `Ai\AiClient`: Claude API-র একটাই দরজা (`anthropic-ai/sdk`, Laravel-এর HTTP handler দিয়ে, তাই `Http::fake()` চলে)। মাসের সীমা, `ai_requests`-এ হিসাব, ভুলের সহজ বার্তা, `mask()` দিয়ে ফোন ঢাকা।
- `Ai\ShopTools`: AI যা পড়তে পারে — `run_report` (`MisReports::allowed`), `find_products`, `order_status`। নতুন কিছু দেখাতে হলে এখানেই যোগ করতে হবে, কখনো কাঁচা SQL নয়।
- `Ai\Assistant`: `productText()`, `suggestReply()`, `ask()`। এগুলো queue-তে নয়, স্টাফ অপেক্ষা করে; সময়সীমা ৭৫ সেকেন্ড।
- ফর্ম: `Filament\Support\ProductWriter`, `Filament\Support\SuggestsReply` (trait)।

**HR: রোস্টার, কমিশন, লেটে কাটা (v1.47.0):**
- `Hrm\Roster` (scoped, মাস ধরে cache): `shiftFor(কর্মী, তারিখ)` → Shift / Off / null (সাধারণ সময়); `window()` আর `workDate()` = এক দিনের হাজিরার সীমা (রাতের শিফটে পরদিন ভোর পর্যন্ত); `set()`, `copyWeek()`, `refreshDays()` (রোস্টার বদলালে হাজিরা আবার হিসাব)।
- `HrService::lateMinutes/earlyMinutes/overtimeMinutes(..., ?Shift)`: শিফট দিলে শিফট ধরে, না দিলে অফিস সময়। শিফট আনতে `HrService::shiftOf($employeeId, $date)`। `workingDates($from, $to, $employee)` রোস্টার ধরে।
- `Hrm\Commissions`: `sales()` (`orders.created_by` + `delivered_at`, ফেরত `order_status_histories`/`return_requests` থেকে), `month()`; `PayrollService::generate()` এখান থেকে নেয়।
- `Employee::updating` → `salary_changes`। `PayrollService::payOne()` → `SendPayslipSms` (queue, সেটিং চালু থাকলে; ডেমো কর্মীকে নয়)।

**Fixed assets, Bank reconciliation (v1.46.0):**
- `FixedAssets`: `create()`, `catchUp()` (বাদ পড়া মাসসহ), `runDue()` (`assets:depreciate`, রোজ ০১:৪০, মূল সাইট), `paySupplier()`, `dispose()`/`undoDispose()`, `remove()` (সব এন্ট্রি মূল তারিখে উল্টো), `register($date)`। সবই `Ledger::post()`-এ `auto` এন্ট্রি, transaction আর row lock-এর ভেতরে; মাসের অঙ্ক = বাকি অবচয় ÷ বাকি মাস।
- `BankReconciliation`: `guess()` → `parse()` → `import()` → `autoMatch()` (একই টাকা, ±৩ দিন, কাছের তারিখ আগে); `match()`, `record()`, `quick()`, `unmatch()`, `summary()`। খাতার দিক = বাছা হিসাবের `journal_lines` (debit − credit)। নিজে থেকে যোগ হওয়া এন্ট্রি সাধারণ ভাউচার (payment/receipt/contra), তাই Vouchers থেকে বদলানো যায়।
- `SheetReader`: CSV (কমা, সেমিকোলন, ট্যাব; UTF-8/UTF-16/Windows-1252) আর XLSX (`openspout/openspout`, Filament-এর সাথে আসে)। আপলোড Livewire-এর অস্থায়ী ফাইল থেকেই পড়া হয়, কোথাও রাখা হয় না।

**Quotation, ফিডব্যাক, Purchase order, Repair (v1.45.0):**
- পাবলিক পাতা সব Blade (React নয়), তাই অনলাইন স্টোর বন্ধ থাকলেও চলে; সবগুলোতে `noindex`, `no-store`, throttle, আর মডিউল বন্ধ হলে 404। টোকেন এলোমেলো; `/repair` ফর্মে জব নম্বর + ফোন দুটোই মিলতে হয়।
- `Quotations::quote()` = `PriceCalculator` (স্টকের ভুল বাদ); Convert `?quotation=ID` দিয়ে CreateSale/CreateOrder পূরণ করে, সেভের পর `converted()`।
- `Feedback::run()` (`feedback:send`, ১৫ মিনিট পরপর, ১০টা–২০টা, মূল সাইট) → job `SendFeedbackSms`। `answer()` → pending `reviews`, ১–২ তারায় বেল + `Helpdesk::open()`।
- `PurchaseOrders::receive()` → নতুন `Purchase` + `PurchaseService::receive()` (স্টক, সিরিয়াল, ব্যাচ, হিসাব সব আগের কোড)। `suggestions()` → `draftFrom()`।
- `Repairs::deliver()` → `orders` সারি (source `store`): পার্টস + সার্ভিস চার্জের লাইন (`product_id` null)। `AutoPoster::orderDelivered` মেরামতের অর্ডারে সার্ভিস চার্জ `repair_income`-এ বসায়; `order_payments.method = advance` ক্যাশ নয়, Customer advances থেকে। পার্টস যোগে stock movement `repair`, বিলের সময় সেটা উল্টে বিক্রি হিসেবে কাটা।
- প্রিন্ট: সব `print.doc` (`admin.quotations.print`, `admin.purchase-orders.print`, `admin.repairs.slip`, `admin.repairs.bill`)।

**মালিকের দৈনিক রিপোর্ট (v1.44.0, মডিউল `owner_report`):** `OwnerReport::due()` (সময় পার + আজ যায়নি + ফোন/ইমেইল আছে) → `send()` → job `SendOwnerReport`: প্রতি ফোনে WhatsApp টেমপ্লেট (সেটিংয়ে নাম থাকলে, এক প্যারামিটার) → না গেলে SMS (`SmsManager::deliver`), ইমেইল `Mail::raw`; লগ `notification_logs` (`template_key=owner_report`)। লেখা ইংরেজি, টাকা "Tk" (SMS ইউনিকোড নয়)। বন্ধ মডিউলের লাইন বাদ। Settings → General → "Send test now" (`--test`, দিনের হিসাব ধরে না)।

**Admin:** আলাদা REST API **লাগবে না**। Filament সরাসরি Services আর Models ব্যবহার করবে। ম্যানুয়াল অর্ডার ফর্মে ফোন লিখলে লাইভ ফ্রড চেক হবে Livewire দিয়ে।

**SEO ও ফিড (web রাউট, SPA catch-all-এর আগে):** `GET /robots.txt` (ডায়নামিক), `GET /sitemap.xml` (EN+BN+x-default, ছবিসহ, ১ ঘণ্টা ক্যাশ), `GET /llms.txt` (Markdown, সেটিং আর ক্যাটালগ থেকে), `GET /feeds/facebook.csv` (Meta ক্যাটালগ, throttle ৩০/মিনিট)। প্রোডাক্ট পেজে Product JSON-LD, হোমে OnlineStore JSON-LD — `MetaInjector` সার্ভারেই বসায়।

**মার্কেটিং:** `Services/Marketing/ConversionsApi` + `Jobs/SendPurchaseEvent` — Purchase (event_id = order_no, হ্যাশ করা user_data, `_fbp`/`_fbc` কুকি)। `marketing.purchase_on` = placed হলে অর্ডারের পরে (ফ্রড চেকের পরে queue-তে), confirmed হলে স্টাফ কনফার্ম করলে। ফ্রন্টএন্ডে `lib/analytics.ts` (Pixel + GTM dataLayer + GA4)।

**রিপোর্ট:** `Services/Report/ReportService` (Filament **Reports** পেজ + ড্যাশবোর্ড উইজেট), `Services/Report/OrderCsvExporter` (অর্ডার CSV, ফর্মুলা ইনজেকশন সুরক্ষা)। শুধু ম্যানেজার/সুপার অ্যাডমিন।

**অ্যাডমিন v3 (2026-12-02):** থিম `resources/css/admin-theme.css` (FilamentAsset → `php artisan filament:assets`), নেভিগেশন `App\Filament\Support\AdminNavigation`, ড্যাশবোর্ড `App\Filament\Pages\Dashboard` + `App\Services\Report\DashboardData` (SVG চার্ট)। নতুন: `Services/Inventory/PurchaseService` (receive → স্টক + cost), `ReportService::profit()`, `Services/Analytics/{VisitorTracker, VisitorStats}`, `POST /api/visit` (throttle ৬০/মিনিট)। ডেমো: `LiveDemoSeeder`, `demo:purge`, `Order::isDemo()` গার্ড (নোটিফিকেশন, কুরিয়ার, CAPI, সিঙ্ক)।

**Webhooks:** `/api/webhooks/steadfast` (Bearer `courier.steadfast.webhook_token`), `/api/webhooks/pathao` (v1.16.2: হেডার `X-PATHAO-Signature` = `courier.pathao.webhook_secret`; `event=webhook_integration` হলে 202 + `X-Pathao-Merchant-Webhook-Integration-Secret` হেডার ফেরত, ফাঁকা হলে `courier.pathao.integration_secret`; স্ট্যাটাস `order_status_slug`/`order_status`/ইভেন্টের নাম `order.<x>` থেকে, `mapStatus()` দিয়ে), `/api/webhooks/whatsapp` (verify token + signature)। webhook না এলেও polling (`couriers:sync`, ৩০ মিনিট) চলে। ⚠️ Pathao-র অফিসিয়াল ডক লগইনের পেছনে — ফিল্ড third-party প্যাকেজ (devrkb21/pathao-laravel) দেখে; প্রথম আসল হিট `courier_logs`-এ মিলিয়ে নিতে হবে।

## ৬. Queue ও Cron (শেয়ার্ড হোস্টিং)

> **v1.22.0:** `autocall:run` প্রতি মিনিটে (শুধু মূল সাইটে): সময় হওয়া অটো কল → `PlaceAutoCall` job। কলের ফল আসে `POST /api/webhooks/auto-call` (`X-Webhook-Token`)।

cPanel Cron (প্রতি মিনিটে):
```
* * * * * cd /home/nokshirong/nokshirong && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1
```
Scheduler-এর কাজ:
| কাজ | কতক্ষণ পরপর |
|---|---|
| `queue:work --queue=default,low --stop-when-empty --max-time=50` (withoutOverlapping) | প্রতি মিনিট |
| SMS ক্যাম্পেইন (`sms:campaigns`, মূল সাইটে, শুধু দিনের বেলায়) | প্রতি মিনিট |
| আজ ফোন করার লিড (`crm:remind`), বাজেট (`budgets:check`), ঋণের কিস্তি (`loans:remind`), গাড়ির কাগজ (`fleet:remind`); মূল সাইটে | রোজ ০৯:১০, ০৯:২০, ০৯:৩০, ০৯:৪০ |
| সময়মতো না ফেরা ভাড়ার জিনিস (`rentals:remind`, মূল সাইটে) | প্রতি ঘণ্টা |
| মেম্বারের ধাপ (`membership:tiers`, মূল সাইটে) | রোজ ০১:২০ |
| কিস্তির জরিমানা আর SMS (`emi:run`, মূল সাইটে) | রোজ ১০:১৫ |
| নিয়মিত রোগীর রিমাইন্ডার (`pharmacy:refill-remind`, মূল সাইটে) | রোজ ১০:৪৫ |
| মালিকের দৈনিক রিপোর্ট (`owner-report:send`, সময় সেটিং থেকে, দিনে একবার, মূল সাইটে) | প্রতি ৫ মিনিট |
| ডেলিভারির পর ফিডব্যাকের SMS (`feedback:send`, ১০টা–২০টা, মূল সাইটে) | প্রতি ১৫ মিনিট |
| Fixed assets: শেষ হওয়া মাসের অবচয় (`assets:depreciate`, মূল সাইটে) | রোজ ০১:৪০ |
| Affiliate কমিশন available (`affiliate:release`, মূল সাইটে) | দৈনিক 02:15 |
| হাজিরা মেশিন pull (`biometric:pull` → `PullAttendanceDevice`, শুধু mode=pull, মূল সাইটে) | প্রতি ৫ মিনিট |
| কুরিয়ার স্ট্যাটাস polling (যেখানে webhook নেই) | প্রতি ৩০ মিনিট |
| Pathao লোকেশন সিঙ্ক (`pathao:locations` → `RefreshPathaoLocations` job; city + zone, area দরকারমতো) | সাপ্তাহিক (শুক্রবার ৪:৩০) |
| SMS ব্যালেন্স চেক (BulkSMSBD/GreenWeb) | দৈনিক |
| DB ব্যাকআপ (`backup:run`, রাত ৩টা) / ছবিসহ (`--with-uploads`, শুক্রবার) | দৈনিক / সাপ্তাহিক |
| পুরনো লগ ও মেয়াদোত্তীর্ণ OTP মুছে ফেলা (courier_logs ৯০ দিন, পুরনো fraud_checks, failed jobs ৩০ দিন) | দৈনিক |
| scheduler heartbeat (`app:live-check` cron চলছে কিনা দেখে) | প্রতি মিনিট |
| আটকে থাকা অনলাইন পেমেন্ট আবার যাচাই (`payments:recheck`, v1.56.0) | প্রতি ১০ মিনিট |

## ৭. cPanel ডেপ্লয়মেন্ট

### হোস্টিং অ্যাকাউন্ট
- **হোস্টিং:** cPanel (Jupiter), 5GB প্যাকেজ।
- **প্রাইভেট তথ্য:** সার্ভার IP, ইউজারনেম আর নেমসার্ভার আছে `deploy/hosting.local.md`-এ। এই ফাইল **git-এ যায় না**, কারণ রিপো পাবলিক।
- **ডিরেক্টরি:** নিচের পাথে `/home/nokshirong/` ব্যবহার করা হয়েছে।

> 🔒 **পাসওয়ার্ড, API key বা সার্ভারের তথ্য এই রিপোতে রাখা যাবে না।** রিপো পাবলিক: https://github.com/snsbd247/nokshirong
>
> **এখনো যাচাই বাকি (cPanel-এ লগইন করে দেখতে হবে):**
> - **PHP ভার্শন:** MultiPHP Manager বা Select PHP Version-এ দেখতে হবে, ৮.২ বা তার বেশি লাগবে।
> - **`intl`, `fileinfo`, `gd`/`imagick` extension**
> - **SSH/Terminal অ্যাক্সেস**
> - **Composer**
> - **document root বদলানো যায় কিনা**
> - **Cron Jobs মেনু**
> - **MySQL ভার্শন**
>
> **৫GB কোটা:**
> - প্রোডাক্টের ছবি WebP-তে কমপ্রেস করে রাখতে হবে।
> - পুরনো লগ নিয়মিত মুছতে হবে।
> - ব্যাকআপ সার্ভারের বাইরে রাখতে হবে (Google Drive ইত্যাদি), যাতে কোটা না ভরে।

```
/home/CPUSER/nokshirong/backend/          ← পুরো Laravel (app, vendor, .env, storage) — ওয়েবে খোলা নয়
/home/CPUSER/nokshirong/backend/public/   ← ডকুমেন্ট রুট (Domains থেকে বদলে, অথবা public_html → symlink)
```
- **Release:** লোকালে `deploy/build-release.ps1` — React build + `composer install --no-dev -o` + zip (`.env`, টেস্ট, লগ, ব্যাকআপ, লোকাল আপলোড বাদ)। সার্ভারে Node বা Composer লাগে না।
- **সার্ভারে:** `migrate --force`, `db:seed --force` (প্রথমবার), `storage:link`, `optimize`, `filament:optimize`।
- **যাচাই:** `php artisan app:live-check` — PHP/extension, APP_DEBUG/HTTPS/secure cookie, DB/মাইগ্রেশন, Super Admin, ডেলিভারি জোন, build, storage link, cron heartbeat, mysqldump, SMTP, ইন্টিগ্রেশনগুলোর মোড। FAIL থাকলে exit code 1।
- **production `.env` টেমপ্লেট:** `deploy/env.production.example`। ধাপে ধাপে গাইড: [deploy/deploy.md](deploy/deploy.md)।

## ৮. কনফিগারেশন

**`.env` (শুধু সিস্টেম/fallback):**
```
APP_URL, APP_LOCALE=en, APP_FALLBACK_LOCALE=en, DB_*, MAIL_*, QUEUE_CONNECTION=database
APP_POWERED_BY   (প্রিন্টের নিচে, ডিফল্ট "Powered by Sync & Solutions IT")
APP_ADMIN_FOOTER (অ্যাডমিন প্যানেল/লগইনের নিচের কপিরাইট, {year} = এই বছর; খালি = লুকানো; v1.35.2)
```

**অ্যাডমিন সেটিংস (`settings` টেবিল, encrypted, Filament থেকে ইনপুট):**

| গ্রুপ | কী |
|---|---|
| payment.bkash | mode (sandbox/live), app_key, app_secret, username, password |
| courier | default (pathao), pathao.{client_id, client_secret, username, password, store_id, sandbox}, steadfast.{api_key, secret_key, webhook_token} |
| sms | primary (bulksmsbd/greenweb), backup, bulksmsbd.{api_key, sender_id}, greenweb.{token} |
| whatsapp | phone_number_id, access_token, verify_token, app_secret |
| fraud | enabled, threshold (50), action_hold (true), action_require_advance (true), cache_hours (24) |
| delivery | দাম থাকবে `delivery_zones` টেবিলে (ঢাকার ভিতরে/বাইরে), Filament রিসোর্স দিয়ে বদলানো যাবে |
| marketing | pixel_id, capi_token (encrypted), capi_test_code, purchase_on (placed/confirmed), exclude_risky (true), gtm_id, ga4_id — pixel_id/gtm_id/ga4_id/purchase_on public (`/api/bootstrap`) |
| autocall | enabled, provider (test), delay (5), quiet_from (21:00), quiet_to (09:00), retries (2), retry_gap (30), daily_limit (200), message, webhook_token (encrypted) — v1.22.0 |
| general | site_name, phone (01315556633), address, whatsapp_number, social links, default_locale (en), order_list_products ('1' = Orders তালিকায় পণ্য+পরিমাণ, v1.21.4) |

কোনো secret কোডে hardcode করা যাবে না।

## ৯. সিকিউরিটি ও পারফরম্যান্স

- **ইনপুট আর অ্যাক্সেস কন্ট্রোল:**
  - সব ইনপুট FormRequest বা Filament validation দিয়ে যাচাই হবে।
  - CSRF সুরক্ষা থাকবে।
  - Filament অ্যাক্সেস: `canAccessPanel()` শুধু admin টাইপ ইউজারের জন্য খোলা। রিসোর্সভিত্তিক অ্যাক্সেস `canAccess()` দিয়ে (Order Staff ক্যাটালগ/সেটিংস দেখে না)।
- **রেট লিমিট:**

  | কী | সীমা |
  |---|---|
  | অর্ডার | প্রতি IP-তে মিনিটে ৫ |
  | OTP | প্রতি ফোনে ঘণ্টায় ৫ |
  | লগইন | throttle |

- **অর্ডার ফর্মে স্প্যাম ঠেকানো:** Honeypot + (ঐচ্ছিক) reCAPTCHA v3
- **Webhook আর পেমেন্ট:**
  - Webhook-এর token বা signature যাচাই হবে।
  - বিকাশ পেমেন্ট সার্ভার থেকে execute আর query না করে paid মার্ক করা যাবে না।
- **ফ্রড ডাটা:** শুধু অ্যাডমিন বা স্টাফ দেখতে পাবে। কাস্টমারের API রেসপন্সে কখনো যাবে না।
- **ফেজ ৮-এ যোগ হয়েছে:**
  - `SecurityHeaders` middleware: `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, production-এ HTTPS হলে HSTS। (CSP দেয়া হয়নি — Pixel/GTM/Filament-এর inline script ভেঙে যেত।)
  - `App\Support\SafeHtml` (symfony/html-sanitizer): প্রোডাক্ট বিবরণ, স্ট্যাটিক পেজ আর ল্যান্ডিং rich text API থেকে যাওয়ার আগে sanitize — stored XSS ঠেকাতে।
  - `GET /api/session`: গেস্ট হলে `{user: null}` (401 নয়)।
  - `public/.htaccess`: লুকানো ফাইল (`.env` ইত্যাদি) ব্লক, gzip, ছবি ৩০ দিন আর hash-যুক্ত JS/CSS ১ বছর ক্যাশ।
  - অ্যাডমিনে আপলোড করা JPG/PNG → WebP (সর্বোচ্চ ১৬০০px, `App\Services\Media\ImageOptimizer`)। v1.53.0 থেকে সত্যিই চলে: `FileUpload::configureUsing(..., isImportant: true)`, নইলে Filament-এর `setUp()` নিজের সেভ বসিয়ে দেয়।
  - শুধু ছবির ঘরে (`ImageOptimizer::wants()`)। `branding/`, `og_image` আর যে ঘরে PDF-ও চলে সেখানে আসল ফাইল থাকে। EXIF দেখে সোজা করে; ছবি মেমরিতে না ধরলে আসলটা রাখে।
  - ব্যাকআপ: `backup:run` (mysqldump, পাসওয়ার্ড শুধু `MYSQL_PWD` env-এ; gzip; ১৪ দিন; চাইলে ইমেইলে বাইরে কপি)। config: `config/backup.php` (`BACKUP_MYSQLDUMP_PATH`, `BACKUP_KEEP_DAYS`, `BACKUP_MAIL_TO`)।
  - `composer audit` আর `npm audit`: কোনো vulnerability নেই (2026-12-01)।
- **পারফরম্যান্স:**
  - **প্রথম দেখা (v1.55.1, `App\Services\Storefront\FirstPaint`, `SpaController` থেকে):** HTML-এ প্রথম ব্যানার আর ফন্টের `preload`, ওই পেজের JS-এর `modulepreload` (`public/app/manifest.json` থেকে), আর `window.__DATA__` (bootstrap; `/`-এ home-ও)। CSS-ও HTML-এর ভেতরে (`<style data-app>`, v1.55.2)। সব পেজে লাগে এমন ছোট অংশ `main.tsx`-এ import করা, যাতে আলাদা ফাইল না হয়। API-এর একই JSON; কোনো ভুল হলে বাদ পড়ে, ফ্রন্টএন্ড আগের মতো API ডাকে। `/lp/`-এ বসে না। ব্যানারের `srcset`/`sizes` দুই জায়গায় হুবহু এক রাখতে হবে: `FirstPaint` আর `frontend/src/lib/banner.ts`।
  - **ছোট ছবি (`App\Services\Media\SmallImage`):** পাবলিক ডিস্কের `thumbs/`-এ WebP কপি, প্রথম দরকারে তৈরি, এক রিকোয়েস্টে সর্বোচ্চ ৬টা। API-তে `image_sm`, `image_md`, `logo_sm`, `logo_round_sm`। ফোল্ডারটা মুছলেও আবার তৈরি হয়; `BackupRun` এটা বাদ দেয়।
  - **ফন্ট:** Hind Siliguri আর Baloo Da 2 `frontend/src/fonts/`-এ (OFL লাইসেন্সসহ), মাপ মেলানো fallback, তাই পেজ সরে না।
  - **ট্র্যাকার (`lib/loadTracker.ts`):** দোকানের পেজে Pixel/GTM/GA4-এর স্ক্রিপ্ট `load`-এর ১.৫ সেকেন্ড পরে বা প্রথম ছোঁয়ায় নামে, ইভেন্ট সারিতে জমা থাকে। `/lp`, `/checkout`, `/order`-এ সাথে সাথে।
  - **তালিকার পণ্যে আলাদা query নয় (v1.55.2):** `Branches::onlineStock()`-এ `hasVariants` দিতে হবে, নইলে পণ্যপ্রতি একটা query।
  - DB ইনডেক্সের তালিকা [database_schema.md](database_schema.md)-এ।
  - API রেসপন্স ক্যাশ হবে।
  - ছবি WebP ফরম্যাটে থাকবে আর lazy load হবে।
