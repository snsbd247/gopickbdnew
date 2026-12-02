# development_history.md — ডেভেলপমেন্ট লগ

> **নিয়ম:**
> - প্রতিটা কাজ শেষে নতুন এন্ট্রি **উপরে** যোগ করতে হবে।
> - প্রতিটা এন্ট্রিতে থাকবে: তারিখ, ফেজ, কী করা হলো, কোন ফাইল বা মাইগ্রেশন বদলালো, টেস্টের ফলাফল, আর কী বাকি বা কোন সমস্যা জানা আছে।
> - কাজ শুরুর আগে "বর্তমান অবস্থা" সেকশন দেখে নিতে হবে।

## বর্তমান অবস্থা

| বিষয় | অবস্থা |
|---|---|
| বর্তমান ফেজ | **ফেজ ১৪ সম্পন্ন** (v1.6.0), ফেজ ১০–১৪ লাইভে। বাকি: ১৫ — Multi-vendor + Commission। মালিকের নির্দেশ: ফেজ ১২ শেষে একসাথে লাইভে ডেপ্লয়। সাইট লাইভ https://nokshirong.com। বাকি মালিকের কাজ: ডেলিভারি চার্জ, প্রোডাক্ট/ক্যাটাগরি, ইন্টিগ্রেশনের key। |
| কোড | `backend/` (Laravel 12.74 + Filament 3.3), `frontend/` (React 19 + Vite 8 + Tailwind 4) |
| টেস্ট | ব্যাকএন্ড: ১৯০টা টেস্ট পাস। ফ্রন্টএন্ড lint: ০ সতর্কবার্তা। রেসপন্সিভ: ৫ সাইজ × ১০ পেজে overflow নেই। ফ্রন্টএন্ড: `tsc` ঠিক আছে, build সফল, ব্রাউজারে পুরো অর্ডার প্রক্রিয়া (e2e) চালিয়ে দেখা হয়েছে। |
| পরবর্তী ধাপ | মালিক অ্যাডমিনে: পাসওয়ার্ড বদল → ডেলিভারি জোন চালু (চার্জসহ) → ক্যাটাগরি/প্রোডাক্ট/ব্যানার → ইন্টিগ্রেশন key (sandbox → live, deploy.md §১০)। তারপর `app:live-check`-এ FAIL শূন্য। |
| ব্লকার | কোডে নেই। লাইভ `app:live-check`: ১ FAIL (ডেলিভারি জোন — মালিকের সিদ্ধান্ত), ৭ WARN (SMTP, ব্যাকআপ ইমেইল, বিকাশ/SMS/WhatsApp/কুরিয়ার/Pixel key)। |

### লোকালে চালানো
- **Backend:** `cd backend && php artisan serve` → http://127.0.0.1:8000। অ্যাডমিন `/admin`, লগইন তথ্য `backend/.env`-এর `ADMIN_EMAIL`/`ADMIN_PASSWORD`-এ (gitignored)।
- **Frontend dev:** `cd frontend && npm run dev` → http://127.0.0.1:5173
- **Production build:** `npm run build`, আউটপুট যায় `backend/public/app`-এ।

### ফেজ চেকলিস্ট (মোট ১৫টা: বিস্তারিত plan.md §১৪ আর §১৪.ক)
- [x] ১. সেটআপ + ক্যাটালগ (2026-12-01)
- [x] ২. কার্ট, চেকআউট ও অর্ডার ম্যানেজমেন্ট (2026-12-01)
- [x] ৩. ল্যান্ডিং পেজ সিস্টেম (2026-12-01)
- [x] ৪. কাস্টমার অ্যাকাউন্ট, ম্যানুয়াল অর্ডার ও ট্র্যাকিং (2026-12-01)
- [x] ৫. পেমেন্ট (বিকাশ PGW) ও নোটিফিকেশন (WhatsApp/SMS) (2026-12-01)
- [x] ৬. কুরিয়ার ও ফ্রড চেক (2026-12-01)
- [x] ৭. মার্কেটিং, রিপোর্ট ও SEO (2026-12-01)
- [x] ৮. টেস্টিং, সিকিউরিটি ও লাইভ ডেপ্লয় (2026-12-01)
- [x] ৯. White-label + মডিউল ব্যবস্থা + ইনস্টলার (2026-12-03)
- [x] ১০. Accounting (2026-12-03)
- [x] ১১. Inventory (2026-12-03)
- [x] ১২. Returns & Damage (2026-12-03)
- [x] ১৩. Wallet (2026-12-03)
- [x] ১৪. HRM (2026-12-03)
- [ ] ১৫. Multi-vendor + Commission

---

## লগ

### 2026-12-03 — ফেজ ১৪: HRM ✅
- **কর্মী:** কোড, ব্যক্তিগত তথ্য, ছবি, কাগজপত্র (ছবি/PDF), ডিপার্টমেন্ট আর পদবি (ফর্ম থেকেই নতুন বানানো যায়), বেতনের কাঠামো (মূল + ৪টা ভাতা), বেতন দেয়ার পদ্ধতি। চাইলে অ্যাডমিন লগইনের সাথে যুক্ত করা যায়।
- **হাজিরা:** দিনের শিট (অবস্থা আর সময় বদলালেই সেভ, "সবাই উপস্থিত"), CSV ইমপোর্ট (বায়োমেট্রিক মেশিন বা Excel থেকে), "My HR" থেকে নিজে চেক-ইন/আউট (অফিস শুরুর ১৫ মিনিট পরে এলে Late)।
- **ছুটি:** ৪টা ডিফল্ট ধরন (Casual ১০, Sick ১৪, Annual, Unpaid), বছরের ব্যালেন্স, ছুটির দিন আর সাপ্তাহিক ছুটি বাদে দিন গোনা, একই দিনে দুটো আবেদন হয় না। অনুমোদন হলে হাজিরায় "leave" বসে।
- **Payroll:** এক দিনের বেতন = মাসিক ÷ ৩০, ওভারটাইম = মূল ÷ ২০৮ × ২ প্রতি ঘণ্টা। অনুপস্থিতি = কাজের দিন − উপস্থিত − বেতনসহ ছুটি। যার কোনো হাজিরা নেই সে পুরো উপস্থিত ধরা হয়। মাসের মাঝে যোগ দিলে আগের দিনগুলো কাটে। অগ্রিমের কিস্তি কাটে। Draft অবস্থায় ঘর বদলানো যায়, তারপর Approve, তারপর Paid।
- **হিসাব:** অগ্রিম দিলে Staff advances / ক্যাশ। অনুমোদনে Salaries & wages (অর্জিত বেতন) / Salaries payable + Staff advances (কিস্তি) + Other income (অন্য কাটা)। পেমেন্টে Salaries payable / ক্যাশ-ব্যাংক।
- **Payslip:** A4, প্রতিজন আলাদা পাতায়। কর্মী নিজে শুধু অনুমোদিত নিজের payslip দেখতে পারে, অন্যদেরটা নয়।
- **ধরা পড়া ভুল:** নতুন মডেলে DB ডিফল্ট মান থাকে না (`status` null)। HR মডেলগুলোতে `$attributes` দেয়া হয়েছে (Account-এর মতো)।
- টেস্ট: `HrmTest` (৪) — মোট ১৯০টা পাস। ব্রাউজারে ১১টা পেজ ১৩৬৬px-এ (আড়াআড়ি স্ক্রল নেই, JS error নেই)।

### 2026-12-03 — ফেজ ১৩: Wallet ✅
- **ওয়ালেট:** কাস্টমারের নামে একটা ওয়ালেট আর অপরিবর্তনীয় লেনদেনের লেজার। ব্যালেন্সের বেশি খরচ করা যায় না। কাস্টমারের টাকা নগদে তোলা যায় না (store credit, মালিকের সিদ্ধান্ত)।
- **টাকা ঢোকে:** রিটার্নের "Store credit" রিফান্ড থেকে, ডেলিভারির পর ক্যাশব্যাক থেকে (শুধু অ্যাকাউন্টওয়ালা কাস্টমার; ডেলিভারির পর ফেরত এলে কেটে নেয়া হয়), আর অ্যাডমিনের ক্রেডিট থেকে (কারণ লিখতে হয়)।
- **খরচ:** checkout-এ লগইন করা কাস্টমার "Use wallet balance" বেছে নিতে পারে। টাকাটা অগ্রিম হিসেবে ধরা হয়, তাই COD বা বিকাশে বাকিটা দিতে হয়। অর্ডার বাতিল হলে বা ডেলিভারির আগে ফেরত এলে টাকা ওয়ালেটে ফেরে।
- **হিসাব:** ওয়ালেটের টাকা দোকানের দেনা ("Customer wallet (store credit)")। রিফান্ড যায় Sales returns থেকে; checkout-এ খরচ হলে Customer advances-এ যায়; ক্যাশব্যাক আর ক্রেডিট নতুন হিসাব 6040 "Cashback & rewards" থেকে।
- **টেস্ট:** `WalletTest` (৫)।

### 2026-12-03 — ফেজ ১২: Returns & Damage ✅
- **রিটার্নের ধাপ:** অনুরোধ (কাস্টমার অ্যাকাউন্ট থেকে, ছবি ৩টা পর্যন্ত, ডেলিভারির পর ৭ দিনের মধ্যে — সেটিং থেকে বদলানো যায়) → অনুমোদন (অ্যাডমিনের বানানো আর RTO নিজে থেকে অনুমোদিত) → মাল গ্রহণ + QC (প্রতিটা পণ্য: স্টকে / নষ্ট / মেরামত / সাপ্লায়ারে) → টাকা ফেরত (ক্যাশ/বিকাশ/ব্যাংক, কোথা থেকে দেয়া, রেফারেন্স) বা বদল।
- **কুরিয়ার রিটার্ন:** অর্ডার "Returned" হলে (হাতে বা Pathao/Steadfast সিঙ্কে) নিজে থেকে RTO তৈরি হয়। Returns চালু থাকলে মাল QC-র পরে স্টকে ঢোকে। মডিউল বন্ধ থাকলে আগের মতো সাথে সাথে ঢোকে।
- **হিসাব:** আংশিক রিটার্নে (অর্ডার Delivered) ভালো মাল ফেরত গেলে Inventory বাড়ে আর COGS কমে; টাকা ফেরত যায় Sales returns থেকে; নষ্ট মালের খরচ আগেই COGS-এ। RTO বা Returned অর্ডারে ভালো মাল শুধু স্টকে ঢোকে; নষ্ট মাল Damage & write-off / Inventory; অগ্রিম ফেরত Customer advances থেকে। গুদামের ড্যামেজ লেজারে "damage" হিসেবে যায় (Damage & write-off)। নিষ্পত্তি: মেরামত হলে ক্ষতি উল্টে স্টকে, সাপ্লায়ার ক্রেডিট দিলে Supplier payable কমে, ক্লিয়ারেন্স বিক্রির টাকা ক্ষতি কমায়।
- **রিপোর্ট:** সবচেয়ে বেশি ফেরত আসা পণ্য (হার %), কারণ, কুরিয়ারের RTO হার, ড্যামেজের ক্ষতি (৩০/৯০/৩৬৫ দিন)।
- **ওয়ালেট:** "Store credit" রিফান্ড অপশন থাকলেও ফেজ ১৩-এর আগে চালু হবে না।
- **টেস্ট:** `ReturnsTest` (৫)। দুটো পুরোনো টেস্ট বদলানো হয়েছে: কুরিয়ার রিটার্ন এখন QC-র পরে স্টকে ঢোকে; আর প্রোডাক্ট API-র "কেনা দাম ফাঁস হয় না" টেস্ট এলোমেলোভাবে ব্যর্থ হতো (ফ্যাক্টরির slug-এ র‍্যান্ডম "700"), এখন শুধু ঘরের মান দেখে। মোট ১৮১টা পাস।

### 2026-12-03 — ফেজ ১১: Inventory ✅
- **গুদাম আর লেজার:** `StockService` দিয়ে সব স্টক বদল হয়: অর্ডার (আগে ডিফল্ট গুদাম, তারপর যেখানে আছে), ক্যানসেল/রিটার্ন (যেখান থেকে গিয়েছিল সেখানে ফেরত), পারচেজ Received ("Receive into" গুদামে), হাতে অ্যাডজাস্ট, ট্রান্সফার, গণনা। প্রোডাক্ট ফর্ম/CSV-এর বদল `StockObserver` লেজারে লেখে। মাইগ্রেশনে এখনকার সব স্টক Main warehouse-এ বসেছে; লোকালে ২,৩৪৪ লাইন, মোট ৪৪,৬৩৩, প্রোডাক্টের মোটের সাথে মিলেছে।
- **কেনা দাম:** weighted average, পারচেজের অন্য খরচও ভাগ করে ধরা হয়। আগে শেষ কেনা দামটাই বসত।
- **গণনা:** শিটে গোনা সংখ্যা লিখলেই সেভ হয়। Complete করলে পার্থক্য অ্যাডজাস্ট হয় আর হিসাবে "Inventory adjustment"-এ এন্ট্রি যায় (অ্যাডজাস্ট আর ড্যামেজও)।
- **ব্যাচ/মেয়াদ:** প্রোডাক্টে "Track batches" চালু থাকলে পারচেজে ব্যাচ আর মেয়াদ দেয়া যায়। বিক্রিতে FEFO। মেয়াদ শেষ বা ৩০ দিনের মধ্যে শেষ হবে এমন ব্যাচের কার্ড দেখায়।
- **Reorder:** প্রোডাক্টে "Reorder at" (খালি থাকলে ৫)। Stock levels থেকে বাছাই করে "Create purchase order" দিলে ড্রাফট PO তৈরি হয় (reorder level-এর দ্বিগুণ পর্যন্ত)।
- **লেবেল:** `admin/labels`। নিজস্ব Code 128 বারকোড (SVG), A4-এ ৩×৮।
- **আচরণ বদল:** স্টকের চেয়ে বেশি বাদ দিলে আগে চুপচাপ ০ হয়ে যেত, এখন আটকায় আর কারণ দেখায়। দুটো পুরোনো টেস্ট নতুন আচরণ অনুযায়ী বদলানো হয়েছে।
- টেস্ট: `InventoryTest` (৫) — মোট ১৭৬টা পাস। ব্রাউজারে ৭টা পেজ ১৩৬৬px-এ (আড়াআড়ি স্ক্রল নেই, JS error নেই)।

### 2026-12-03 — ফেজ ১০: Accounting ✅
- **ইঞ্জিন:** `Ledger` (ডেবিট = ক্রেডিট, গ্রুপ/বন্ধ হিসাবে নয়, লক তারিখ, উল্টো এন্ট্রি, ভাউচারের ধরনের নিয়ম), `ChartOfAccounts` (৩২টা ডিফল্ট হিসাব, খরচের ক্যাটাগরির নিজস্ব হিসাব), `AccountingReports`, `Vat`, `CostResolver`।
- **অটো-এন্ট্রি** (`AccountingObserver` → `AutoPoster`, মডিউল চালু থাকলে; ব্যর্থ হলে মূল কাজ আটকায় না, লগে লেখে): অর্ডার ডেলিভারি (অগ্রিম + COD পাওনা / বিক্রি, ডেলিভারি আয়, ছাড়, VAT, COGS), ডেলিভারির পর রিটার্ন (উল্টো), বিকাশ পেমেন্ট/রিফান্ড, কুরিয়ার COD পাওয়া/Undo, পারচেজ Received, সাপ্লায়ার পেমেন্ট, খরচ (বদলালে/মুছলে উল্টো + নতুন)। একই ঘটনায় একবারই এন্ট্রি হয়।
- **অ্যাডমিন:** Vouchers (Payment/Receipt/Contra/Journal, দেখা, এডিট, মোছা, উল্টানো, A4 প্রিন্ট), Chart of accounts, Reports (৬ ধরনের, প্রিন্ট), Opening balances, Accounting settings (লক তারিখ, অর্থবছর জুলাই, COD কোথায় জমা, VAT, বছর ক্লোজিং)।
- **পারচেজ:** প্রতিটা পেমেন্ট এখন `supplier_payments`-এ (কোথা থেকে দেয়া, তারিখ, রেফারেন্স)। নতুন পারচেজের "Paid now"-ও আলাদা পেমেন্ট লাইন হিসেবে রাখা হয়।
- **VAT:** ডিফল্ট বন্ধ। চালু করলে PriceCalculator VAT হিসাব করে (দাম VAT-সহ হলে মোট বদলায় না)। `orders.vat_amount`-এ রাখা হয়, আর checkout, ল্যান্ডিং, ধন্যবাদ পেজ আর ইনভয়েসে দেখায়।
- **নোট:** লাইভে হিসাব শুরু হবে মডিউল চালুর দিন থেকে। আগের অর্ডারগুলো বইয়ে যায়নি, Opening balances দিয়ে শুরু করতে হবে।
- **ধরা পড়া ভুল:** Filament-এর `modifyQueryUsing`-এ closure-এর প্যারামিটারের নাম `$query` হতে হয়। `$q` দিলে মডেল ছাড়া ফাঁকা কুয়েরি আসে।
- টেস্ট: `AccountingTest` (৭) — মোট ১৭১টা পাস। ব্রাউজারে ৮টা পেজ ১৩৬৬px-এ (আড়াআড়ি স্ক্রল নেই, JS error নেই)।

### 2026-12-03 — ফেজ ৯: White-label + মডিউল ব্যবস্থা + ইনস্টলার ✅
- **ব্র্যান্ড সেটিং থেকে:** নতুন `App\Support\Brand` (নাম, লোগো, ছোট লোগো, favicon)। Settings → General-এ "Logo & icon" (আপলোড) আর "Footer text" (About EN/BN)। স্টোরফ্রন্টে `BrandLogo` কম্পোনেন্ট (লোগো না থাকলে নাম লেখা হিসেবে)। সার্ভার `window.__BRAND__` পাঠায়, তাই API-র আগেই লোগো দেখা যায়। favicon, apple-touch-icon আর theme-color সার্ভারে বসে। ইনভয়েস, প্রিন্ট, অ্যাডমিনের ব্র্যান্ড, OTP SMS, ব্যাকআপ ইমেইল, CSV রিপোর্ট, SEO ডিফল্ট আর অর্ডারের WhatsApp লেখা সব `Brand::name()` থেকে আসে। কোডে কোনো দোকানের নাম নেই, টেস্ট দিয়ে যাচাই করা হয় (backend আর frontend/src)।
- **ক্লায়েন্ট প্রোফাইল:** NokshiRong-এর তথ্য `SettingsSeeder` থেকে সরে `Database\Seeders\Clients\NokshiRongProfile`-এ গেছে। `SettingsSeeder` এখন সাধারণ। ডেমো ব্যানারের "NokshiRong" লেখাও সরানো হয়েছে।
- **Platform owner + মডিউল:** `users.is_platform_owner`, কমান্ড `app:platform-owner`। Settings → Modules শুধু Platform owner দেখে; Staff তালিকায় owner লুকানো। `App\Support\Modules` (Landing pages, Purchase & suppliers, Expenses, Visitor analytics চালু/বন্ধ করা যায়; Accounting থেকে Multi-vendor "coming")। বন্ধ মডিউলে মেনু আর পেজ 403, ল্যান্ডিং API 404 (`module:` middleware), ভিজিট রেকর্ড হয় না।
- **ইনস্টলার আর আপডেট:** `php artisan app:install` (সার্ভার যাচাই → DB → দোকান → অ্যাডমিন → owner → মডিউল → ডেমো)। `php artisan app:update` (down → migrate → assets → cache → up; টেস্টে ক্যাশ বানায় না)। `backend/VERSION` = 1.1.0, `CHANGELOG.md`।
- **লক্ষ্য করা:** টেস্টে `optimize` চলায় একবার testing config ক্যাশ হয়ে গিয়েছিল। সেটা মুছে `app:update`-এ টেস্ট-গার্ড দেয়া হয়েছে।
- অ্যাডমিন CSS asset-এর নাম `nokshirong-admin` থেকে `shop-admin` করা হয়েছে।
- টেস্ট: `WhiteLabelTest` (৭) — মোট ১৬৪টা পাস। ব্রাউজারে NokshiRong আর লোগো ছাড়া একটা কাল্পনিক দোকান দুটোই দেখা হয়েছে।

### 2026-12-02 — উড়ে-কার্টে, গ্লাস বাটন, টপ বারে ভাষা, অ্যাডমিন থেকে ওয়েবসাইটের রং
- **Add to Cart:** "Added to cart" লেখা আর সবুজ বোতাম বাদ। এখন প্রোডাক্টের ছবি বাঁকা পথে উড়ে হেডারের কার্ট আইকনে যায়, আইকন লাফায় (`lib/flyToCart.ts`, লক্ষ্য `[data-cart-target]`)। স্ক্রিন রিডারের জন্য লুকানো ঘোষণা থাকে। "কম অ্যানিমেশন" সেটিং-এ শুধু আইকন লাফায়। Buy Now-এ ছবি ওড়ে না।
- **গ্লাস অ্যানিমেশন:** `.btn-pill`, `.btn-pill-outline` আর নতুন `.btn-glass` — উপরে কাচের আভা, hover/ফোকাসে আলোর ঝিলিক, চাপলে একটু দেবে যায়। লাগানো হয়েছে কার্ড ও কার্ট বাটন, সার্চ, নিউজলেটার, WhatsApp/Messenger/Call, হিরোর তীর, রিভিউর তীর আর ল্যান্ডিং ফর্মের অপশনে।
- **ভাষা:** হেডারের "বাংলা" বাটন সরে টপ বারে "English | বাংলা" টগল হয়েছে (মোবাইলেও)।
- **Theme colors:** অ্যাডমিন → Settings → Theme colors (`ThemeSettings`, সেটিং `theme.colors`, `Services/Theme/ThemeColors`)। ৮টা রং, লাইভ প্রিভিউ, কনট্রাস্ট সতর্কবার্তা আর Reset বাটন আছে। `SpaController` পেজের `<head>`-এ `<style id="nr-theme">` বসায়, তাই প্রথম পেইন্টেই নতুন রং আসে। হালকা/গাঢ় শেড সার্ভারে বানানো হয়। স্টোরফ্রন্টের সব হার্ডকোড করা ব্র্যান্ড-গোলাপি hex নতুন টোকেনে নেয়া হয়েছে (`pink-100`, `brand-border(-strong)`, `brand-soft`, `on-dark(-2)`, `ink-body`)। bKash, Facebook আর স্ট্যাটাসের রং আগের মতোই আছে। অ্যাডমিন প্যানেলের রং বদলায় না (মালিকের অনুমোদিত প্ল্যান)।
- টেস্ট: `ThemeColorsTest` (৪) — মোট ১৫৭টা পাস। ব্রাউজারে ১৩৬৬px আর ৩৯০px-এ ছবি ওড়া দেখা হয়েছে। নীল থিম দিয়ে পুরো সাইট বদলে দেখে আবার রিসেট করা হয়েছে।

### 2026-12-02 — ভিজিটর IP লগ, নতুন অর্ডারের পপ-আপ, ক্যাটাগরি টিক-মার্ক, সাইডবার অ্যাকর্ডিয়ন
- **Visitors:** `page_views`-এ নতুন কলাম `ip`, `referrer`, `browser`, `os` (মাইগ্রেশন `add_ip_to_page_views`)। পেজে নতুন "Top IP addresses" কার্ড আর **Visitor log** টেবিল (সময়, IP, পেজ, সোর্স + রেফারার/ক্যাম্পেইন, ডিভাইস/ব্রাউজার/OS)। ফিল্টার: সোর্স, পেজের ধরন, ডিভাইস, "অর্ডার করেছে"। 👁 বাটনে পুরো ভিজিট ক্রমানুসারে দেখা যায়, আর ফানেল বাটনে শুধু একই IP। বট আর headless ব্রাউজার আগের মতোই গোনা হয় না।
- **নতুন অর্ডারের পপ-আপ:** Livewire `NewOrderAlert` (BODY_END হুক) ১৫ সেকেন্ড পরপর দেখে। নতুন অর্ডার এলে কোণায় পপ-আপ ওঠে, সাথে "View order" বাটন (Order Details পেজে যায়) আর ছোট শব্দ। নিজের বানানো অর্ডারে নিজেকে পপ-আপ দেখায় না। অর্ডার হলে বেলের তালিকাতেও যোগ হয় (`notifyStaff`, database notification)।
- **ক্যাটাগরি পেজ:** ডেস্কটপে লাইনে ৪টা প্রোডাক্ট (মোবাইলে ২টা, ট্যাবলেটে ৩টা)। সাইডবারে সাব-ক্যাটাগরির টিক-মার্ক দিয়ে একাধিক বাছাই করা যায়, `/products` পেজে সব ক্যাটাগরি। API-তে নতুন `cats` প্যারামিটার (কমা দিয়ে slug)।
- **অ্যাডমিন সাইডবার:** সব সাবমেনু বন্ধ থাকে, শুধু চলতি পেজের গ্রুপ খোলা থাকে। একটা গ্রুপ খুললে বাকিগুলো বন্ধ হয়ে যায় (`filament/hooks/sidebar-accordion`)।
- টেস্ট: `VisitorLogAndAlertsTest` (৪) — মোট ১৫৩টা পাস। ব্রাউজারে লোকালি দেখা হয়েছে, JS error নেই।

### 2026-12-02 — হোমপেজের নতুন বিন্যাস (UI.md §২.ক)
- **API `/api/home`:** `categories` এখন ১৪টা (মূল/সাব, `show_on_home` + `sort`), `popular` ১০টা, নতুন `sections` (অ্যাডমিন-বাছাই ক্যাটাগরি, প্রতিটায় ১০টা — আগে Featured, তারপর নতুন; সাব-ক্যাটাগরির প্রোডাক্টসহ); `new_arrivals` বাদ।
- **নতুন:** `Services/Catalog/HomeSections` (সেটিং `home.sections` JSON), অ্যাডমিন **Settings → Homepage** পেজ (`HomepageSettings` — Repeater, টেনে ক্রম, EN/BN শিরোনাম, অন/অফ), `HomepageDemoSeeder` (১৪টা ক্যাটাগরি + ৫টা সেকশন; LiveDemoSeeder থেকেও চলে)।
- **React:** ক্যাটাগরি গ্রিড ৩ / ৫ / ৭ কলাম, Popular আর সেকশন ২ / ৩ / ৫ কলাম, মোবাইলে প্রথম ৬টা; `CategorySection`, `ProductGrid`; NewArrivals মুছে ফেলা।
- **মেপে দেখা:** ১৪৪০px-এ ক্যাটাগরি ১৪টা ২ লাইনে, প্রতিটা প্রোডাক্ট সেকশন ১০টা ২ লাইনে; ৩৯০px-এ ক্যাটাগরি লাইনে ৩টা, সেকশন ৬টা ৩ লাইনে; আড়াআড়ি স্ক্রল নেই।
- টেস্ট: `HomepageLayoutTest` (৩) — মোট ১৪৯টা পাস।

### 2026-12-02 — বাকি পেজের নকশা, ধাপ ২ + মালিকের দুটো অভিযোগ
- **অভিযোগ ১ — Edit Order "পেজ নাই":** Shipped/Delivered/Cancelled অর্ডারে Edit ইচ্ছাকৃতভাবে 403 দিত। এখন সব অর্ডারে Edit খোলে; কুরিয়ারে যাওয়ার পর শুধু টাকার অংশ (ডেলিভারি চার্জ, ছাড়, ডেলিভারি এলাকা) লক — সার্ভারেও উপেক্ষা হয়। তালিকা আর Order Details-এ Edit সবসময় চালু।
- **অভিযোগ ২ — Invoice/Packing Slip A4:** A5 আড়াআড়ি থেকে A4 খাড়া, প্রতিটা অর্ডার আলাদা পাতা, লেখা একটু বড়।
- **trait বাড়ানো:** রিসোর্স-ছাড়া পেজ (`nrBaseTable`), মডাল-ফর্মের পেজে Add বাটন (`createAction`), সার্চ override (`nrSearchQuery`), লম্বা কার্ড-মানে ছোট ফন্ট।
- **নতুন প্রিন্ট:** `PrintController` + `print/doc` — পারচেজ অর্ডার, খরচের ভাউচার, বিকাশ রসিদ।
- **Purchase & Suppliers:** কার্ড (মোট, এই মাস ৳, Pending, Received, মোট বাকি ৳, সাপ্লায়ার), ফিল্টার (Status, Supplier, তারিখ), সার্চ PO/সাপ্লায়ার; 👁 · ✎ · 🖨 PO · ⋮ (Receive, পেমেন্ট যোগ, Cancel, Delete — শুধু Draft/Cancelled)।
- **Suppliers:** কার্ড (মোট, Active, বাকি আছে, মোট বাকি, এই মাসে কেনা, Inactive); 👁 (বিস্তারিত + শেষ পারচেজ) · ✎ · 🛍 পারচেজ · 🗑 (পারচেজ থাকলে নিষ্ক্রিয়)।
- **Expenses:** কার্ড (এই মাস, আগের মাস, এই বছর, এন্ট্রি, শীর্ষ ক্যাটাগরি, দৈনিক গড়), ফিল্টার (ক্যাটাগরি, মাধ্যম, তারিখ); ✎ · 🖨 ভাউচার · 🗑।
- **Stock levels:** কার্ড (মোট, In/Low/Out, মোট ইউনিট, কেনা দামে স্টকের মূল্য), ফিল্টার (ক্যাটাগরি, স্টক, ধরন); ✎ · ➕ দ্রুত স্টক যোগ/কমানো (ভ্যারিয়েন্টসহ, ০-এর নিচে নামে না)। লিংক এখন `?card=low`।
- **bKash payments:** কার্ড (আদায় ৳, সম্পন্ন, আজ, রিফান্ড, ব্যর্থ, Pending); 👁 অর্ডার · 🖨 রসিদ (মোছা যায় না)।
- **Brands:** কার্ড; 👁 ব্র্যান্ডের প্রোডাক্ট (Products তালিকায় `?brand=`) · ✎ · 🗑 (প্রোডাক্ট থাকলে নিষ্ক্রিয়)।
- টেস্ট: `AdminListPagesPhase2Test` (৬); পুরনো "shipped order cannot be edited" টেস্ট নতুন নিয়মে বদলানো — মোট ১৪৬টা পাস। ১৩৬৬ আর ১৬৭২px-এ সব টেবিল এঁটে যায়।

### 2026-12-02 — বাকি পেজের নকশা, ধাপ ১ (UI.md §৩.চ)
- সাধারণ কাঠামো: `NrListPage` trait, `nr-list` view, `Ui` হেল্পার; টপবারে ☰ সব trait-পেজে নিজে থেকে।
- **Categories:** কার্ড (মোট, Main, Sub, হোমপেজে, খালি, লুকানো), ফিল্টার (Parent, Status), ছবি + বাংলা নাম + slug, Type পিল, প্রোডাক্ট সংখ্যা, ক্রম (সরাসরি এডিট), Home/Active টগল; 👁 সাইটে · ✎ · 🗑 (প্রোডাক্ট/সাব থাকলে নিষ্ক্রিয়)।
- **Landing Pages:** কার্ড (মোট, Published, Draft, আজকের ভিজিট, ৩০ দিনের অর্ডার ও কনভার্শন), ফিল্টার (Status, ভাষা); 👁 · ✎ · ⧉ · 🗑।
- **Abandoned Carts:** কার্ড (মোট, New, Contacted, Converted, Ignored, Recovery rate), ফিল্টার (Status, Source, সময়); 👁 বিস্তারিত · 📞 · WhatsApp · 🛒 অর্ডার বানাও · ⋮ (Contacted, Ignore, Delete)।
- **Shipments & COD:** কার্ড (পাঠানো, পথে, ডেলিভারড, রিটার্ন, COD বাকি ৳, COD পাওয়া ৳), ফিল্টার (কুরিয়ার, অবস্থা, COD, সময়), সার্চ ট্র্যাকিং/অর্ডার নং/ফোন; 👁 অর্ডার · ✎ ট্র্যাকিং/ফি · 🖨 লেবেল · ⋮ COD received/undo; bulk লেবেল প্রিন্ট।
- **Coupons:** কার্ড (মোট, Active, Scheduled, Expired, ব্যবহার, মোট ছাড়), ফিল্টার (অবস্থা, ধরন); ব্যবহারের বার, মোট ছাড়; ✎ · ⧉ (নতুন কোড) · 🗑। `Coupon::orders()` সম্পর্ক যোগ।
- টেস্টে ধরা পড়া বাগ: ক্যাটাগরি মোছার গার্ড শুধু তালিকার গণনার ওপর নির্ভর করছিল — এখন ডাটাবেজ থেকে যাচাই।
- টেস্ট: `AdminListPagesPhase1Test` (৫) — মোট ১৪০টা পাস। ১৩৬৬ আর ১৬৭২px-এ সব টেবিল স্ক্রিনে এঁটে যায়।

### 2026-12-02 — মালিকের অভিযোগ: Orders তালিকা ভাঙছে, Customers ডিজাইন হয়নি
- **কারণ:** তালিকা পেজ শুধু স্যাম্পলের মাপে (১৬৭২px) মিলিয়ে দেখা হয়েছিল; ১৩৬৬px ল্যাপটপে কার্ডের লেখা কাটছিল, ট্যাব বাইরে যাচ্ছিল, সার্চ নিচের লাইনে, টেবিলের Date/Actions স্ক্রিনের বাইরে, সাইডবারে "Visit Website" মেনুর ওপর। Customers তালিকা Filament-এর ডিফল্ট অবস্থায় ছিল।
- **ঠিক করা:** ≤১৫০০px-এ কার্ড/ট্যাব/ফিল্টার/টেবিল কমপ্যাক্ট (টেবিল আর আড়াআড়ি স্ক্রল হয় না — ১৩৬৬ আর ১৬৭২ দুই মাপেই মাপা), ছোট স্ক্রিনে Orders-এর Items কলাম লুকানো, ছোট উচ্চতায় সাইডবার কমপ্যাক্ট, স্যাম্পলের মতো ☰-এর পাশে সার্চ, প্রতিটা অর্ডারের ⋮ মেনুতে Order details আর Packing slip (সব সারিতে আইকন সমান)।
- **Customers তালিকা (UI.md §৩.ঙ):** হেডার (Blocklist, Export, New Order), ৬টা কার্ড, ট্যাব (All/New/Returning/Risky/Blocked), ফিল্টার (Joined, Orders, Success, Account, Sort, সার্চ), টেবিল (অক্ষর-অবতার, ফোন, Orders, Del./Ret., Success বার, Total Spent, Last Order, Risk/Blocked পিল, 👁 🛒 WhatsApp 🚫), CSV এক্সপোর্ট।
- টেস্ট: `CustomerListPageTest` (৩) — মোট ১৩৫টা পাস।

### 2026-12-02 — অ্যাডমিন Products তালিকা (মালিকের স্যাম্পল, UI.md §৩.ঘ)
- কাস্টম ListProducts view: হেডার (Import, Export, Add Product), ৬টা কার্ড (Total, Active, Low Stock, Out of Stock, Featured, Draft — ক্লিকে ফিল্টার), ফিল্টার সারি (ক্যাটাগরি গাছসহ, স্ট্যাটাস — Deleted সহ, স্টক, Sort By, সার্চ, Filter), গ্রিড/লিস্ট টগল (গ্রিডে প্রোডাক্ট কার্ড)।
- টেবিল: ছবি + বাংলা নাম + "Variants: ৩ সাইজ" (বাংলা সংখ্যা), SKU, ক্যাটাগরির রঙে পিল, কাটা দাম + বিক্রয় দাম, স্টক পিল (০–৫ লাল, ৬–১৯ হলুদ, ২০+ সবুজ; ভ্যারিয়েন্ট যোগফল SQL-এ, সর্টযোগ্য), Status (Active/Low/Out/Draft/Archived/Deleted), Featured টগল, 👁 ✎ ⧉ ডুপ্লিকেট (ড্রাফট কপি, স্টক ০) 🗑।
- **নতুন:** `Services/Catalog/ProductCsv` — Export আর Import একই কলামে (SKU মিললে আপডেট, না মিললে নতুন; ভুল সারি কারণসহ বাদ; সর্বোচ্চ ৫০০০ সারি)।
- টেস্ট: `ProductListPageTest` (৪) — মোট ১৩২টা পাস।

### 2026-12-02 — অ্যাডমিন Orders তালিকা (মালিকের স্যাম্পল, UI.md §৩.গ)
- কাস্টম ListOrders view: হেডার (আইকন, শিরোনাম, সাবটাইটেল; Create Order, Bulk Action ⌄ — বাছাই করা অর্ডারে স্ট্যাটাস/Pathao/Steadfast/ইনভয়েস/Assign/Export, Export), ৬টা রঙিন স্ট্যাটাস কার্ড (ক্লিকে ফিল্টার), সোর্স ট্যাব (Admin সহ, সংখ্যাসহ), ফিল্টার সারি (তারিখ, স্ট্যাটাস — To call/Ready to ship গ্রুপসহ, সোর্স, পেমেন্ট, কুরিয়ার, সার্চ + Filter বাটন; URL-এ থাকে)।
- টেবিল স্যাম্পলের কলামে: Order ID, Customer, Source পিল, Items, Amount (৳ বাংলাদেশি কমা), Payment (COD/bKash), Courier, Order Status, Date & Time, 👁 ✎ 🖨 ⋮; পেজিনেশন "Showing 1 – 10 of n orders", মেরুন সক্রিয় পেজ।
- ড্যাশবোর্ড/মেনুর লিংক এখন `?status=` (to_call, ready, returned)।
- টেস্ট: `OrderListPageTest` (৩); পুরনো `AdminOrderTest` নতুন ফিল্টারে আপডেট — মোট ১২৮টা পাস।

### 2026-12-02 — অ্যাডমিন Order Details (মালিকের স্যাম্পল, UI.md §৩.খ)
- কাস্টম ViewOrder পেজ: হেডারে Print Invoice, **Print Packing Slip** (নতুন, দাম ছাড়া), Edit Order, Update Status ড্রপডাউন; গোলাপি অর্ডার কার্ড (কপি বাটন, সোর্স পিল, স্ট্যাটাস সিলেক্ট), ৬ ধাপের স্টেপার, কাস্টমার (WhatsApp/কল, Returning/New), ঠিকানা (District/Upazila/Area), আইটেম + মোট (Grand Total বক্স) আর Remarks পাশাপাশি, Order Summary, Actions (Mark as পরের ধাপ, Create Shipment, Add Note, Send WhatsApp, Send SMS, Cancel), Order Timeline; নিচে Fraud/কনফার্মেশন কল/বিকাশ কার্ড।
- টপবারে এই পেজে ☰ (স্যাম্পল অনুযায়ী)।
- **মাইগ্রেশন:** `add_address_parts_to_orders` — orders.district, upazila, area (Edit Order আর ম্যানুয়াল অর্ডার ফর্মে); ডেমো অর্ডারে ঠিকানা থেকে পূরণ।
- **নতুন job:** `SendCustomSms` (স্টাফের লেখা SMS, queue-তে, Message log-এ; ডেমো অর্ডারে যায় না)।
- টেস্ট: `OrderDetailsPageTest` (৫) — মোট ১২৫টা পাস।

### 2026-12-02 — ডেমো ডাটা + অ্যাডমিন ড্যাশবোর্ড v3 (মালিকের স্যাম্পল) + Purchase/Expenses/Visitors
**মালিকের অনুরোধ:** পুরো সাইটে ডেমো (৫০+ ক্যাটাগরি, প্রতিটায় ২০–৩০ প্রোডাক্ট, ১০০+ অর্ডার, ১০০+ কাস্টমার), অ্যাডমিন লগইন মালিকের দেয়া তথ্যে; ড্যাশবোর্ড স্যাম্পলের সাথে ১০০% মিল; Abandoned Carts আর Visitors।

**ডেমো ডাটা (লাইভে চালানো হয়েছে)**
- `LiveDemoSeeder`: ৬ মূল + ৫২ সাব-ক্যাটাগরি = ৫৮, প্রতি সাব-ক্যাটাগরিতে ২০–৩০টা প্রোডাক্ট (মোট ১২৮৫, ভ্যারিয়েন্টসহ, আসল ছবি থেকে রং-বদলানো WebP), ১৩০ কাস্টমার, ১৬০ অর্ডার (সব সোর্স/স্ট্যাটাস, হিস্ট্রি, শিপমেন্ট, কল, ফ্রড), রিভিউ, ব্যানার, ৩টা ল্যান্ডিং পেজ (ভিজিটসহ), কুপন, Abandoned carts।
- **নিরাপত্তা:** সব ডেমো রেকর্ড `demo_records`-এ; `php artisan demo:purge --force` এক কমান্ডে মোছে (আসল ডাটা থাকে)। ডেমো অর্ডারে কখনো SMS/WhatsApp, আসল কুরিয়ার API বা Facebook CAPI যায় না; কুরিয়ার সিঙ্কেও বাদ।
- টেস্টে ধরা পড়া বাগ: রিভিউতে customer_id-এর জায়গায় user_id যাচ্ছিল — ঠিক করা হয়েছে।
- ডেলিভারি জোন বন্ধ/৳০ থাকলে ডেমোর জন্য ৭০/১৩০ দিয়ে চালু হয় — **মালিক অ্যাডমিন থেকে আসল চার্জ দেবেন** (`demo:purge` এগুলো বদলায় না)।

**অ্যাডমিন v3 (design/Dashboard.png অনুযায়ী, UI.md §৩.ক)**
- থিম: `resources/css/admin-theme.css` (Filament asset; Tailwind বিল্ড লাগে না) — মেরুন গ্রেডিয়েন্ট সাইডবার, সাদা লোগো "NokshiRong / Admin Panel", গোলাপি সক্রিয় পিল, লাল অর্ডার ব্যাজ, "Visit Website" বাটন; টপবারে পেজের নাম + আইকন, মাঝে গোলাকার গ্লোবাল সার্চ (অর্ডার/কাস্টমার/প্রোডাক্ট), নোটিফিকেশন বেল (database notifications), সাহায্য, অবতার + নাম/রোল।
- সাইডবার (`AdminNavigation`): স্যাম্পলের ক্রমে — একক আইটেম, তারপর Inventory/Couriers/Payments/Marketing/Notifications/Reports গ্রুপ, Purchase & Suppliers, Expenses, Staff & Roles, Settings। অনুমতি না থাকলে মেনু লুকানো।
- ড্যাশবোর্ড (`Pages\Dashboard` + `DashboardData`): শুভেচ্ছা (সময় অনুযায়ী) + তারিখ রেঞ্জ, ৫টা রঙিন স্ট্যাট (আগের পিরিয়ডের সাথে %), Sales Overview (SVG লাইন চার্ট, বাংলাদেশি কমা ৪,৮৫,২০০), Orders by Source (SVG ডোনাট, ৬ সোর্স), Quick Actions, To Do, Recent Orders, Low Stock।
- **নতুন ফিচার:** অর্ডার সোর্স `admin`; Purchase & Suppliers (পারচেজ রিসিভ করলে স্টক বাড়ে আর cost আপডেট; সাপ্লায়ারের বাকি); Expenses + ক্যাটাগরি; Reports-এ লাভ-খরচ (রেভিনিউ − পণ্যের cost − কুরিয়ার ফি − খরচ); Visitors (নিজস্ব ট্র্যাকিং — `/api/visit`, IP রাখা হয় না, বট বাদ; আজ/অনলাইন/ইউনিক/সোর্স/ডিভাইস/টপ পেজ); Abandoned Carts (আগের Incomplete orders); Stock levels; bKash payments তালিকা; Roles; Settings হাব।
- **টেস্ট:** `DemoDataTest` (২), `AdminV3Test` (৭) — মোট ১২০টা পাস। ফ্রন্টএন্ড lint ০।

### 2026-12-01 — ফেজ ৮ সম্পন্ন: nokshirong.com লাইভ
- **সার্ভার:** CloudLinux + LiteSpeed। ea-php-তে `intl` না থাকায় মালিকের অনুমতিতে CloudLinux selector দিয়ে অ্যাকাউন্টে PHP 8.3.36 + intl চালু।
- **ডেপ্লয়:** cPanel UAPI দিয়ে DB + ইউজার (পাসওয়ার্ড সার্ভারে তৈরি, শুধু `.env`-এ); release zip আপলোড → `~/nokshirong/backend`; `.env` (production, APP_DEBUG=false, secure cookie, encrypted session); key:generate, migrate, db:seed (রোল, Super Admin, সেটিংস, জোন বন্ধ, টেমপ্লেট), storage:link, optimize, filament:optimize; `public_html` → symlink (পুরনোটা `public_html.bak`); cron প্রতি মিনিটে।
- **HTTPS:** AutoSSL সার্টিফিকেট আগেই ছিল। `.htaccess`-এ http→https আর www→apex 301 যোগ (শুধু লাইভ ডোমেইনে, `.well-known` বাদ)। HSTS চালু।
- **যাচাই:** `app:live-check` — PHP/extension/APP_DEBUG/HTTPS/DB/মাইগ্রেশন/অ্যাডমিন/build/storage/cron/mysqldump সব OK। বাইরে থেকে: পেজ ০.৩–০.৫ সেকেন্ড, `.env`/`.htaccess`/storage → 403। ব্রাউজারে ডেস্কটপ + মোবাইল, EN + BN, অ্যাডমিন লগইন + Reports — কনসোলে এরর নেই। লাইভে কোনো টেস্ট অর্ডার দেয়া হয়নি।
- **পরিষ্কার:** সার্ভার থেকে release zip আর অস্থায়ী পাসওয়ার্ড ফাইল মোছা, `.env` থেকে ADMIN_PASSWORD সরানো। স্থায়ী SSH key বসানো হয়নি।
- **মালিকের করণীয়:** SSH/cPanel পাসওয়ার্ড বদল (চ্যাটে শেয়ার হয়েছে) + 2FA; অ্যাডমিন পাসওয়ার্ড বদল; ডেলিভারি চার্জ; ক্যাটালগ; ইন্টিগ্রেশন key; SMTP আর `BACKUP_MAIL_TO`।

### 2026-12-01 — ফেজ ৮ (লোকাল অংশ): সিকিউরিটি, পারফরম্যান্স, ব্যাকআপ, ডেপ্লয় প্রস্তুতি
**সিকিউরিটি**
- `composer audit`, `npm audit`: কোনো vulnerability নেই।
- `SecurityHeaders` middleware (nosniff, SAMEORIGIN, Referrer-Policy, Permissions-Policy, production+HTTPS-এ HSTS)।
- **Stored XSS ঠেকানো:** প্রোডাক্ট বিবরণ, স্ট্যাটিক পেজ আর ল্যান্ডিং rich text এখন `symfony/html-sanitizer` দিয়ে পরিষ্কার হয়ে স্টোরফ্রন্টে যায় (`App\Support\SafeHtml`)।
- রিভিউ করা হয়েছে: raw SQL-এ ইউজার ইনপুট নেই, `$request->all()` দিয়ে mass assignment নেই (শুধু Steadfast webhook লগে), ইনভয়েস রাউট প্যানেল-অ্যাক্সেস চেক করে, Blade-এ `{!! !!}` নেই।
- `.htaccess`: লুকানো ফাইল ব্লক।
- নতুন `GET /api/session` (গেস্টে `user: null`) — আগে `/api/me` গেস্টে 401 দিত, ব্রাউজার কনসোলে এরর দেখাত। একটা recursion বাগ টেস্টে ধরা পড়ে ঠিক করা হয়েছে।

**পারফরম্যান্স**
- অ্যাডমিনে আপলোড করা JPG/PNG নিজে থেকে WebP + সর্বোচ্চ ১৬০০px (সব FileUpload-এ, `FileUpload::configureUsing`)। GD-তে WebP না থাকলে আসল ফাইল।
- `.htaccess`: gzip, ছবি ৩০ দিন, hash-যুক্ত JS/CSS ১ বছর ক্যাশ (LiteSpeed-এও চলে এমন `FilesMatch`)।
- `php artisan optimize` + `filament:optimize` লোকালে সফল (route cache-এ closure সমস্যা নেই)।

**ফ্রন্টএন্ড lint (৬ → ০):** effect-এর ভেতরের setState সরিয়ে React-এর "render-এর সময় state ঠিক করা" প্যাটার্ন (Header মেনু বন্ধ, প্রোডাক্ট বদলে স্টেট রিসেট, চেকআউটে লগইন তথ্য পূরণ), একটাই ডেলিভারি এলাকা থাকলে derive করা, Footer-এর সাল কনস্ট্যান্ট, `themeStyle` আলাদা ফাইলে (`components/landing/theme.ts`)।

**ব্যাকআপ ও অপারেশন**
- `backup:run` (DB → .sql.gz, `--with-uploads`, ১৪ দিন রাখা, `BACKUP_MAIL_TO`-তে ইমেইল)। লোকালে আসল mysqldump দিয়ে চালিয়ে দেখা হয়েছে (৪৬টা টেবিল)।
- Scheduler: দৈনিক DB ব্যাকআপ, সাপ্তাহিক ছবিসহ, heartbeat, পুরনো courier_logs/fraud_checks/failed jobs পরিষ্কার।
- `app:live-check`: লাইভের আগে/পরে সার্ভার, কনফিগ, DB, cron আর ইন্টিগ্রেশন যাচাই (OK/WARN/FAIL)।

**ডেপ্লয়**
- `deploy/deploy.md`: cPanel-এ ধাপে ধাপে (PHP/extension, DB, আপলোড, ডকুমেন্ট রুট, `.env`, কমান্ড, cron, HTTPS, যাচাই, টার্মিনাল ছাড়া উপায়, ইন্টিগ্রেশন sandbox → live, আপডেট, রোলব্যাক, ব্যাকআপ/restore, সমস্যা সমাধান)।
- `deploy/env.production.example`, `deploy/build-release.ps1` (চালিয়ে দেখা হয়েছে: ১৯MB zip, `.env`/dev প্যাকেজ/লোকাল আপলোড নেই)। `deploy/release/` gitignored।

**টেস্ট**
- `HardeningTest` (৬টা): security header, session API, PNG → WebP রিসাইজ, ব্যাকআপে পাসওয়ার্ড কমান্ডে যায় না + পুরনো মুছে যায়, HTML sanitize, live-check production-এ APP_DEBUG ধরে।
- ব্রাউজার e2e (মোবাইল চেকআউট → অর্ডার, অ্যাডমিন Reports/Settings): কনসোলে কোনো এরর নেই। রেসপন্সিভ: ৩২০/৩৭৫/৭৬৮/১০২৪/১৪৪০px × ১০টা পেজে horizontal overflow নেই।

**বাকি (লাইভ — মালিকের অ্যাক্সেস লাগবে)**
- cPanel-এ ডেপ্লয়, cron, SSL, `app:live-check` সব OK।
- প্রতিটা বাইরের API (বিকাশ, BulkSMSBD/GreenWeb, WhatsApp, Pathao, Steadfast, Facebook CAPI) sandbox/টেস্ট মোডে যাচাই, তারপর live; নিজের নম্বর থেকে একটা ছোট আসল অর্ডার (COD + বিকাশ + কুরিয়ার)।

### 2026-12-01 — ফেজ ৭ সম্পন্ন: মার্কেটিং ট্র্যাকিং, রিপোর্ট ও SEO
**গুরুত্বপূর্ণ সিদ্ধান্ত**
- **Pixel + Conversions API:** সাইট-ওয়াইড Pixel ID, CAPI টোকেন (encrypted), GTM আর GA4 ID অ্যাডমিনের **Settings → Payment & messaging → Marketing & tracking** থেকে দেয়া যায়। ব্রাউজার Purchase আর সার্ভার CAPI Purchase-এর `event_id` = অর্ডার নম্বর, তাই Facebook ডুপ্লিকেট বাদ দেয়।
- **কখন Purchase যাবে (সেটিং):** "অর্ডার হলে" (ডিফল্ট) অথবা "স্টাফ কনফার্ম করলে"। দ্বিতীয়টায় ব্রাউজার Purchase পাঠায় না, শুধু সার্ভার — ফেক অর্ডারে অ্যাড অপটিমাইজেশন নষ্ট হয় না।
- **ফ্রড অর্ডার বাদ:** "অর্ডার হলে" মোডে risky অর্ডারের CAPI Purchase যায় না (সেটিং দিয়ে বন্ধ করা যায়)। বাতিল/রিটার্ন অর্ডারও যায় না। ম্যানুয়াল (ফোন/WhatsApp/Facebook) অর্ডারে CAPI যায় না।
- **গোপনীয়তা:** CAPI-তে ফোন (৮৮০ সহ), নাম, ইমেইল SHA-256 হ্যাশ হয়ে যায়; আসল মান যায় না। `_fbp`/`_fbc` কুকি অর্ডারে সেভ হয় (Laravel কুকি এনক্রিপশন থেকে বাদ)।
- **ল্যান্ডিং পেজ:** নিজের Pixel ID থাকলে সেটা, না থাকলে সাইটের Pixel। robots.txt-এ `/lp/` disallow (বিজ্ঞাপনের পেজ, সার্চে ডুপ্লিকেট কনটেন্ট এড়াতে)।
- **রিপোর্ট আর এক্সপোর্টে শুধু ম্যানেজার/সুপার অ্যাডমিন:** কাস্টমারের ফোন নম্বর থাকে, তাই অর্ডার স্টাফ CSV এক্সপোর্ট দেখে না। CSV-তে Excel ফর্মুলা ইনজেকশন ঠেকানো হয়েছে।

**ব্যাকএন্ড**
- **মাইগ্রেশন:** `add_marketing_to_orders` — orders.fbp, fbc, capi_sent_at।
- **সার্ভিস/জব:** `Marketing/ConversionsApi`, `Jobs/SendPurchaseEvent` (ফ্রড চেকের পরে queue-তে), `Report/ReportService` (summary, source, landing, product, courier, staff, daily, CSV), `Report/OrderCsvExporter`।
- **SEO:** `SeoController` — `/sitemap.xml` (EN+BN, hreflang, ১ ঘণ্টা ক্যাশ), ডায়নামিক `/robots.txt` (স্ট্যাটিক ফাইল মুছে ফেলা হয়েছে), `/feeds/facebook.csv` (Meta ক্যাটালগ; id = প্রোডাক্ট ID, Pixel-এর content_ids-এর সাথে মেলে)। `MetaInjector`-এ Product JSON-LD (দাম, স্টক, রেটিং) আর হোমে OnlineStore JSON-LD।
- **অ্যাডমিন:** **Reports** পেজ (তারিখ বাছাই, প্রিসেট, দৈনিক বার চার্ট, ৫টা টেবিল, CSV), ড্যাশবোর্ডে SalesChart (৩০ দিন), SourceChart (এই মাস), LowStockProducts, রিটার্ন রেট স্ট্যাট; অর্ডার তালিকায় "Export CSV" (ফিল্টার অনুযায়ী + নির্বাচিত)।

**ফ্রন্টএন্ড**
- `lib/analytics.ts`: Pixel + GTM dataLayer + GA4 (gtag)। PageView (প্রতি রুট), ViewContent/view_item, AddToCart (কার্ট কনটেক্সটে), InitiateCheckout/begin_checkout, Purchase/purchase (একবারই)। সেটিংস আসার আগের ইভেন্ট queue-তে থাকে।
- অর্ডার summary API-তে `items[].product_id` যোগ হয়েছে (Purchase-এর content_ids)।

**টেস্ট:** `MarketingAndReportsTest` (১০টা): CAPI হ্যাশ + event_id + কুকি + একবারই পাঠানো, risky/ম্যানুয়াল/কনফিগ-ছাড়া বাদ, কনফার্ম মোড, public settings-এ টোকেন নেই, sitemap/robots/feed, JSON-LD (`</script>` escape), রিপোর্টের হিসাব, রিপোর্ট পেজের অনুমতি + CSV ডাউনলোড, উইজেট রেন্ডার, CSV ইনজেকশন।

**জানা বাকি / ঝুঁকি**
- আসল Facebook/Google-এ কিছু পাঠানো হয়নি। লাইভে Events Manager-এর Test Events (test event code) দিয়ে যাচাই করতে হবে।
- Graph API ভার্শন `v21.0` (WhatsApp-এর মতো)। লাইভের আগে চালু ভার্শন দেখে নিতে হবে।
- ViewContent/AddToCart সার্ভার-সাইড (CAPI) পাঠানো হয় না, শুধু ব্রাউজারে — Purchase সবচেয়ে জরুরি, বাকিগুলো দরকার হলে পরে।

### 2026-12-01 — ফেজ ৬ সম্পন্ন: কুরিয়ার (Pathao/Steadfast) ও ফ্রড চেক
**গুরুত্বপূর্ণ সিদ্ধান্ত**
- **কুরিয়ারে পাঠানো শুধু বাটনে:** অর্ডার পেজে "Send to courier" (ডিফল্ট Pathao), তালিকায় row action আর bulk "Send to Pathao / Steadfast"। শুধু confirmed/processing অর্ডার যায়; একবার পাঠানো অর্ডার বা অগ্রিম বাকি থাকা অর্ডার আটকে যায় (bulk-এ কারণসহ বাদ পড়ে)। হাতে কুরিয়ার (manual) দিয়েও ট্র্যাকিং নম্বর রাখা যায়।
- **পাঠানোর পর:** অর্ডার `shipped` হয়, স্টক কাটা থাকে, কাস্টমারকে ট্র্যাকিং নম্বরসহ মেসেজ যায় (`order_shipped` টেমপ্লেট)। ট্র্যাক পেজে কুরিয়ার আর ট্র্যাকিং লিংক দেখায়।
- **স্ট্যাটাস আপডেট:** Steadfast webhook (`/api/webhooks/steadfast`, Bearer token যাচাই) + প্রতি ৩০ মিনিটে polling (`couriers:sync`)। delivered → অর্ডার delivered + কাস্টমার কাউন্টার; return → returned + স্টক ফেরত।
- **ফ্রড চেক সোর্স:** গবেষণায় **Steadfast-এর কোনো অফিসিয়াল ফ্রড/কাস্টমার-সাকসেস API পাওয়া যায়নি**, তাই plan অনুযায়ী Steadfast-এর জায়গায় নিজস্ব হিস্ট্রি ব্যবহার হচ্ছে। Pathao-র `/aladdin/api/v1/user/success` (মার্চেন্ট টোকেন দিয়ে) ব্যবহার হয়েছে — **লাইভের আগে Pathao মার্চেন্ট সাপোর্ট থেকে নিশ্চিত করতে হবে** (ফেজ ৮)। কোনো scraping বা থার্ড-পার্টি নেই।
- **রিস্ক নিয়ম:** ≥৮০% safe; threshold (ডিফল্ট ৫০%)-এর কম আর অন্তত ৩টা পার্সেলের হিস্ট্রি থাকলে risky; বাকিটা caution; হিস্ট্রি না থাকলে new। Risky হলে (সেটিংস থেকে বন্ধ করা যায়) অর্ডার on_hold + ডেলিভারি চার্জ অগ্রিম (`requires_advance`)। ফলাফল ২৪ ঘণ্টা ক্যাশ।
- **COD রিকনসিলিয়েশন:** "Shipments & COD" পেজে "Delivered, COD not received" ফিল্টার আর bulk "Mark COD received" (রেফারেন্সসহ)।

**ব্যাকএন্ড**
- **মাইগ্রেশন:** `create_courier_fraud_tables` — shipments, courier_logs, pathao_locations, fraud_checks; orders.fraud_check_id → FK।
- **সার্ভিস:** `Courier/{CourierDriver, PathaoDriver (OAuth টোকেন ক্যাশ, লোকেশন ক্যাশ), SteadfastDriver, CourierManager (send, sendMany, apply status)}`, `Fraud/FraudCheckService (check, checkOrder)`।
- **Job/কমান্ড:** `RunFraudCheck` (অর্ডারের পর queue-তে), `couriers:sync` (৩০ মিনিট)।
- **অ্যাডমিন:** `CourierActions` (send/bulk/fraud re-check), OrderResource-এ Fraud আর Courier কলাম, রিস্ক ফিল্টার, infolist-এ Courier ও Fraud check সেকশন; `ShipmentResource`; Integration settings-এ কুরিয়ার আর ফ্রড সেকশন; ম্যানুয়াল অর্ডারে পুরনো কাস্টমারের ফ্রড লেভেল।
- **টেস্ট:** `CourierAndFraudTest` (১০টা, সব `Http::fake`): Steadfast send + মেসেজ, গার্ড (pending/অগ্রিম বাকি), Pathao OAuth + লোকেশন, webhook auth + delivered, polling return + স্টক ফেরত, bulk skip, risky → on_hold + অগ্রিম, new/safe ধরে রাখা হয় না, Pathao সাকসেস merge + ক্যাশ, অ্যাডমিন ভিউ পেজ থেকে পাঠানো + ট্র্যাকিং API।

**জানা বাকি / ঝুঁকি**
- Pathao আর Steadfast-এর আসল API-তে কিছু পাঠানো হয়নি (key নেই)। লাইভের আগে sandbox-এ এন্ডপয়েন্ট আর রেসপন্স যাচাই করতে হবে।
- Pathao webhook এখনো যোগ হয়নি (polling দিয়ে চলছে)।
- শিপিং লেবেল প্রিন্ট আলাদা করে নেই; ইনভয়েসে ট্র্যাকিং নম্বর দেখানো ফেজ ৮-এর পলিশে।

### 2026-12-01 — ফেজ ৫ সম্পন্ন: বিকাশ পেমেন্ট ও WhatsApp/SMS মেসেজ
**গুরুত্বপূর্ণ সিদ্ধান্ত**
- **Credential:** বিকাশ, SMS আর WhatsApp-এর সব credential অ্যাডমিনের **Settings → Payment & messaging** পেজ থেকে দেয়া যায় (শুধু Super Admin)। এগুলো encrypted থাকে আর ফর্মে আবার দেখায় না।
- **⚠️ আসল সার্ভিসে টেস্ট হয়নি:** মালিকের API key এখনো পাওয়া যায়নি, তাই বিকাশ, BulkSMSBD, GreenWeb বা Meta-র আসল সার্ভারে কিছু পাঠানো হয়নি। সব পথ `Http::fake` দিয়ে টেস্ট করা হয়েছে। লাইভে যাওয়ার আগে **বিকাশ sandbox আর প্রতিটা প্রোভাইডারের লেটেস্ট ডকুমেন্টেশন দেখে এন্ডপয়েন্ট আর রেসপন্স যাচাই করতে হবে** (ফেজ ৮-এর চেকলিস্ট)।
- **SMS key না থাকলে:** কোনো SMS গেটওয়ে সেট না থাকলে SMS শুধু লগে লেখা হয় (provider=`log`), ফলে ভুল করে আসল SMS যায় না।
- **"Paid" হওয়ার শর্ত:** বিকাশে সার্ভার থেকে execute করা, আর না হলে query করা, তারপর **পরিমাণ মেলানো** আর trxID থাকা। একই callback দুবার এলে টাকা আবার যোগ হয় না।
- **কনফার্মেশন মেসেজের সময়:** বিকাশ অর্ডারে পেমেন্ট সফল হওয়ার **পরে** যায়। COD-এ সাথে সাথে।
- **ডেলিভারি চার্জ অগ্রিম:** প্রোডাক্ট বা ল্যান্ডিং পেজে `require_advance` চালু থাকলে আর বিকাশ চালু থাকলে, COD অর্ডারে ডেলিভারি চার্জ বিকাশে নেয়া হয় (`payments.purpose=delivery_charge`)। `cod_amount` থেকে সেটা বাদ যায়। বিকাশ বন্ধ থাকলে এই নিয়ম প্রযোজ্য হয় না।
- **টাকা না দেয়া অর্ডার:** পুরো বিকাশ পেমেন্টের অর্ডারে ২ ঘণ্টায় টাকা না এলে নিজে থেকে বাতিল হয় (`orders:cancel-unpaid`), আর স্টক ফেরত যায়। COD-এ অগ্রিম বাকি থাকলে বাতিল হয় না, স্টাফ কল করে সিদ্ধান্ত নেবে।
- **মেসেজের ভাষা:** অর্ডারের ভাষা (`orders.locale`) অনুযায়ী। ওয়েবসাইটে ইংরেজিতে অর্ডার করলে ইংরেজি মেসেজ, ল্যান্ডিং পেজ বা ম্যানুয়াল অর্ডারে বাংলা। টেমপ্লেট অ্যাডমিন থেকে বদলানো যায়।
- **শেয়ার্ড হোস্টিংয়ের queue:** `routes/console.php`-এ scheduler প্রতি মিনিটে `queue:work --stop-when-empty` চালায়। cPanel-এ একটাই cron লাগবে।

**ব্যাকএন্ড**
- **মাইগ্রেশন:** payments, notification_logs, message_templates; orders.requires_advance
- **সার্ভিস:**
  - `BkashClient` (grant, create, execute, query, refund; টোকেন ৫০ মিনিট ক্যাশ)
  - `BkashPaymentService` (dueFor, start, handleCallback, refund)
  - `OrderPlacement`: অর্ডারের পর পেমেন্ট শুরু করে, অথবা মেসেজ পাঠায়।
  - `SmsManager`: BulkSMSBD → GreenWeb, অথবা শুধু লগ।
  - `WhatsAppClient`: Cloud API template। error code 131026 মানে নম্বরে WhatsApp নেই।
  - `NotificationService`:
    - WhatsApp-এ পাঠানো যায়নি → SMS
    - "sent"-এর পর ১০ মিনিটে "delivered" আসেনি → SMS (`CheckWhatsAppDelivery` job)
    - নম্বরে WhatsApp আছে কিনা মনে রাখা হয়
- **Jobs:** `SendOrderNotification` (৩ বার চেষ্টা, afterCommit), `CheckWhatsAppDelivery`।
- **রাউট:**
  - `GET /payments/bkash/callback` (web): ভাষা বা ল্যান্ডিং অনুযায়ী সঠিক থ্যাংক-ইউ পেজে পাঠায়।
  - `POST /api/orders/{no}/pay?t=`: আবার পেমেন্ট।
  - `GET|POST /api/webhooks/whatsapp`: verify token আর X-Hub-Signature-256 যাচাই।
- **মেসেজ পাঠানোর ঘটনা:** order_placed, confirmed, shipped, delivered, cancelled। কোনটায় যাবে তা সেটিংস থেকে চালু বা বন্ধ করা যায় (cancelled ডিফল্টে বন্ধ)।
- **Filament:**
  - Payment & messaging সেটিংস
  - Message templates (SMS লেখা আর WhatsApp টেমপ্লেটের নাম ও প্যারামিটারের ক্রম)
  - Message log
  - অর্ডার লিস্টে পেমেন্টের অবস্থা আর "advance due"
  - অর্ডারের পাতায় বিকাশ পেমেন্টের সেকশন আর Refund (শুধু Super Admin)
- **Seeder:** MessageTemplateSeeder (৫টা ঘটনা × SMS/WhatsApp × bn/en)
- **টেস্ট (মোট ৮৫টা পাস):**
  - PaymentAndNotificationTest (১১টা)
  - সেটিংস পেজের অ্যাক্সেস টেস্ট

**ফ্রন্টএন্ড**
- **চেকআউট আর ল্যান্ডিং ফর্ম:**
  - বিকাশ অপশন অ্যাডমিন চালু করলেই সক্রিয় হয়।
  - অগ্রিম চার্জ লাগলে নোট দেখায়।
  - `payment_url` এলে কাস্টমার বিকাশের পেজে চলে যায়।
- **`PaymentStatus` কম্পোনেন্ট:** দুটো থ্যাংক-ইউ পেজেই সফল, ব্যর্থ বা বাতিল ব্যানার, কত টাকা দেয়া হয়েছে আর COD-এ কত বাকি, আর "বিকাশে ৳x পেমেন্ট করুন" বাটন।

**যাচাই**
- **ব্রাউজার:** COD চেকআউট আগের মতোই চলছে। queue চালানোর পর order_placed মেসেজ (provider log) তৈরি হয়েছে, ট্র্যাকিং লিংকসহ।
- **অ্যাডমিন:** "Payment & messaging" পেজ ঠিকমতো দেখা গেছে।

**মালিকের করণীয় (লাইভের আগে)**
1. **বিকাশ:** sandbox credential দিয়ে "Payment & messaging" পেজে key বসিয়ে sandbox-এ টেস্ট পেমেন্ট, তারপর live।
2. **SMS:** BulkSMSBD বা GreenWeb-এর API key দিয়ে প্রধান আর ব্যাকআপ বাছাই।
3. **WhatsApp:**
   - Meta Business-এ ৫টা টেমপ্লেট অনুমোদন করানো (নাম: order_placed, order_confirmed, order_shipped, order_delivered, order_cancelled)।
   - Phone number ID আর token বসানো।
   - Webhook URL Meta-তে সেট করা।

### 2026-12-01 — ফেজ ৪ সম্পন্ন: কাস্টমার অ্যাকাউন্ট, ম্যানুয়াল অর্ডার ও ট্র্যাকিং
**গুরুত্বপূর্ণ সিদ্ধান্ত / পাওয়া বাগ**
- **⚠️ MariaDB TIMESTAMP বাগ:** MariaDB 10.4-এ টেবিলের প্রথম NOT NULL `TIMESTAMP` কলাম নিজে থেকে `ON UPDATE CURRENT_TIMESTAMP` হয়ে যায়। এতে ভুল OTP দিলেই `otp_codes.expires_at` "এখন"-এ রিসেট হয়ে যাচ্ছিল। টেস্টে ধরা পড়ে, কলাম `dateTime` করে ঠিক করা হয়েছে। **নিয়ম:** NOT NULL সময়ের কলামে `dateTime` ব্যবহার করতে হবে (অথবা nullable/useCurrent)।
- **Auth:** Sanctum SPA cookie (`statefulApi()`)। ফ্রন্টএন্ড প্রতিটা POST/PUT/DELETE-এর আগে `/sanctum/csrf-cookie` নিয়ে `X-XSRF-TOKEN` পাঠায়, আর 419 এলে একবার আবার চেষ্টা করে।
- **গেস্ট অর্ডার যুক্ত করা:** শুধু **OTP দিয়ে যাচাই করা ফোনে** আগের গেস্ট অর্ডার অ্যাকাউন্টে যুক্ত হয়। ইমেইল দিয়ে খোলা অ্যাকাউন্টে অন্যের নম্বরের অর্ডার আসে না (নিরাপত্তা)।
- **OTP:** ৬ সংখ্যা, hash করে রাখা, ৫ মিনিট মেয়াদ, ৫ বার ভুল চেষ্টার সীমা, প্রতি নম্বরে ঘণ্টায় ৫টা। লগইন বা রিসেটে অ্যাকাউন্ট আছে কিনা প্রকাশ হয় না। SMS এখন `LogSmsSender` (লগে লেখে); আসল SMS ফেজ ৫-এ। লোকাল ডিবাগে কোড উত্তরে `debug_code` হিসেবে আসে, প্রোডাকশনে কখনো না।
- **ম্যানুয়াল অর্ডার:** OrderService দিয়েই তৈরি হয়, ফলে দাম, স্টক আর ব্লকলিস্টের একই নিয়ম মানে। **অর্ডার আইটেম এডিট** আলাদা করে করা হয়নি: স্টাফ পুরনোটা ক্যানসেল করে নতুন ম্যানুয়াল অর্ডার দেবে (স্টক ঠিক থাকে)।

**ব্যাকএন্ড**
- **মাইগ্রেশন:** addresses, otp_codes, order_calls, wishlists; reviews.customer_id-এ FK।
- **সার্ভিস:** `OtpService`, `AccountLinker`, `OrderTracking` (কাস্টমারকে দেখানোর তথ্য; অ্যাডমিন নোট, স্টাফ, IP আর ফ্রড কখনো যায় না), `SmsSender` interface।
- **API:**
  - `auth/{otp,register,login,otp-login,logout,password/*}`
  - `me` (প্রোফাইল, অর্ডার, ঠিকানা, উইশলিস্ট সিঙ্ক)
  - `track` (অর্ডার নম্বর + ফোন), `track/{no}?t=` (সই করা লিংক)
  - প্রোডাক্ট লিস্টে `ids` ফিল্টার
  - রেট লিমিট: auth, otp, track
- **Filament:**
  - **নতুন ম্যানুয়াল অর্ডার পেজ:**
    - সোর্স বাছাই: Phone, WhatsApp, Facebook
    - ফোন লিখলে পুরনো কাস্টমারের তথ্য নিজে থেকে বসে; অর্ডার, ডেলিভারড আর রিটার্নের সংখ্যা দেখায়
    - প্রোডাক্ট সার্চ (EN/BN/SKU), ভ্যারিয়েন্ট, পাশে দামের সারাংশ
  - **কল লগ:** confirmed হলে Confirmed, cancelled হলে Cancelled, wrong number হলে On hold; কল করা স্টাফকে অর্ডার নিজে থেকে দেয়া হয়।
  - **"To call" ট্যাব আর "Last call" কলাম**, "Assign to me" বাল্ক অ্যাকশন আর "Assigned to me" ফিল্টার। অর্ডারের পাতায় কল লগ।
  - **ইনকমপ্লিট অর্ডার:** "Create order" চাপলে ম্যানুয়াল অর্ডার ফর্ম আগে থেকে পূরণ হয়ে খোলে, অর্ডারের পর converted হয়।
- **টেস্ট (মোট ৭৩টা পাস):**
  - AccountTest (১০টা)
  - ManualOrderAndTrackingTest (৬টা)

**ফ্রন্টএন্ড**
- **পেজ:**
  - `/login` (পাসওয়ার্ড বা OTP), `/register` (ফোন+OTP বা ইমেইল), `/forgot-password` (ফোন OTP বা ইমেইল লিংক), `/reset-password`
  - `/account` (অর্ডার, অর্ডারের বিস্তারিত টাইমলাইন, উইশলিস্ট, ঠিকানা, প্রোফাইল)
  - `/wishlist`, `/track-order`, `/track/:no?t=`
- **কম্পোনেন্ট আর হেডার:**
  - `AuthContext` যোগ হয়েছে।
  - `WishlistContext`: লগইনের পর লোকাল তালিকা সার্ভারে সিঙ্ক হয়।
  - হেডারে লগইন করা থাকলে নাম দেখায়, ফুটারের ট্র্যাক লিংক চালু।
- **চেকআউট:** লগইন থাকলে নাম, ফোন আর ঠিকানা নিজে থেকে বসে, আর সেভ করা ঠিকানা বাছাই করা যায়।

**যাচাই (Playwright)**
- গেস্ট অর্ডার → একই নম্বরে OTP দিয়ে রেজিস্ট্রেশন → অ্যাকাউন্টে আগের অর্ডার দেখা গেছে।
- লগআউট করে পাসওয়ার্ড দিয়ে আবার লগইন সফল।
- বাংলা `/bn/track-order` থেকে অর্ডারের ধাপ দেখা গেছে।
- অ্যাডমিনের ম্যানুয়াল অর্ডার পেজ ঠিকমতো খুলেছে।

**বাকি / পরে**
- আসল SMS/WhatsApp: ফেজ ৫
- ট্র্যাকিংয়ে কুরিয়ারের তথ্য (`courier`): ফেজ ৬
- লগআউট অবস্থায় `/api/me` 401 দেয়, যা ব্রাউজারের console-এ দেখায় (স্বাভাবিক)।

### 2026-12-01 — ফেজ ৩ সম্পন্ন: ল্যান্ডিং পেজ সিস্টেম
**মূল নিয়ম মানা হয়েছে:** ল্যান্ডিং পেজ প্রোডাক্ট ডিটেইল পেজ থেকে **সম্পূর্ণ আলাদা**:
- টেবিল আলাদা (`landing_pages`)
- API আলাদা (`/api/landing/*`)
- React layout আলাদা (`LandingShell`: স্টোরের হেডার, মেনু বা কার্ট নেই)
- রাউট আলাদা (`/lp/{slug}`, স্টোর layout-এর বাইরে)
শুধু অর্ডার একই `orders` টেবিলে যায়, সাথে `source=landing_page` আর `landing_page_id`।

**ব্যাকএন্ড**
- **মাইগ্রেশন:** landing_pages (সেকশন JSON, থিম, প্যাকেজ, অফার দাম, ফ্রি ডেলিভারি, কাউন্টডাউন, pixel_id, locale, draft/published), landing_page_visits (দৈনিক upsert), incomplete_orders; orders.landing_page_id-এ FK।
- **দামের হিসাব:**
  - `PriceCalculator`-এ সার্ভার-সাইড `overrides` (প্যাকেজ বা অফারের দাম) আর `freeDelivery` যোগ হয়েছে। ক্লায়েন্ট শুধু প্যাকেজ নম্বর, পরিমাণ আর ভ্যারিয়েন্ট পাঠায়।
  - `OrderService` অর্ডারের পর একই নম্বরের ইনকমপ্লিট অর্ডারকে converted করে।
- **`LandingService`:** পেজের ডাটা তৈরি (ছবির URL; YouTube/Facebook-এর ভিডিও লিংক শুধু অনুমোদিত ডোমেইন থেকে; অর্ডার ফর্ম না থাকলে নিজে যোগ), প্যাকেজের দামের হিসাব।
- **API:** `landing/{slug}` (ড্রাফট শুধু HMAC প্রিভিউ টোকেনে), `visit`, `quote`, `order` (প্রিভিউ থেকে আসল অর্ডার নয়), `incomplete-order` (ওয়েবসাইট + ল্যান্ডিং, ভুল নম্বর চুপচাপ বাদ)।
- **MetaInjector:** `/lp/{slug}`-এ পেজের নিজের ভাষা, SEO শিরোনাম আর শেয়ার ছবি।
- **Filament:**
  - **Landing pages বিল্ডার:**
    - ১০ ধরনের সেকশন (hero, gallery, video, features, reviews, countdown, faq, rich_text, order_form, cta), ড্র্যাগ করে সাজানো যায়
    - প্যাকেজ, থিমের রং, Pixel, SEO
    - লিস্টে visits, orders আর conversion %
    - Preview আর Duplicate বাটন
  - **Incomplete orders:** কল/WhatsApp লিংক, contacted/ignore, মেনুতে নতুনের সংখ্যা।
  - **অর্ডার লিস্ট:** সোর্স ব্যাজের নিচে `/lp/slug` দেখায়, ল্যান্ডিং পেজ অনুযায়ী ফিল্টার।
- **টেস্ট (মোট ৫৭টা পাস):** LandingPageTest (১০টা)।
- **ডেমো:** `/lp/nokshi-katha-offer` (বাংলা, ১টি ৳২,৯৫০ / ২টি কম্বো ৳৫,৬০০ ফ্রি ডেলিভারি)।

**ফ্রন্টএন্ড**
- **নতুন পেজ:** `LandingPage`, `LandingThankYou`, `components/landing/*` (সেকশন, কাউন্টডাউন বার ও বক্স, অর্ডার ফর্ম)।
- **থিম:** পেজের রং Tailwind-এর CSS ভেরিয়েবল (`--color-brand`/`--color-hero`) বদলে বসে।
- **Facebook Pixel (`lib/pixel.ts`):** পেজের নিজের Pixel ID দিয়ে ইভেন্ট পাঠায়: PageView, ViewContent, InitiateCheckout, আর থ্যাংক-ইউ পেজে Purchase। Purchase একবারই যায়, `eventID` = অর্ডার নম্বর।
- **ইনকমপ্লিট অর্ডার:** ল্যান্ডিং ফর্ম আর ওয়েবসাইট চেকআউট দুটোতেই ঠিক ফোন নম্বর লিখলে debounce করে সেভ হয়।

**যাচাই (মোবাইল 390px, Playwright)**
- **পেজ:** `lang="bn"`, সার্ভার থেকে বাংলা শিরোনাম বসেছে।
- **অর্ডার:** ২টির কম্বো প্যাকেজ ৳৫,৬০০, ফ্রি ডেলিভারি। অর্ডার `NR-261201-0002`, source=landing_page, UTM fb_ad।
- **ইনকমপ্লিট আর ভিজিট:** ইনকমপ্লিট অর্ডার তৈরি হয়ে পরে converted হয়েছে। ভিজিট ১।
- **অ্যাডমিন:** অর্ডার লিস্টে "Landing page" আর "Website" ব্যাজ আলাদা দেখায়।

**বাকি / পরে**
- ইনকমপ্লিট অর্ডার থেকে এক ক্লিকে ম্যানুয়াল অর্ডার: ফেজ ৪
- বিকাশে অগ্রিম (`require_advance`): ফেজ ৫
- সাইটজুড়ে Pixel + CAPI: ফেজ ৭

### 2026-12-01 — ফেজ ২ সম্পন্ন: কার্ট, চেকআউট ও অর্ডার ম্যানেজমেন্ট
**গুরুত্বপূর্ণ সিদ্ধান্ত**
- **স্টক কমার সময়:** অর্ডার **নেয়ার সময়ই** স্টক কমে (row lock সহ), যাতে স্টকের চেয়ে বেশি বিক্রি না হয়। ক্যানসেল বা রিটার্নে একবারই ফেরত যায়। আগে প্ল্যানে ছিল কনফার্ম হলে কমবে। plan.md আপডেট করা হয়েছে।
- **ইনভয়েস:** PDF-এর বদলে প্রিন্টযোগ্য HTML (`/admin/invoices?ids=`), কারণ dompdf বাংলা যুক্তাক্ষর ভেঙে ফেলে। ব্রাউজার থেকে "Save as PDF" করা যায়।
- **ডেলিভারি জোন:** seeder জোন দুটো **বন্ধ অবস্থায় আর ৳০ চার্জে** তৈরি করে। মালিক চার্জ দিয়ে চালু না করা পর্যন্ত চেকআউট হবে না, যাতে ভুল করে ফ্রি ডেলিভারি না হয়ে যায়। লোকাল ডেমোতে নমুনা চার্জ বসে (৭০/১৩০, ৩০০০-এর বেশিতে ফ্রি) আর `WELCOME10` কুপন থাকে।
- **কার্ট পেজ, চেকআউট আর বিকাশ:** লগইন ছাড়া গেস্ট কার্ট। চেকআউটে শুধু COD। বিকাশ "শীঘ্রই আসছে" হিসেবে দেখায়, কাজ করবে ফেজ ৫-এ।
- **অর্ডার এডিট:** অ্যাডমিন যতক্ষণ অর্ডার কুরিয়ারে যায়নি ততক্ষণ কাস্টমারের তথ্য, ঠিকানা, চার্জ, ছাড় আর নোট এডিট করতে পারেন। মোট টাকা সার্ভারে আবার হিসাব হয়। **আইটেম এডিট** আসবে ফেজ ৪-এ (ম্যানুয়াল অর্ডার বিল্ডারের সাথে)।

**ব্যাকএন্ড**
- **মাইগ্রেশন:** customers, delivery_zones, coupons, orders, order_items, order_status_histories, blocked_entries
- **সার্ভিস:**
  - `PriceCalculator`: দাম, ভ্যারিয়েন্ট, স্টক, কুপন (মেয়াদ, সীমা, প্রতি কাস্টমার সীমা, ন্যূনতম অর্ডার), ফ্রি ডেলিভারি। ক্লায়েন্টের পাঠানো দাম উপেক্ষা করে।
  - `OrderService::place()`: সব সোর্সের অর্ডার এখান দিয়ে তৈরি হয়। ফোন নরমালাইজ, ব্লকলিস্ট চেক, ডুপ্লিকেট ফ্ল্যাগ (একই নম্বরে ৬ ঘণ্টায়), স্টক কমানো, কুপন গণনা, হিস্ট্রি।
  - `OrderNumberGenerator`: `NR-YYMMDD-XXXX`, একই সময়ে নম্বর মিললে আবার চেষ্টা।
  - `OrderStatusService`: স্ট্যাটাস বদলের নিয়ম, টাইমস্ট্যাম্প, স্টক ফেরত, কাস্টমারের গণনা।
- **API:** `checkout/config`, `cart/quote`, `checkout` (মিনিটে ৫ আর ঘণ্টায় ২০টা রেট লিমিট, honeypot, UTM সেভ), `orders/{no}/summary` (HMAC টোকেন)
- **ভাষার ফাইল:** `lang/en|bn/checkout.php` (চেকআউটের error মেসেজ দুই ভাষায়)
- **Filament:**
  - **Orders রিসোর্স:**
    - সোর্স আর স্ট্যাটাস ব্যাজ, ডুপ্লিকেট আইকন
    - স্ট্যাটাস অনুযায়ী ট্যাব, ফিল্টার (সোর্স, স্ট্যাটাস, পেমেন্ট, তারিখ)
    - একটা বা অনেক অর্ডারের স্ট্যাটাস একসাথে বদল, ইনভয়েস প্রিন্ট
    - অর্ডারের বিস্তারিত পাতা (কাস্টমার, পেমেন্ট, আইটেম, হিস্ট্রি)
    - এডিট করলে মোট টাকা আবার হিসাব হয়
  - **আরও রিসোর্স:** Customers (অর্ডার হিস্ট্রি, ব্লক/আনব্লক), Coupons, Blocklist (ফোন/IP), Delivery charges
  - **ড্যাশবোর্ড উইজেট:** আজকের অর্ডার, পেন্ডিং, আজকের বিক্রি, এই মাস
- **টেস্ট (মোট ৪৭টা পাস):**
  - CheckoutTest (১৫টা)
  - AdminOrderTest (৫টা)

**ফ্রন্টএন্ড**
- **নতুন পেজ:** `/cart`, `/checkout`, `/order/:no/thank-you` (`/bn`-সহ)
- **হেডার আর Buy Now:** হেডারের কার্ট আইকন কার্ট পেজে নিয়ে যায়। "Buy Now" চাপলে পণ্য কার্টে যোগ হয়ে চেকআউটে চলে যায়।
- **চেকআউট ফর্ম:**
  - BD ফোন যাচাই (+880 থেকে 01…)
  - এলাকা বাছাই, কুপন, সার্ভার থেকে দাম যাচাই
  - সার্ভারের error ফর্মের ঘরে দেখায়
  - তথ্য localStorage-এ মনে থাকে
- **UTM:** UTM আর fbclid sessionStorage-এ ধরে রাখা হয়, অর্ডারের সাথে যায়।
- **এলাকা বন্ধ থাকলে:** কোনো ডেলিভারি এলাকা চালু না থাকলে কল আর WhatsApp বাটন দেখায়।

**যাচাই (e2e, Playwright)**
- **পুরো পথ:** প্রোডাক্ট → King সাইজ → Buy Now → চেকআউট (+880 নম্বর, Inside Dhaka, WELCOME10) → অর্ডার `NR-261201-0001` → থ্যাংক-ইউ পেজ
- **হিসাব:** ৳১৪৮০ − ১৪৮ + ৭০ = **৳১৪০২**, ঠিক আছে। UTM facebook/winter সেভ হয়েছে।
- **অ্যাডমিন:** লিস্টে "Website" ব্যাজসহ অর্ডার আর বিস্তারিত পাতা দেখা গেছে।
- **ছোট UX ফিক্স:** দাম লোড হওয়ার সময় সারাংশে "৳০"-এর বদলে "…" দেখায়।

**বাকি / পরে**
- লগইন করা কাস্টমারের সার্ভার-কার্ট আর অর্ডার আইটেম এডিট: ফেজ ৪
- কনফার্মেশন মেসেজ: ফেজ ৫
- **মালিকের করণীয়:** অ্যাডমিন → Settings → Delivery charges থেকে ঢাকার ভিতরে আর বাইরের চার্জ বসিয়ে **Active** চালু করতে হবে।

### 2026-12-01 — ফেজ ১ সম্পন্ন: সেটআপ + ক্যাটালগ
**গুরুত্বপূর্ণ সিদ্ধান্ত**
- **Laravel 11 → 12:** `composer audit`-এ Laravel 11-এর ৫টা নিরাপত্তা সমস্যা পাওয়া গেছে, একটা "high" (CRLF injection in email rule)। এগুলোর ফিক্স শুধু 12.60+ ভার্শনে আছে। Laravel 11 আর সিকিউরিটি আপডেট পায় না। তাই **Laravel 12.74** নেয়া হয়েছে (PHP 8.2+ লাগে)।
- **DB collation:** লোকাল MariaDB 10.4-এ `utf8mb4_0900_ai_ci` নেই। তাই `DB_COLLATION=utf8mb4_unicode_ci` ব্যবহার করা হয়েছে, যা MySQL 8-এও চলে।
- **দুই ভাষার ফর্ম:** অ্যাডমিন ফর্মে Filament translatable প্লাগইনের locale switcher-এর বদলে **EN আর BN ঘর পাশাপাশি** রাখা হয়েছে। এতে মালিক একবারে দুই ভাষা লিখতে পারেন। হেল্পার: `App\Filament\Support\Bilingual` আর `FillsTranslations`।
- **হেডিং ফন্ট:** দুই ভাষাতেই **Baloo Da 2**, কারণ এতে ল্যাটিন অক্ষরও আছে। আলাদা Baloo 2 লাগেনি।
- **কিছু কাজ আগের ফেজ থেকে এগিয়ে আনা:** রিভিউ টেবিল + মডারেশন আর নিউজলেটার, কারণ হোমপেজে এগুলো লাগে। গেস্ট কার্ট (localStorage) আর উইশলিস্টও এনে রাখা হয়েছে। কার্ট পেজ আর চেকআউট ফেজ ২-এ।
- **`product_attributes` টেবিল বাদ:** ভ্যারিয়েন্টের অপশন রাখা হচ্ছে `product_variants.options` (JSON) কলামে। database_schema.md আপডেট করা হয়েছে।

**ব্যাকএন্ড (`backend/`)**
- **মাইগ্রেশন:** users (phone, type, is_active), settings, categories, brands, products (SoftDeletes), product_images, product_variants, reviews, banners, pages, newsletter_subscribers, permission টেবিল, personal_access_tokens
- **মডেল:** Category, Brand, Product (effectivePrice/discount/totalStock), ProductImage, ProductVariant, Review, Banner, Page, Setting, NewsletterSubscriber, User (FilamentUser, HasRoles)
- **SettingsRepository:** গোপন মান encrypted থাকে, সব মান ক্যাশে, আর `PUBLIC_KEYS` হোয়াইটলিস্টের মানই শুধু স্টোরফ্রন্টে যায়।
- **Filament:**
  - **থিম ও লোগো:** primary #8F2252, লোগো, Hind Siliguri ফন্ট
  - **রিসোর্স:** Category, Brand, Product (ছবি আর ভ্যারিয়েন্টের repeater), Banner (hero/promo), Review (approve/reject), Static Page, Newsletter, Staff (শুধু Super Admin), General Settings পেজ
  - **রোল:** super_admin, manager, order_staff। Order staff ক্যাটালগ দেখতে পারে না।
- **API (`routes/api.php`):** `bootstrap`, `home`, `products` (category/q/price/stock/sort/pagination), `products/{slug}`, `categories/{slug}`, `pages/{slug}`, `newsletter` (honeypot + rate limit)। `?lang=en|bn` দিয়ে ভাষা বাছাই।
- **SPA:**
  - `SpaController` + `MetaInjector`: title, description, OG, canonical আর hreflang সার্ভার থেকে বসে।
  - `/admin`, `/api` আর static ফাইল এর বাইরে থাকে।
- **Seeder:**
  - Roles, Admin (`.env` থেকে, কোডে পাসওয়ার্ড নেই), Settings (মালিকের ঠিকানা/ফোন)
  - DemoCatalog: রেফারেন্স ছবি দিয়ে ১০টা প্রোডাক্ট, ৫টা ক্যাটাগরি, ব্যানার, রিভিউ, পেজ। শুধু লোকালে চলে।
- **টেস্ট (২৭টা, সব পাস):**
  - StorefrontApiTest
  - AdminAccessTest
  - AdminCatalogTest (Livewire দিয়ে দুই ভাষায় create/edit)
  - SettingsAndSeoTest
  - ProductPricingTest

**ফ্রন্টএন্ড (`frontend/`)**
- Vite + React 19 + TypeScript + Tailwind 4। UI.md v2-এর ডিজাইন টোকেন `index.css`-এর `@theme`-এ।
- **রাউট:** `/`, `/category/:slug`, `/products?q=`, `/product/:slug`, `/page/:slug`, আর এগুলোর `/bn/...` সংস্করণ
- **হোমপেজ:** রেফারেন্সের ক্রমে সব সেকশন:
  - টপ বার, হেডার, নেভ
  - হিরো স্লাইডার, ট্রাস্ট স্ট্রিপ
  - ক্যাটাগরি টাইল, জনপ্রিয় পণ্য (ট্যাবসহ)
  - প্রোমো, নতুন আগমন, রিভিউ
  - নিউজলেটার, ফুটার, ভাসমান WhatsApp
- **প্রোডাক্ট পেজ:** গ্যালারি, ভ্যারিয়েন্ট, পরিমাণ, কার্টে যোগ, WhatsApp-এ অর্ডার (প্রোডাক্টের নাম আর লিংক আগে থেকে লেখা), কল, ট্যাব, রিলেটেড প্রোডাক্ট
- **লিস্টিং পেজ:** সর্টিং, দামের ফিল্টার, স্টক ফিল্টার, পেজিনেশন
- **মোবাইল:** হ্যামবার্গার ড্রয়ার আর ২ কলামের গ্রিড
- **Code splitting:** হোম ছাড়া বাকি পেজ আলাদা chunk-এ লোড হয়।

**যাচাই**
- Playwright দিয়ে ডেস্কটপ (1280) আর মোবাইল (390) স্ক্রিনশট নেয়া হয়েছে, EN আর BN দুটোতেই। Console error নেই।
- অ্যাডমিনে লগইন করে প্রোডাক্ট লিস্ট আর এডিট পেজ খুলে দেখা হয়েছে।

**জানা বিষয় / পরে করতে হবে**
- ডেমো ছবি রেফারেন্স থেকে কাটা, তাই রেজোলিউশন কম। আসল প্রোডাক্ট ছবি মালিক অ্যাডমিন থেকে দেবেন।
- "Buy Now" এখন কার্টে যোগ করে। সরাসরি চেকআউট হবে ফেজ ২-এ।
- লগইন, উইশলিস্ট পেজ আর অর্ডার ট্র্যাক লিংক এখনো চালু হয়নি (ফেজ ২ ও ৪)।
- ছবিকে WebP-তে রূপান্তর আর থাম্বনেইল তৈরি বাকি। Intervention Image ইনস্টল করা আছে, কাজ হবে ফেজ ৮-এ (পারফরম্যান্স)।
- Lint-এ ৩টা ছোট সতর্কবার্তা আছে (setState-in-effect, Date in render)। কোনো ক্ষতি করে না, ফেজ ৮-এ পরিষ্কার করা হবে।

### 2026-12-01 — ফেজ প্ল্যান ৮টায় আনা হয়েছে
- **কী হলো:**
  - মালিকের নির্দেশে ১০টা ফেজ (০–৯) মিলিয়ে ৮টা (১–৮) করা হয়েছে।
  - **যা মেলানো হলো:** আগের সেটআপ আর কোর ক্যাটালগ এখন ফেজ ১। আগের নোটিফিকেশন আর বিকাশ এখন ফেজ ৫।
  - প্রতিটা ফেজে "শেষে মালিক কী দেখবেন" আর "কোন বাইরের তথ্য লাগবে" যোগ হয়েছে।
- **আপডেট:** `plan.md` (v4, §১৪), `architecture.md` (ডেপ্লয় এখন ফেজ ৮), `CLAUDE.md`, `chat_history.md`
- **Git প্রস্তুতি:**
  - `.gitignore` তৈরি হয়েছে।
  - সার্ভারের তথ্য `deploy/hosting.local.md`-এ সরানো হয়েছে (রিপো পাবলিক)।
  - রিপো: https://github.com/snsbd247/nokshirong.git
  - `git init` আর প্রথম push হবে ফেজ ১ শেষে।
- **কোড:** কোনো কোড লেখা হয়নি।

### 2026-12-01 — মালিকের সিদ্ধান্ত অনুযায়ী ডকুমেন্ট আপডেট
- **কী হলো:** §১৬-এর ৮টা সিদ্ধান্ত সব ডকুমেন্টে বসানো হয়েছে।
- **architecture.md:** পুরো নতুন করে লেখা হয়েছে।
  - Filament-এর ফোল্ডার কাঠামো (Resources/Pages/Actions)
  - অ্যাডমিন REST API বাদ
  - SmsManager (BulkSMSBD ↔ GreenWeb, প্রধান আর ব্যাকআপ)
  - শুধু BkashTokenized
  - কুরিয়ারে শুধু ম্যানুয়াল পাঠানো
  - EN/BN i18n
  - settings টেবিলে encrypted credential
- **database_schema.md:**
  - translatable কলাম আর locale ফিল্ড যোগ হয়েছে
  - payments টেবিল শুধু PGW-এর জন্য
  - fraud_checks থেকে থার্ড-পার্টি বাদ
- **plan.md:** v3
- **UI.md:** ভাষা আর Filament নোট যোগ হয়েছে
- **CLAUDE.md:** চূড়ান্ত সিদ্ধান্তের সারাংশ যোগ হয়েছে
- **কোড:** কোনো কোড লেখা হয়নি।

### 2026-12-01 — সব স্ক্রিন v2 স্টাইলে + লোগো + যোগাযোগ
- **কী হলো:**
  - `Product`, `Landing`, `Track` আর `Admin` artboard v2 টোকেন দিয়ে নতুন করে বানানো হয়েছে।
  - অ্যাডমিনে ফ্রড রিস্ক কলাম, রিস্ক ফিল্টার আর "ঝুঁকিপূর্ণ অর্ডার" সংখ্যা যোগ হয়েছে।
  - লোগো প্রসেস করা হয়েছে: স্বচ্ছ ব্যাকগ্রাউন্ডের নামের অংশ (`design/logo-wordmark.png`) আর ছোট গোল লোগো। দুটোই ক্যানভাসে আপলোড হয়েছে।
  - সব পেজে মোবাইল নম্বর 01315556633 আর ধানমন্ডির ঠিকানা বসানো হয়েছে।
- **নতুন ফাইল:** `design/logo.png` (মালিকের দেয়া), `design/logo-wordmark.png`
- **আপডেট:** `UI.md`, `plan.md` (ব্যবসার তথ্য), `chat_history.md`
- **বাকি:** মোবাইল হোমপেজ, কার্ট/চেকআউট, লগইন আর বাকি অ্যাডমিন স্ক্রিনের ডিজাইন (তালিকা: UI.md §৪)

### 2026-12-01 — হোমপেজ ডিজাইন v2 (মালিকের রেফারেন্স অনুযায়ী)
- **কী হলো:**
  - রেফারেন্স ছবি থেকে রং মেপে নেয়া হয়েছে।
  - ছবি থেকে প্রোডাক্ট, ক্যাটাগরি, হিরো, প্রোমো, নতুন আগমন আর রিভিউয়ের ২০টা ছবি আর লোগো কেটে ক্যানভাসে আপলোড করা হয়েছে।
  - হোমপেজ artboard (`Main`) পুরো নতুন করে বানানো হয়েছে।
- **নতুন ফাইল:** `design/reference-homepage.png` (মালিকের রেফারেন্স)
- **আপডেট:** `UI.md` (v2 টোকেন, হোমপেজের সেকশনের কাঠামো, স্ক্রিন স্ট্যাটাস), `chat_history.md`
- **বাকি:**
  - Product, Landing, Track আর Admin artboard এখনো পুরনো মেরুন/ক্রিম স্টাইলে আছে, নতুন স্টাইলে আনতে হবে।
  - মোবাইল হোমপেজের ডিজাইন।

### 2026-12-01 — ডকুমেন্টেশন কাঠামো
- **কী হলো:**
  - ৬টা প্রজেক্ট ডকুমেন্ট তৈরি হয়েছে: `plan.md`, `architecture.md`, `database_schema.md`, `UI.md`, `chat_history.md`, `development_history.md`।
  - কাজের নিয়মসহ `CLAUDE.md` তৈরি হয়েছে।
  - পুরনো `NOKSHIRONG_PLAN.md` মুছে ফেলা হয়েছে। এর সব কনটেন্ট নতুন ফাইলগুলোতে আছে।
- **নতুন যোগ:** কুরিয়ার API ভিত্তিক ফ্রড চেকের ডিজাইন (সার্ভিস, টেবিল, রিস্ক স্কোর)।
- **কোড:** কোনো কোড লেখা হয়নি।

### 2026-12-01 — UI ডিজাইন খসড়া
- ডিজাইন ক্যানভাসে ৫টা স্ক্রিন বানানো হয়েছে: https://claude.ai/artifact/8a4xDszXkqvCwCDZ4T3QyC
- **বাকি:** অ্যাডমিন অর্ডার লিস্টে ফ্রড ব্যাজের কলাম যোগ করা।

### 2026-12-01 — প্রথম প্ল্যান
- `NOKSHIRONG_PLAN.md` (v1) তৈরি হয়েছিল। পরে এটা ৬টা ফাইলে ভাগ করা হয়েছে।
