# CHANGELOG

ভার্শন নম্বর থাকে `backend/VERSION` ফাইলে (অ্যাপে `config('app.version')`)। নতুন রিলিজে এখানে **উপরে** যোগ করতে হয়, আর প্রতিটা ক্লায়েন্ট-ইনস্টলে `php artisan app:update` চালাতে হয়।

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
