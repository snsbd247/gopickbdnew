# development_history.md — ডেভেলপমেন্ট লগ

> **নিয়ম:**
> - প্রতিটা কাজ শেষে নতুন এন্ট্রি **উপরে** যোগ করতে হবে।
> - প্রতিটা এন্ট্রিতে থাকবে: তারিখ, ফেজ, কী করা হলো, কোন ফাইল বা মাইগ্রেশন বদলালো, টেস্টের ফলাফল, আর কী বাকি বা কোন সমস্যা জানা আছে।
> - কাজ শুরুর আগে "বর্তমান অবস্থা" সেকশন দেখে নিতে হবে।

## বর্তমান অবস্থা

| বিষয় | অবস্থা |
|---|---|
| বর্তমান ফেজ | **ফেজ ১ সম্পন্ন** (2026-12-01)। পরের কাজ ফেজ ২। |
| কোড | `backend/` (Laravel 12.74 + Filament 3.3), `frontend/` (React 19 + Vite 8 + Tailwind 4) |
| টেস্ট | ব্যাকএন্ড: ২৭টা টেস্ট পাস (93 assertions)। ফ্রন্টএন্ড: `tsc` ঠিক আছে, build সফল, ব্রাউজারে console error নেই। |
| পরবর্তী ধাপ | **ফেজ ২:** কার্ট পেজ, চেকআউট, ডেলিভারি জোন, কুপন, COD অর্ডার, Filament অর্ডার রিসোর্স (সোর্স ব্যাজ), ইনভয়েস, স্টক |
| ব্লকার | নেই। ডেপ্লয়ের আগে (ফেজ ৮) cPanel-এর PHP 8.2+, `intl`, SSH আর Composer যাচাই করতে হবে। |

### লোকালে চালানো
- **Backend:** `cd backend && php artisan serve` → http://127.0.0.1:8000। অ্যাডমিন `/admin`, লগইন তথ্য `backend/.env`-এর `ADMIN_EMAIL`/`ADMIN_PASSWORD`-এ (gitignored)।
- **Frontend dev:** `cd frontend && npm run dev` → http://127.0.0.1:5173
- **Production build:** `npm run build`, আউটপুট যায় `backend/public/app`-এ।

### ফেজ চেকলিস্ট (মোট ৮টা: বিস্তারিত plan.md §১৪)
- [x] ১. সেটআপ + ক্যাটালগ (2026-12-01)
- [ ] ২. কার্ট, চেকআউট ও অর্ডার ম্যানেজমেন্ট
- [ ] ৩. ল্যান্ডিং পেজ সিস্টেম
- [ ] ৪. কাস্টমার অ্যাকাউন্ট, ম্যানুয়াল অর্ডার ও ট্র্যাকিং
- [ ] ৫. পেমেন্ট (বিকাশ PGW) ও নোটিফিকেশন (WhatsApp/SMS)
- [ ] ৬. কুরিয়ার ও ফ্রড চেক
- [ ] ৭. মার্কেটিং, রিপোর্ট ও SEO
- [ ] ৮. টেস্টিং, সিকিউরিটি ও লাইভ ডেপ্লয়

---

## লগ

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
