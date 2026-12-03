# CHANGELOG

ভার্শন নম্বর থাকে `backend/VERSION` ফাইলে (অ্যাপে `config('app.version')`)। নতুন রিলিজে এখানে **উপরে** যোগ করতে হয়, আর প্রতিটা ক্লায়েন্ট-ইনস্টলে `php artisan app:update` চালাতে হয়।

## 1.9.0 — 2026-12-03 (ব্যবসার ধরন: অনলাইন / POS / মার্কেটপ্লেস)
- **নতুন মডিউল "Online store" (`storefront`):** ডিফল্ট চালু। বন্ধ করলে সফটওয়্যার শুধু দোকানের (POS) সফটওয়্যার হিসেবে চলে।
- **Settings → Modules-এ "Business type":** এক ক্লিকে বেছে নেয়া যায়:
  - শুধু অনলাইন দোকান
  - শুধু দোকান (POS)
  - অনলাইন + দোকান
  - মার্কেটপ্লেস (অনলাইন + ভেন্ডর)
  - সব একসাথে
  - কাস্টম
  - শুধু Platform owner বদলাতে পারেন।
- **নির্ভরতা:**
  - Landing pages চালাতে Online store লাগে। Multi-vendor চালাতে Online store বা POS লাগে।
  - Online store আর POS দুটোই বন্ধ করা যায় না।
  - নির্ভরশীল সুইচ ধূসর হয়ে যায়, পাশে কারণ লেখা থাকে।
- **অনলাইন বন্ধ থাকলে:**
  - ওয়েবসাইটে "দোকানের পরিচয়" পাতা দেখায়: নাম, লোগো, ঠিকানা, ফোন, খোলার সময়, ম্যাপ, সোশ্যাল লিংক।
  - স্টোরফ্রন্ট API 404 দেয়। robots-এ পুরো সাইট বন্ধ, sitemap খালি, ফেসবুক ফিড বন্ধ।
  - অ্যাডমিনে কুরিয়ার, বিকাশ পেমেন্ট, ডেলিভারি জোন, ব্যানার, রিভিউ, নিউজলেটার, Abandoned carts, Pages, Blocklist, Homepage, Visitors আর "Create order" লুকানো থাকে; URL সরাসরি খুললেও 404 আসে।
  - বিকাশ callback, কুরিয়ার webhook আর cron চালু থাকে, যাতে আগের অর্ডারগুলো শেষ করা যায়।
- **ড্যাশবোর্ড:**
  - শুধু দোকান হলে কার্ডে Bills, Sales, Open shifts, Due to collect আর Customers দেখায়।
  - "Orders by Source"-এর জায়গায় "Shop counters" (খোলা শিফট) দেখায়।
  - Quick Actions ধরন অনুযায়ী বদলায় (Open POS, POS report...)।
- **Settings → General:** নতুন ঘর "Opening hours" আর "Google Maps link"।
- **ইনস্টলার:** `app:install --mode=online|pos|online_pos|marketplace|all`, অথবা প্রশ্ন করে জেনে নেয়।
- **ডাটা:** কোনো ডাটা মোছা হয় না। আবার চালু করলে সব আগের মতো ফিরে আসে। মাইগ্রেশন নেই।

## 1.8.0 — 2026-12-03 (POS মডিউল)
- **POS (দোকানের কাউন্টারে বিক্রি):** মডিউল ডিফল্ট **বন্ধ**, Platform owner Settings → Modules থেকে চালু করবেন। এরপর সফটওয়্যার একসাথে ই-কমার্স আর POS দুটো হিসেবেই চলবে।
- **বিক্রির স্ক্রিন** (`/admin/pos`):
  - বারকোড স্ক্যান (SKU) বা নাম দিয়ে খোঁজা, ক্যাটাগরির বাটন, ভ্যারিয়েন্ট বাছাই, দোকানের স্টক।
  - কার্ট, ক্যাশিয়ারের ছাড় (সীমাসহ), কুপন, VAT।
  - কাস্টমারের ফোন দিলে নাম, বাকি আর ওয়ালেট দেখায়; না দিলে "Walk-in"।
  - Hold/Recall করা যায়, Full screen চালু করা যায়।
- **পেমেন্ট:**
  - Cash (কত দিল, কত ফেরত), Card, bKash, Nagad, Bank, Wallet।
  - এক বিলে একাধিক পদ্ধতি দেয়া যায়।
  - বাকিতে বিক্রি করা যায় (ফোন লাগবে)। বাকি পরে **Due collection** দিয়ে নেয়া যায়।
- **রসিদ:** ৮০/৫৮mm থার্মাল প্রিন্ট, দোকানের নাম/লোগো/ঠিকানা সেটিং থেকে।
- **শিফট:**
  - শুরুর ক্যাশ দিয়ে খোলা হয়, মাঝে Cash in/out করা যায়।
  - বন্ধ করার সময় গোনা ক্যাশ দিতে হয়, প্রত্যাশিত অঙ্কের সাথে পার্থক্য দেখায়।
  - Z-রিপোর্ট প্রিন্ট হয়।
- **মেনু (POS গ্রুপ):** Sell, Shifts, POS report (পদ্ধতি/ক্যাশিয়ার/কাউন্টার, সবচেয়ে বেশি বিক্রি, দোকান বনাম অনলাইন), Counters, POS settings।
- **Cashier রোল:** অ্যাডমিনে শুধু POS দেখে।
- **এক স্টক, এক অর্ডার টেবিল:**
  - POS বিক্রি `orders`-এ যায় (`source = pos`) আর সাথে সাথে Delivered হয়।
  - কাউন্টারের দোকানের স্টক কমে।
  - Orders-এ "POS" ট্যাব আছে। ড্যাশবোর্ড, Customer ledger আর হিসাবে নিজে থেকেই আসে।
- **হিসাব:** বিক্রিতে Sales + COGS + Customer receivable, প্রতিটা পেমেন্টে Cash/Bank/bKash/Nagad। নতুন হিসাব 1040 Nagad।
- **মাইগ্রেশন:** `create_pos_tables`।

## 1.7.3 — 2026-12-03
- **সাইডবার:** "Purchase & Suppliers" এখন **Purchases ⌄** গ্রুপ: Purchases, Suppliers আর Supplier ledger আলাদা মেনু। Customers-ও গ্রুপ: Customers আর Customer ledger।
- **Supplier ledger** (`/admin/suppliers/ledger`): সাপ্লায়ার বাছাই করে তারিখ অনুযায়ী কেনা (Received পারচেজ), পেমেন্ট আর চলতি বাকি; Opening/Closing balance, প্রিন্ট।
- **Customer ledger** (`/admin/customers-ledger`): ফোন বা নাম দিয়ে কাস্টমার খুঁজে অর্ডার, বিকাশ/ওয়ালেট পেমেন্ট, ডেলিভারিতে আদায়, বাতিল/রিটার্ন আর রিফান্ড; কাস্টমারের বাকি বা ফেরত পাওনা।
- Customers আর Suppliers তালিকায় প্রতিটা সারিতে 📖 Ledger বাটন। Accounting মডিউল বন্ধ থাকলেও লেজার কাজ করে।

## 1.7.2 — 2026-12-03
- ডোমেইন যাচাই: Settings → Payment & messaging → "Domain verification"-এ Google Search Console, Facebook (Meta Business) আর Bing-এর meta tag পেস্ট করলে সব পেজের `<head>`-এ বসে যায় (পুরো tag বা শুধু কোড — দুটোই চলে)।

## 1.7.1 — 2026-12-03 (নিরাপত্তা অডিট)
- **অ্যাকাউন্ট আর ওয়ালেট:**
  - কাস্টমার রেকর্ড আর ওয়ালেট এখন অ্যাকাউন্টে যুক্ত হয় শুধু OTP-যাচাই করা নিজের ফোনে।
  - স্টোরফ্রন্টের লগইন আর রিসেট এখন শুধু কাস্টমার অ্যাকাউন্টের জন্য।
  - একই অ্যাকাউন্টে বারবার ভুল পাসওয়ার্ড দিলে থ্রটল হয়।
  - বন্ধ করা অ্যাকাউন্টের পুরনো সেশন আর চলে না।
- **পেমেন্ট আর কুপন:**
  - বিকাশ callback বা রিফান্ড দুবার এলে আর দুবার জমা হয় না।
  - কুপনের ব্যবহার-সীমা একসাথে আসা অর্ডারেও ঠিক থাকে।
- **আপলোড:**
  - SVG, HTML আর স্ক্রিপ্ট ফাইল কোনো আপলোড ফিল্ডে নেয়া হয় না।
  - `/storage`-এ কোনো স্ক্রিপ্ট চলে না।
  - স্ট্যাটিক ফাইলেও নিরাপত্তা হেডার যায়, আর CSP দেয়া আছে।
- **ডাটা encrypt:**
  - ভেন্ডর আর কর্মীর NID এবং টাকা পাওয়ার অ্যাকাউন্ট DB-তে encrypted থাকে।
  - বিকাশ আর Pathao-এর টোকেন cache-এও encrypted থাকে।
  - ইমেইলের ব্যাকআপ যায় শুধু AES-256 জিপে, এর জন্য `.env`-এ `BACKUP_ZIP_PASSWORD` লাগবে।
- **লগ:**
  - লগইনের নিরাপত্তা লগ রাখা হয় (`storage/logs/security-*.log`, ৯০ দিন)।
  - প্রোডাকশনে OTP আর লগে লেখা হয় না।
- **ছোট ঠিক:**
  - রিপোর্ট CSV-তে ফর্মুলা আটকানো হয়েছে।
  - WhatsApp webhook-এ secret না থাকলে কিছু নেয় না।
  - কাস্টমার মোছার অনুমতি শুধু ম্যানেজার আর তার উপরের রোলের।
  - session আর log কনফিগে নিরাপদ ডিফল্ট।
  - `demo:purge` আসল ডাটা থাকা প্রোডাক্ট রেখে দেয়।
- **মাইগ্রেশন:** `security_hardening`।

## 1.7.0 — 2026-12-03 (ফেজ ১৫: Multi-vendor + Commission)
- মডিউল **ডিফল্ট বন্ধ**; Platform owner Settings → Modules থেকে চালু করেন। বন্ধ থাকলে ভেন্ডরের প্রোডাক্ট সাইটে দেখা যায় না আর `/vendor` প্যানেলে ঢোকা যায় না।
- ভেন্ডর: `/vendor/register` থেকে আবেদন (সেটিং-এ বন্ধ করা যায়) বা অ্যাডমিন নিজে যোগ করেন → অনুমোদন / সাসপেন্ড। আলাদা ভেন্ডর প্যানেল `/vendor`: ড্যাশবোর্ড, নিজের প্রোডাক্ট, অর্ডার (কাস্টমারের ফোন/ঠিকানা ছাড়া), আয়, ওয়ালেট ও টাকা তোলা, দোকানের প্রোফাইল।
- ভেন্ডরের প্রোডাক্ট: নতুন বা বদলালে অনুমোদনের অপেক্ষায় (Marketplace → Vendor products), অনুমোদনের পর সাইটে "Sold by"; দোকানের পাতা `/products?vendor=slug`।
- অর্ডার একই `orders` টেবিলে, আইটেমে `vendor_id`; ডেলিভারি দোকান করে, COD দোকানে।
- কমিশন: % বা প্রতি পিসে ৳; অগ্রাধিকার প্রোডাক্ট → ক্যাটাগরি (না থাকলে মূল ক্যাটাগরি) → ভেন্ডর → ডিফল্ট (Settings → Marketplace)। ডেলিভারিতে আয়ের লাইন, ডেলিভারির পর ফেরতে উল্টো লাইন।
- হোল্ডের দিন (ডিফল্ট ৭) পার হলে আয় ভেন্ডরের ওয়ালেটে (`marketplace:settle`, প্রতিদিন রাত ২:৩০); ভেন্ডর টাকা তোলার অনুরোধ দেন → অ্যাডমিন পাঠিয়ে "Paid" (TrxID) বা Reject (টাকা ফেরত)। স্টেটমেন্ট A4 প্রিন্ট।
- হিসাব: নতুন হিসাব 2060 Vendor payable আর 5040 Vendors' share of sales; ভেন্ডরের মালের কেনা দাম ০ (COGS-এ যায় না)।
- মাইগ্রেশন: `vendors`, `vendor_earnings`, `vendor_payouts`; `products` (vendor_id, approval_status, approval_note, commission_type/value), `categories` (commission_type/value), `order_items.vendor_id`, `users.type`-এ `vendor`।

## 1.6.0 — 2026-12-03 (ফেজ ১৪: HRM)
- কর্মী (ডিপার্টমেন্ট, পদবি, বেতনের কাঠামো, কাগজপত্র, অ্যাডমিন লগইনের সাথে যুক্ত করা), হাজিরা (দৈনিক শিট, CSV ইমপোর্ট, "My HR" থেকে নিজে চেক-ইন/আউট, দেরি ধরা), ছুটি (ধরন, বছরের ব্যালেন্স, আবেদন/অনুমোদন), ছুটির দিন, সাপ্তাহিক ছুটি।
- বেতনের অগ্রিম/লোন (কিস্তিতে কাটা), মাসিক Payroll: কাজের দিন, অনুপস্থিতি, ওভারটাইম, বোনাস, কাটা → অনুমোদন → পেমেন্ট; Payslip A4 প্রিন্ট (কর্মী নিজেরটা দেখতে পারে)। সব হিসাবে এন্ট্রি।
- মাইগ্রেশন: departments, designations, employees, holidays, leave_types (৪টা ডিফল্ট), leave_requests, attendances, salary_advances, payroll_runs, payslips। নতুন হিসাব 1300 Staff advances & loans।

## 1.5.0 — 2026-12-03 (ফেজ ১৩: Wallet)
- কাস্টমার ওয়ালেট (store credit, নগদে তোলা যায় না): রিটার্নের টাকা, ডেলিভারির পর ক্যাশব্যাক (সেটিং-এ %), দোকানের দেয়া ক্রেডিট।
- checkout-এ লগইন করা কাস্টমার ওয়ালেটের টাকা ব্যবহার করতে পারে; অর্ডার বাতিল বা ডেলিভারির আগে ফেরত এলে টাকা ওয়ালেটে ফেরে; ডেলিভারির পর ফেরতে ক্যাশব্যাক কেটে নেয়া হয়।
- অ্যাকাউন্টে Wallet পাতা; অ্যাডমিনে Customer wallets (জমা/কাটা, লেনদেন)। সব লেনদেন হিসাবে ("Customer wallet (store credit)", "Cashback & rewards")।
- মাইগ্রেশন: wallets, wallet_transactions, orders.wallet_used।

## 1.4.0 — 2026-12-03 (ফেজ ১২: Returns & Damage)
- রিটার্ন: কাস্টমার অ্যাকাউন্ট থেকে অনুরোধ (পণ্য, পরিমাণ, কারণ, ছবি; ডেলিভারির পর নির্দিষ্ট দিনের মধ্যে), অ্যাডমিন থেকে তৈরি, অর্ডার "Returned" হলে কুরিয়ার রিটার্ন (RTO) নিজে থেকে। ধাপ: অনুমোদন → মাল গ্রহণ + QC (স্টকে / নষ্ট / মেরামত / সাপ্লায়ারে) → টাকা ফেরত (ক্যাশ/বিকাশ/ব্যাংক) বা বদল।
- Returns মডিউল চালু থাকলে "Returned" অর্ডারের মাল QC-র পরে স্টকে ঢোকে (আগে সাথে সাথে ঢুকত)।
- ড্যামেজ: গুদামে নষ্ট মাল এন্ট্রি (স্টক থেকে বাদ, ক্ষতি হিসাবে), নিষ্পত্তি: মেরামত হয়ে স্টকে, সাপ্লায়ারে ফেরত (ক্রেডিট), ক্লিয়ারেন্স বিক্রি।
- রিপোর্ট: পণ্য অনুযায়ী রিটার্নের হার, কারণ, কুরিয়ারের RTO হার, ড্যামেজের ক্ষতি।
- মাইগ্রেশন: return_requests, return_items, damage_records।

## 1.3.0 — 2026-12-03 (ফেজ ১১: Inventory)
- একাধিক গুদাম (Warehouses; ডিফল্ট থেকে অনলাইন অর্ডার), স্টক লেজার (Stock movements), ট্রান্সফার, স্টক গণনা (শিট, পার্থক্য হিসাবে), ব্যাচ ও মেয়াদ (FEFO), reorder level → এক ক্লিকে Purchase order, বারকোড লেবেল (A4, Code 128)।
- কেনা দাম এখন weighted average (অন্য খরচ ভাগ করে)। স্টকের চেয়ে বেশি বাদ দেয়া যায় না।
- মাইগ্রেশন: warehouses, warehouse_stocks, stock_movements, stock_transfers(+items), stock_counts(+items), product_batches; products.reorder_level/track_batches; purchases.warehouse_id; purchase_items.batch_no/expiry_date। এখনকার স্টক "Main warehouse"-এ।

## 1.2.0 — 2026-12-03 (ফেজ ১০: Accounting)
- ডাবল-এন্ট্রি হিসাব: Chart of accounts, ভাউচার (Journal / Payment / Receipt / Contra, A4 প্রিন্ট), রিপোর্ট (P&L, Balance sheet, Trial balance, Ledger, Cash/bank book, Receivable & payable aging), Opening balances, বই লক, বছর ক্লোজিং।
- অটো-এন্ট্রি: অর্ডার ডেলিভারি (বিক্রি + COGS), রিটার্ন (উল্টো), বিকাশ পেমেন্ট/রিফান্ড, কুরিয়ার COD, পারচেজ Received, সাপ্লায়ার পেমেন্ট (নতুন `supplier_payments`), খরচ।
- VAT (ডিফল্ট বন্ধ): হার + দাম VAT-সহ কিনা; checkout, ল্যান্ডিং, ইনভয়েসে দেখায়।
- মাইগ্রেশন: accounts, journal_entries, journal_lines, supplier_payments, expenses.account_id, order_items.unit_cost, orders.vat_amount।

## 1.1.0 — 2026-12-03 (ফেজ ৯: White-label + মডিউল + ইনস্টলার)
- দোকানের নাম, লোগো, ছোট লোগো, favicon, ফুটারের লেখা — সব Settings → General থেকে; কোডে কোনো দোকানের নাম নেই।
- ওয়েবসাইটের রং Settings → Theme colors থেকে।
- Platform owner (`app:platform-owner`) আর Settings → Modules: মডিউল চালু/বন্ধ (Landing pages, Purchase, Expenses, Visitors; পরের মডিউলগুলো "coming")।
- নতুন ক্লায়েন্টের ইনস্টলার `php artisan app:install`, আপডেট `php artisan app:update`।
- ক্লায়েন্ট প্রোফাইল: `Database\Seeders\Clients\NokshiRongProfile`।
- মাইগ্রেশন: `users.is_platform_owner`।

## 1.0.0 — 2026-12-02 (ফেজ ১–৮)
- স্টোরফ্রন্ট, ল্যান্ডিং পেজ, অর্ডার, কাস্টমার অ্যাকাউন্ট, বিকাশ, SMS/WhatsApp, কুরিয়ার, ফ্রড চেক, রিপোর্ট, পারচেজ, খরচ, ভিজিটর, অ্যাডমিন v3।
