# development_history.md — ডেভেলপমেন্ট লগ

> **নিয়ম:**
> - প্রতিটা কাজ শেষে নতুন এন্ট্রি **উপরে** যোগ করতে হবে।
> - প্রতিটা এন্ট্রিতে থাকবে: তারিখ, ফেজ, কী করা হলো, কোন ফাইল বা মাইগ্রেশন বদলালো, টেস্টের ফলাফল, আর কী বাকি বা কোন সমস্যা জানা আছে।
> - কাজ শুরুর আগে "বর্তমান অবস্থা" সেকশন দেখে নিতে হবে।

## বর্তমান অবস্থা

| বিষয় | অবস্থা |
|---|---|
| বর্তমান ফেজ | **লাইভ: v1.56.0 (2026-12-28), চার সাইট আর শাখার PC।** **সব ১৫টা ফেজ সম্পন্ন।** **চলমান (2026-12-26 থেকে): plan.md §১৪.ট — নতুন ১৪টা মডিউল ধাপে ধাপে (১ Affiliate → ১৪ AI assistant), দল ক–ঙ শেষে লাইভ। দল ক (১–৩), দল খ (৪–৭) আর দল গ (৮–৯), দল ঘ (১০–১২), দল ঙ (১৩–১৪) তৈরি — ১৪টাই শেষ।** **v1.54.0 (2026-12-27):** Attendance-এ ফিল্টার আর মাসের রিপোর্ট। **v1.53.0 (2026-12-27):** Modules আর Roles পেজ গোছানো, আপলোডের ছবি WebP, শাখার PC-তে সার্ভার জমা বন্ধ। **v1.52.0 (2026-12-27):** §১৪.ঠ ধাপ ৪ তৈরি (CRM, Budget, Loans, Fleet, Recruitment, Rentals); ২০টা কাজই শেষ। **v1.51.0 (2026-12-27):** §১৪.ঠ ধাপ ৩ তৈরি: Pharmacy, Membership, EMI, SMS campaigns; private আপলোডের নিরাপত্তা ঠিক। **v1.50.0 (2026-12-27):** §১৪.ঠ ধাপ ২ তৈরি: Garage, Appointments, Contracts। **v1.49.0 (2026-12-27):** §১৪.ঠ ধাপ ১ (৪ ধাপের মধ্যে) তৈরি: ব্যাচ-মেয়াদ, রুম-র‍্যাক-তাক, ২ ধাপের লগইন + Activity log, Google Drive ব্যাকআপ; এরপর ধাপ ২ (Garage, Appointments, Contracts)। **v1.48.0 (2026-12-27):** Social inbox, AI assistant, Laravel 12.78। **v1.47.0 (2026-12-27):** HR রোস্টার, কমিশন, লেটে কাটা, বেতনের ইতিহাস, পে স্লিপ SMS। **v1.46.0 (2026-12-27):** Fixed assets, Bank reconciliation। **v1.45.0 (2026-12-27):** Quotations, Feedback, Purchase orders + রি-অর্ডার, Repair। **v1.44.0 (2026-12-27):** Affiliate, Offers, মালিকের দৈনিক রিপোর্ট; হাজিরায় মাঝের পাঞ্চ আর Out of office। **v1.43.1 (2026-12-26):** ছবি না থাকলে Main logo (wide), logo-round.png আর ডিফল্ট নয়। **v1.43.0 (2026-12-26):** স্টাফ প্রোফাইল, আলাদা/আংশিক বেতন, স্যালারি শিট, উৎসব বোনাস, অটো ওভারটাইম, Tasks; মেনুতে wide লোগো অথবা নাম। **v1.42.1 (2026-12-24):** Abandoned Carts-এ SMS ফিল্টার/চিহ্ন/কার্ড। **v1.42.0 (2026-12-24):** হাজিরা মেশিন মডিউল (ADMS push / সার্ভার pull / USB), Late in / Early out। **v1.41.3 (2026-12-24):** অনলাইন স্টোর বন্ধ = মেনুতে Online orders আর Visit Website নেই। **v1.41.2 (2026-12-24):** অনলাইন স্টোর বন্ধ = সাইট খুললে অ্যাডমিন লগইন; erp সার্ভারে ea-php83 `intl`। **v1.41.1 (2026-12-24):** বন্ধ মডিউলের পেজ মেনু থেকে লুকায় (Super Admin-ও), নতুন সাইট erp.trnetbd.com। **v1.41.0 (2026-12-24):** Android অ্যাপ (TWA) — কাস্টমার + স্টাফ, smartpos365-এর প্রথম APK। **v1.40.0 (2026-12-24):** অডিটের প্রথম দফার ফিক্স। **v1.39.5 (2026-12-23):** Landing Pages Products ড্রপডাউনে (1.39.4-এ আলাদা লাইন; আগে Marketing-এ লুকানো)। **v1.39.3 (2026-12-23):** অ্যাডমিন মেনুর নাম সেটিং থেকে — ডিফল্ট কোম্পানির নাম, চাইলে কাস্টম; সবসময় এক লাইনে, বড় হলে ফন্ট ছোট। **v1.39.1–1.39.2 (2026-12-23):** Abandoned Carts থেকে SMS — একজনকে বা বাছাই করে একসাথে; ল্যান্ডিং পেজের ছোট লিংক `/l/{id}`। **v1.39.0 (2026-12-23):** পুরো সিস্টেম শুধু ইংরেজি (অ্যাডমিন, ওয়েবসাইট, কাস্টমারের SMS/কল/ইনভয়েস; ৳ থাকে; `/bn` লিংক রিডাইরেক্ট) আর প্রোডাক্টের Stock movement রিপোর্ট Print/CSV/Excel। **v1.38.0 (2026-12-22):** Developer রোল (মডিউল + সাবস্ক্রিপশনের মেয়াদ শুধু Developer, কারো কাছে দেখা যায় না) আর Monthly/Yearly সাবস্ক্রিপশন — মেয়াদ শেষে বাকিরা পেমেন্টের পেজে। **v1.37.2 (2026-12-22):** ড্যাশবোর্ডের Return Requests এখন শুধু খোলা রিটার্ন অনুরোধ গোনে। **v1.37.1 (2026-12-22):** অ্যাডমিনে এক লাইনে "Smart POS 365"; smartpos365.click-এ ২ বছরের কম্পিউটার শোরুমের ডেমো (সব মডিউলে ডেটা)। **v1.36.0 (2026-12-22):** ইনভয়েস/কাস্টমার ধরে টাকা নেয়া (পুরনো বিল আগে, বাড়তি ওয়ালেটে), কাস্টমার-সাপ্লায়ার প্রোফাইল ও স্টেটমেন্ট (PDF/CSV), সাপ্লায়ারকে মাল ফেরত। **v1.37.0 (2026-12-22):** New sale-এ বিক্রির ধরন (Cash/Credit/Cheque/Card/Bank/Mixed), চেক পেন্ডিং → Cleared/Bounced, কাস্টমার গ্রুপ ধরে দাম (New sale + POS), New sale-এর নতুন ডিজাইন। **v1.35.2 (2026-12-22):** অ্যাডমিন প্যানেলে কপিরাইট ফুটার। **v1.35.1 (2026-12-21):** প্রোডাক্টের ডিটেইলসে স্টকে থাকা সিরিয়াল (ভ্যারিয়েন্ট ধরে)। **v1.35.0 (2026-12-21):** প্রতিটা প্রোডাক্টের ডিটেইলস পেজ (বিক্রি/কেনা/স্টকের ইতিহাস)। **v1.34.3:** অ্যাডমিন মেনু কাজ ধরে গোছানো। **v1.34.2:** Sales মেনুতে, A4 + থার্মাল প্রিন্ট। **v1.34.1:** New sale-এ স্ক্যান/সার্চে পণ্য, নমুনার মতো নতুন Sales ইনভয়েস। **v1.34.0:** নতুন মডিউল More couriers (RedX, Paperfly, eCourier), More payment gateways (SSLCommerz, Nagad), Sales (দোকানের বিক্রি আলাদা পেজ + A4 ইনভয়েস)। **v1.33.1 (2026-12-21):** কম্পিউটার শোরুমের ডেমো; nokshirong.com এখন smartpos-এর আগের দোকানের কপি (শাখার PC এখানে সিংক করে), smartpos365.click নতুন "Tech Showroom" ডেমো। **v1.33.0 (2026-12-20):** নতুন মডিউল Serial numbers & warranty (ফেজ ১১, plan.md §১৪.ঝ)। **v1.32.0 (2026-12-20):** আসন্ন মডিউল ১০ — Field sales / SR। **v1.31.0 (2026-12-20):** আসন্ন মডিউল ৯ — Customer app / PWA। **v1.30.2 (2026-12-20):** Edit Order-এ সব এক পাতায় (পণ্য/পরিমাণ/দাম + চার্জ + কাস্টমার), তিন লাইভ সাইটে। **v1.30.1 (2026-12-20):** জরুরি — অর্ডারের পণ্য/পরিমাণ/দাম বদলানো (Edit products), লাইভ gopickbd-তে। **v1.30.0 (2026-12-20):** আসন্ন মডিউল ৮ — VAT Mushak। **v1.29.0 (2026-12-20):** আসন্ন মডিউল ৭ — Production (BOM)। **v1.28.0 (2026-12-20):** আসন্ন মডিউল ৬ — Own delivery riders। **v1.27.0 (2026-12-20):** আসন্ন মডিউল ৫ — Wholesale & dealer। **v1.26.0 (2026-12-20):** আসন্ন মডিউল ৪ — Helpdesk। **v1.25.0 (2026-12-20):** আসন্ন মডিউল ৩ — Pre-order & subscription। **v1.24.0 (2026-12-20):** আসন্ন মডিউল ২ — Gift cards & vouchers (লাইভে ডেপ্লয় সব মডিউল শেষে একবারে)। **v1.23.0 (2026-12-20):** নতুন মডিউল Due book (আসন্ন মডিউলের ১ নম্বর, plan.md §১৪.জ)। **v1.22.2 (2026-12-19):** অটো কলে ePBX সংযোগ। **v1.22.1 (2026-12-19):** সম্ভাব্য ডুপ্লিকেট অর্ডারের চিহ্ন। **v1.22.0 (2026-12-19):** অটো কল (টেস্ট মোড)। **v1.21.4 (2026-12-19):** Orders তালিকায় পণ্য+পরিমাণ (অপশন)। **v1.21.3 (2026-12-15):** ল্যান্ডিং পেজের ছোট ফন্ট। **v1.21.2 (2026-12-15):** Orders তালিকায় চোখ → পপ-আপ। **v1.21.0 (2026-12-15):** Processing = কুরিয়ার ডেলিভারি করছে (Shipped-এর পরে), ল্যান্ডিং পেজের ছবি+ভিডিও স্লাইডার, Orders তালিকা ২৫টা। **v1.20.2 (2026-12-14):** Offline sync পাইলট শুরু — smartpos365-এর প্রথম শাখার কম্পিউটার বসানো (plan.md §১৪.ছ ধাপ ৫ 🟡, বাকি ৪ শাখা মালিকের তথ্য পেলে)। **v1.19.0 (2026-12-13):** Multi-branch মডিউল (ধাপ ১)। **এই রিপো (`gopickbdnew`) এখন gopickbd-এর জন্য (শুধু ইকমার্স), 2026-12-08 থেকে।** **v1.14.0:** পুরনো Node সাইটের সব ডেটা আর API আনা (`import:legacy-shop`), লাইভ https://gopickbd.com। **v1.14.1:** লয়্যালটি পয়েন্ট → ওয়ালেট, হোমপেজ সেকশন টগল, SMTP, GTM। **v1.14.2:** নতুন হিরো স্লাইডার + ৪টা ব্যানার, ১০টা ল্যান্ডিং পেজ। **v1.14.3:** চেকআউট বন্ধ থাকার ফিক্স (ডেলিভারি জোন চালু, ড্যাশবোর্ডে সতর্কবার্তা)। **v1.14.4:** Settings → Theme-এ Boxed / Full width (gopickbd-তে Full), প্রিন্টে Powered by বন্ধ (gopickbd)। **v1.14.5:** SEO অডিট আর ফিক্স (সার্ভারের HTML-এ লেখা, 404, noindex, schema, sitemap, llms.txt)। **v1.14.6:** নতুন ক্যাটাগরি (Rain Gear, Torch & Lights), ব্র্যান্ড, ছবি ছোট, হোমপেজ CLS ফিক্স। আগের ইতিহাস smartpos365 (মুদি দোকান) থেকে: **v1.12.0:** ওজনে বিক্রি, Shareholder (শুধু দেখা), কর্মচারীর রোল, সর্বনিম্ন অর্ডার আর ফ্রি ডেলিভারি (plan.md §১৪.ঙ)। **v1.13.0:** মোবাইল অ্যাডমিন (নিচে ট্যাব বার)। **v1.13.1:** MIS রিপোর্ট (৩৪টা)। **v1.13.2:** দোকানের ভেতরের কাজের ডেমো (সাপ্লায়ার, পারচেজ, খরচ, হাজিরা, স্টাফ)। **v1.13.3–1.13.4:** MIS-এর নতুন ডিজাইন, A4 PDF প্রিন্ট। **v1.13.5–1.13.6:** PDF/প্রিন্ট ক্লাসিক স্টাইলে, হেডার মালিকের নমুনায়। **v1.13.7:** মোবাইল ড্যাশবোর্ড আর POS মালিকের নমুনায়। **v1.13.10:** চার্ট অফ অ্যাকাউন্টস সহজ ভাষায় আর সংশোধন। **v1.13.9:** প্রিন্টে লোগো অথবা নাম, টপবার সব পেজে একই। **v1.13.8:** সব পেজের ডিজাইন অডিট, সার্চে বড়-ছোট অক্ষর আলাদা নয়, POS-এ SKU, POS বিক্রির রসিদ + A4 ইনভয়েস। লাইভ: https://smartpos365.click (নতুন cPanel)। NokshiRong-এর কোড আলাদা রিপো `nokshirong`-এ (v1.11.2)। **v1.13.11:** রোল আর পার্মিশন (Roles & permissions পেজ), POS Cash in/out-এর কারণ। **v1.13.12:** অ্যাডমিন মনোক্রোম (লাইভে চালু)। |
| কোড | `backend/` (Laravel 12 + Filament 3.3), `frontend/` (React 19 + Vite 8 + Tailwind 4) |
| টেস্ট | ব্যাকএন্ডে ৪০০টা টেস্ট পাস (v1.39.0, 2026-12-23); পরে নতুন `AbandonedCartSmsTest` (৬) আর `AdminBrandNameTest` (৩) — প্রতি রিলিজে সংশ্লিষ্ট ক্লাসগুলো পাস (v1.39.3)। ফ্রন্টএন্ডে `tsc` আর oxlint পরিষ্কার। টেস্ট DB শেয়ার্ড (`gopickbd_test`) — একসাথে দুটো টেস্ট রান চালানো যাবে না, আলাদা রান লাগলে অন্য DB-র phpunit কনফিগ। |
| পরবর্তী ধাপ | মালিকের কাছ থেকে যা লাগবে: দোকানের নাম, লোগো আর ফোন; পণ্যের তালিকা; কর্মচারী আর শেয়ারহোল্ডারদের নাম ও ইমেইল; ডেলিভারি এলাকা আর চার্জ; পাল্লার ধরন (লেবেল প্রিন্ট করে কিনা)। এরপর অ্যাডমিনে সেটআপ। |
| ব্লকার | কোডে নেই। |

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
- [x] ১৫. Multi-vendor + Commission (2026-12-03)

---


## লগ

### 2026-12-28 — পুরো সফটওয়্যারের ফ্লো চেক আর সংশোধন (v1.56.0, ফেজ ৮) ✅
- **কীভাবে:** এলাকা ধরে ৯টা এজেন্ট কোড পড়েছে (অর্ডার, পেমেন্ট, POS/স্টক/সিংক, হিসাব/HR, ওয়েবসাইট, নিরাপত্তা, সার্ভার, SEO), প্রতিটা দাবি কোডে যাচাই করে ঠিক করা; তারপর স্বাধীন কোড রিভিউ, আর আলাদা কপিতে (৫৬টা মডিউল চালু) ২৩২টা অ্যাডমিন পেজ ৭টা রোলে, ৩৩টা হিসাব-স্টকের মিল, দোকান আর POS/অ্যাডমিন আসল ব্রাউজারে (মোবাইল + ডেস্কটপ)।
- **সংশোধন:** CHANGELOG v1.56.0। নতুন: `payments:recheck`, `Components/ErrorBoundary.tsx`, `lib/formErrors.ts`, `Permissions::canEditInline()`, `StaffBell::forOrder()`, `PurchaseReturnService::addReturnableQty()`; মাইগ্রেশন `2027_01_08_100000_flow_check_fixes`।
- **দ্রুত:** Due book ১০৮২ → ৩৮৫, Purchases ৫৮১ → ১২৭, Stock levels ৪৪৫ → ১৬১ query।
- **টেস্ট:** ৬৬৯টা ব্যাকএন্ড টেস্ট পাস (নতুন `FlowCheckFixesTest`, ২৫টার বেশি), `tsc` আর oxlint পরিষ্কার। দুই ভাগে একসাথে চালালে `GroceryDemoTest` আর `MediaWebpTest` একই নকল ছবির ফোল্ডারে ধাক্কা খায়; আলাদা চালালে পাস।
- **জানা সীমা:** সিরিয়াল/ব্যাচের পণ্য Head office ↔ অফলাইন শাখায় ট্রান্সফার; শাখার PC-র বিক্রিতে ভেন্ডরের আয়; শেষ পিস একসাথে দুই জায়গায় বিক্রি; কুপনের গোনা আর ডিলারের বাকির সীমা শাখার PC-তে শুধু নিজের তথ্যে। মডিউল বন্ধ থাকা অবস্থায় অর্ডার বাতিল হলে সেই মডিউলের হিসাব (ওয়ালেট, ভেন্ডর, affiliate) উল্টায় না।

### 2026-12-28 — মোবাইলে ওয়েবসাইট দ্রুত (v1.55.1–৩, ফেজ ৮) ✅
- মালিকের PageSpeed রিপোর্ট থেকে। Google-এর মাপ, মোবাইল (Performance/Accessibility/Best Practices/SEO): gopickbd.com ৫৫/৯০/৯৬/১০০ → **৯৮/১০০/৯৬/১০০** (LCP ১০.৫ → ১.৭ সে, CLS ০.২৬ → ০, SI ৭.০ → ৪.০); smartpos365.click ৫৮/৯০/১০০/১০০ → **৯৬/১০০/১০০/১০০** (v1.55.2-তে মাপা)।
- কীভাবে: architecture.md §৯ "পারফরম্যান্স"। নতুন `Storefront\FirstPaint`, `Media\SmallImage`, `lib/loadTracker.ts`, `lib/lazyPage.tsx`, `fonts/`; হোমপেজে পণ্যপ্রতি query বাদ; ছাড়ের ব্যাজের রং `#e1155a`; `brand.logo_size`। মাইগ্রেশন নেই।
- টেস্ট: পুরো স্যুট ৬৪৪টা পাস (`StorefrontSpeedTest` নতুন, ৭টা)। চার সাইট আর শাখার PC-তে v1.55.3; gopickbd-এ Pixel/GTM/GA4 চলছে।
- জানা সীমা: হোস্টিং HTTP/1.1 (HTTP/2 হোস্টিং কোম্পানিকে চালু করতে হবে); Google-এর টেস্ট সার্ভার থেকে লাইন ধীর, তাই Speed Index ওঠানামা করে। gopickbd-এর Best Practices ৯৬: Pixel-এর সাথে জোড়া Conversions API Gateway (`capig.datah04.com`) 404 দেয়, Meta Events Manager-এর সেটিং।

### 2026-12-27 — Smart POS 365-এর নতুন Reels বিজ্ঞাপন (মালিকের ভয়েসে) ✅
- আগের ভিডিওর বদলে নতুন: ১০৮০×১৯২০, ৩০ fps, ৬৮ সেকেন্ড, −১৪ LUFS। ৮ ধরনের কোম্পানি ধরে ৫৬টা মডিউলের নাম, সফটওয়্যারের আসল স্ক্রিন (ডেমো তথ্য), মিউজিক আর সাউন্ড ইফেক্ট নিজেদের বানানো, শেষে WhatsApp নম্বর আর smartpos365.click।
- ফাইল রিপোর বাইরে: `video-smartpos365/SmartPOS365-Ad.mp4`, `cover-ad.png`; সোর্স `src/Ad.tsx`, `src/ad.json`, `audio/ad.mjs`। সফটওয়্যারের কোডে কোনো বদল নেই।

### 2026-12-27 — gopickbd.com-এর অব্যবহৃত ছবি মোছা, Smart POS 365-এর Reels ভিডিও ✅
- **ছবি (শুধু gopickbd.com, মালিকের অনুমতিতে):** DB-তে নেই এমন ৩৫৬টা ফাইলের মধ্যে ১৬১টা (৭৫.২ MB) ডিসেম্বরের access log-এ একবারও খোলা হয়নি; ব্যাকআপ নিয়ে মোছা হয়েছে (`backups/gopickbd-unused-images-2026-12-27.tar` + `.sha256`, এই PC-তে)। বাকি ১৯৫টা (১৭২.৬ MB) রাখা হয়েছে: Facebook বিজ্ঞাপন/ক্যাটালগ এখনো খোলে। পরে যাচাই: ১১টা লাইভ পণ্যের পেজে ভাঙা ছবি ০।
- **ভিডিও:** রিপোর বাইরে `E:\Sagor\Web Application Setup\video-smartpos365\` (Remotion)। আসল স্ক্রিন ডেমো দোকানের লোকাল কপি থেকে; ৫৬টা মডিউলের নামই আছে। ভয়েস বদলাতে `audio/voice/`-এর ফাইল বদলে `node audio/mix.mjs`, তারপর render।
- **জানা ছোট সমস্যা:** মোবাইলে POS পেজে শাখা বাছাইয়ের বক্স "POS" শিরোনাম আর "Shift on"-এর উপর উঠে যায় (একাধিক শাখা থাকলে)। কোড বদলানো হয়নি।

### 2026-12-27 — আগের ছবি WebP (v1.55.0, ফেজ ৮) ✅
- `MediaWebp` কমান্ড, `ImageOptimizer::encode/shareable`, টেস্ট `MediaWebpTest` (৪)।
- **gopickbd.com-এ মাপা (আগে):** ব্যবহার হওয়া পণ্যের ছবি ১৬৮১টা, ১৪৮ MB; নমুনা ৮০টায় ~৪২% কমে। আরও ৩৫৬টা ফাইল (২৪৮ MB) ডাটাবেসে কোথাও নেই; মালিকের অনুমতি ছাড়া মোছা হয়নি।
- **ফল (gopickbd.com, 2026-12-27):** ১৪২৩টা ছবি WebP, ১৩৪ MB থেকে ৭৩ MB; ২৭১টায় লাভ ছিল না, আগের মতোই। একটাও হারায়নি বা নষ্ট হয়নি; চালু ১১টা পণ্য, ল্যান্ডিং আর ক্যাটাগরি পেজ ব্রাউজারে দেখা হয়েছে। বেশিরভাগ ছবি মুছে ফেলা পুরনো পণ্যের।
- পুরো স্যুট ৬৩৭টা পাস। v1.55.0 চার সাইট আর শাখার PC-তে।

### 2026-12-27 — app:update-এর আইকন ভুল (v1.54.1) ✅
- ডেমোতে v1.54.0 দেয়ার সময় ধরা পড়ে, আসল সাইটে যাওয়ার আগেই ঠিক। blade-এ `<x-heroicon-...>` লেখা যাবে না, `<x-filament::icon icon="heroicon-...">` লিখতে হবে।

### 2026-12-27 — হাজিরার ফিল্টার আর মাসের রিপোর্ট (v1.54.0, ফেজ ১৪) ✅
- **নতুন:** `AttendanceMonth`, `AttendancePrintController`, view `attendance-month` (পেজ আর ছাপা)। **বদল:** `AttendanceSheet` (`tab`, `month`, `q`, `dept`, `show` ঠিকানায় থাকে, তাই লিংক পাঠানো যায়)।
- **ঠিক:** Half day আগে "Early out" গোনা হতো; এখন হয় না।
- **যাচাই:** `AttendanceMonthTest` (৪), হাজিরা আর HR-এর বাকি টেস্ট, পুরো স্যুট ৬৩১টা পাস; মোবাইল আর ডেস্কটপে দেখা হয়েছে।

### 2026-12-27 — মডিউল আর রোল গোছানো, ছবি WebP, শাখার PC (v1.53.0, ফেজ ৮, ৯, ১৪) ✅
- **Modules:** `ModuleSettings` (১২ ভাগ, `describe()`, `searchWords()`), নতুন view `modules`, `modules-tools`। নির্ভরতা একের পর এক দেখে (Inventory → Multi-branch → Offline sync)।
- **Roles:** `Permissions::areas()` সাইডবারের ক্রমে (অনুমতির নাম, ডিফল্ট আর মডেলের মিল আগের মতো, আগে-পরে মিলিয়ে দেখা), `NOTES`, `VIEW_ONLY`; `Roles::pick/copyFrom/useDefaults`।
- **মাপা:** প্রতিটা অনুমতি একা দিয়ে সব পেজ খোলা হয়েছে; অনুমতি ছাড়া কোনো Add পেজ খোলেনি। Dashboard না দিলে বেশিরভাগ রোলে স্টাফ নিজের প্রোফাইলে নামত, এখন কাজের মেনুতে।
- **ছবি:** `AppServiceProvider` (isImportant), `ImageOptimizer`। টেস্ট `ImageUploadTest` (৫)। আগে আপলোড করা ছবি বদলানো হয়নি।
- **শাখার PC:** `D:\shop`-এ ২২টা সার্ভার থেকে ১টা; টাস্ক থামিয়ে আবার চালিয়েও ১টাই থাকে।
- **যাচাই:** পুরো টেস্ট স্যুট পাস (৬২৭ টেস্ট, ৮৩১০ assertion); দুটো পেজ মোবাইল আর ডেস্কটপে দেখা আর চালানো হয়েছে।

### 2026-12-27 — §১৪.ঠ ধাপ ৪: CRM, Budget, Loans, Fleet, Recruitment, Rentals (v1.52.0, ফেজ ৪, ১০, ১১, ১৪) ✅
- **CRM (১৫):** `Services/Crm`, `LeadResource`; কোটেশনের ফর্মে লিডের তথ্য। টেস্ট `CrmTest` (৬)।
- **Budget (১৬):** `Services/Budget`, `Pages/BudgetPage`। টেস্ট `BudgetsTest` (৪)।
- **Loans (১৭):** `Services/Loans`, `LoanResource`, `OwnerMoveResource`। টেস্ট `LoansTest` (৭)।
- **Fleet (১৮):** `Services/Fleet`, `FleetVehicleResource`। টেস্ট `FleetTest` (৪)।
- **Recruitment (১৯):** `Services/Recruitment`, `JobPostResource`, `JobApplicantResource`, `/jobs`। টেস্ট `RecruitmentTest` (৪)।
- **Rentals (২০):** `Services/Rentals`, `RentalResource`, `RentalItemResource`, `Pages/Rentals/RentalCalendar`। টেস্ট `RentalsTest` (৪)।
- **টেস্টে ধরা পড়ে ঠিক করা:** দেরি হওয়া জিনিস "Free now"-তে খালি দেখাত; এখন আজকের জন্য ব্যস্ত, আর হাতে না থাকলে অন্যকে দেয়া যায় না।
- **যাচাই:** পুরো টেস্ট স্যুট পাস (৬১৫টা টেস্ট, ৮০৮৩টা assertion, ১২০টা ক্লাস); নতুন সব পাতা মোবাইল আর ডেস্কটপে দেখা হয়েছে।
- **ডেভেলপার পরে বসাবেন:** plan.md §১৪.ঠ-এর শেষের তালিকা (Google অ্যাকাউন্ট, SMS, লাইসেন্স নম্বর, তালিকা)।

### 2026-12-27 — §১৪.ঠ ধাপ ৩: Pharmacy, Membership, EMI, SMS campaigns (v1.51.0, ফেজ ৭, ১১, ১৩) ✅
- **Pharmacy (৭, ৮):** `Services/Pharmacy/*`, `Pages/Pharmacy/*`, `PrescriptionResource`, `RefillResource`, `CompanyReturnResource`। টেস্ট `PharmacyTest` (৮)।
- **Membership (১৩):** `Services/Membership`, `MemberResource`, `MemberTierResource`। টেস্ট `MembershipTest` (৪)।
- **EMI (১৪):** `Services/Emi`, `EmiPlanResource`। টেস্ট `EmiTest` (৪)।
- **SMS campaigns (১১):** `Services/Campaigns`, `SmsCampaignResource`, `SmsOptOutResource`, `/stop/{code}`। টেস্ট `SmsCampaignTest` (৪)।
- **ধরা পড়া নিরাপত্তা সমস্যা, ঠিক করা:** Filament ব্রাউজার থেকে আসা ফাইলের পাথ যাচাই করে না; লগইন করা স্টাফ private আপলোডের ঘর দিয়ে অন্য private ফাইলের লিংক বানাতে পারত। এখন `Support/PrivateUploads` সব ঘরে পাহারা দেয় (টেস্ট `EmiTest`, `GarageTest`)।
- **দেখা গেছে, বদলানো হয়নি:** অ্যাডমিনের JPG/PNG আপলোড WebP হয় না (`configureUsing` Filament-এর `setUp()`-এর আগে চলে, তাই চাপা পড়ে)।
- **টেস্ট চালানোর নিয়ম:** `Storage::fake` ব্যবহার করা ক্লাসগুলো একই প্রসেসে চালাতে হবে; দুই প্রসেসে একই নকল ফোল্ডার মুছে যায়।
- **যাচাই:** পুরো টেস্ট স্যুট পাস (৫৮৬টা টেস্ট, ৭৬৭৯টা যাচাই); নতুন সব পাতা মোবাইল আর ডেস্কটপে দেখা হয়েছে।
- **বাকি:** ধাপ ৪ (CRM, Budgets, Loans, Fleet, Recruitment, Rentals)।

### 2026-12-27 — §১৪.ঠ ধাপ ২: Garage, Appointments, Contracts (v1.50.0, ফেজ ৪, ১০, ১১) ✅
- **Garage (৫, ৬, ১২):** `Services/Garage/*`, `GarageJobResource`, `VehicleResource`, `Pages/Garage/*`, রোল `mechanic`, পার্মিশন `garage` (release সহ), `garage_my_work`, `garage_setup`, `garage_report`। টেস্ট `GarageTest` (১১)।
- **Appointments (৯):** `Services/Appointments`, `BookingController`, `/book`। টেস্ট `AppointmentsTest` (৪)।
- **Contracts (১০):** `Services/Contracts`, `Sales/ServiceBill`, হিসাবের খাত `service_income`। টেস্ট `ContractsTest` (৪)।
- **ধরা পড়া সমস্যা:** `otp_codes.purpose` enum ছিল, নতুন কাজের কোড ঢুকত না (string করা হয়েছে); prefix ছাড়া throttle-এ পাতা দেখা আর ফর্ম পাঠানোর গোনা মিশে 429 আসত।
- **যাচাই:** পুরো টেস্ট স্যুট পুরো স্যুট ৫৬৬ টেস্ট: প্রথমবার ৫৬৪ পাস, ২টা ব্যর্থ (ব্যবসার ধরন); আসল ত্রুটি ছিল, "Shop only" বেছে ইনস্টল করলেও Garage চালু হয়ে যেত, `Modules::INDUSTRY` দিয়ে ঠিক, ওই দুটোও এখন পাস; মোবাইল আর ডেস্কটপে ১৮টা পাতা দেখা হয়েছে।
- **বাকি:** ধাপ ৩ (Pharmacy, SMS campaigns, Membership, EMI), ধাপ ৪।

### 2026-12-27 — §১৪.ঠ ধাপ ১: ব্যাচ-মেয়াদ, তাক, নিরাপত্তা, বাইরের ব্যাকআপ (v1.49.0, ফেজ ৯ আর ১১) ✅
- **ব্যাচ (৩):** `Inventory/Batches`, `batch_movements`; `StockService::consumeBatches` বাদ। টেস্ট `BatchTrackingTest` (৫)।
- **তাক (৪, মডিউল `locations`):** `Inventory/Locations`, `StockLocationResource`, `FindProduct`, `ProductShelfForm`, স্টিকার। টেস্ট `LocationsTest` (৪)।
- **নিরাপত্তা (১):** `Security/*`, `EnsureTwoFactor`, `TwoStepLogin`, `ActivityLogResource`, `app:2fa-reset`। টেস্ট `SecurityTest` (৫)।
- **ব্যাকআপ (২):** `Backup/OffsiteBackup`, `UploadBackup`, `backup:check`, `BackupSettings`। টেস্ট `OffsiteBackupTest` (৪, নকল Google)।
- **টেস্ট:** ৫৪৭টা টেস্ট পাস (৬৯১৭ যাচাই)। মোবাইল আর ডেস্কটপে চোখে দেখে যাচাই; QR কোড আলাদা প্রোগ্রাম দিয়ে পড়ে দেখা।
- **যাচাই হয়নি:** আসল Google অ্যাকাউন্টে ফাইল তোলা (অ্যাকাউন্ট নেই); যুক্ত করার পর "Back up now" চেপে একবার দেখতে হবে।

### 2026-12-27 — প্ল্যান: গ্যারেজ, ফার্মেসি + ১৩টা মডিউল (কোড বদলায়নি)
- plan.md §১৪.ঠ লেখা; মালিক অনুমোদন দিলে দল ক থেকে শুরু।

### 2026-12-27 — ব্যাকআপ চেক, smartpos365-এ cron (কোড বদলায়নি)
- ২৭ তারিখ ৩:০০-এর `backup:run` তিনটা cron-সাইটেই বাদ: v1.46.0 ডেপ্লয় ২:৫৬–৩:০১-এ চলছিল, maintenance mode-এ Laravel-এর শিডিউল চলে না। **নিয়ম: রাত ২:৪৫–৩:৪৫-এ ডেপ্লয় নয়।**
- erp: cron-এর মতো খালি environment-এ `backup:run` চালিয়ে দেখা, ঠিক আছে (CLI PHP wrapper কাজ করে)।
- smartpos365.click: `schedule:run` cron প্রতি মিনিটে বসানো; heartbeat চলছে, জমে থাকা ১টা কাজ শেষ, ব্যর্থ ০।

### 2026-12-27 — §১৪.ট দল ঙ: Social inbox, AI assistant, সিকিউরিটি আপডেট (v1.48.0, ফেজ ৫ আর ৭) ✅
- **Social inbox (`social_inbox`):** `Services/Social/*`, ৪টা job, `MetaWebhookController`, পাতা `SocialInboxPage`, `CreateOrder`-এ `?inbox=ID`।
- **AI assistant (`ai_assistant`):** `Services/Ai/*`, পাতা `AiAssistantPage`, `ProductWriter`, `SuggestsReply`।
- **মাইগ্রেশন:** `2026_12_31_100000`, `2026_12_31_110000` (৪টা নতুন টেবিল)।
- **লাইব্রেরি:** Laravel 12.78, Symfony 7.4.27, Guzzle 7.19.2; নতুন `anthropic-ai/sdk`। `composer.json`-এ `config.platform.php` = 8.2 বাঁধা (gopickbd.com PHP 8.2-তে চলে; না বাঁধলে composer PHP 8.3-এর প্যাকেজ টানে আর সাইট বন্ধ হয়)।
- **জানা সমস্যা:** `openspout` 4.28.5-এ একটা দুর্বলতা আছে (কারিগরি করা Excel ফাইলে মেমরি শেষ, GHSA-84qc-g7hh-cwgg); শুধু লগইন করা স্টাফের আপলোডে খাটে। ঠিক করা ভার্শন (4.33.1) PHP 8.3 চায়, তাই gopickbd.com PHP 8.3-তে নেয়ার পর আপডেট।
- **Graph API:** v21.0 → v25.0, এক জায়গায় (`Support/Meta`)।
- **টেস্ট:** নতুন `SocialInboxTest` (১৩), `AiAssistantTest` (৯)। পুরো স্যুট ৫২৯ টেস্ট, ৬৭০৫ assertion, সব পাস। মোবাইল আর ডেস্কটপে চোখে দেখে যাচাই।
- **যাচাই হয়নি:** আসল Meta app বা আসল Claude key দিয়ে চালানো (key নেই; সব টেস্ট নকল উত্তর দিয়ে)। key দেয়ার পর প্রথমবার মিলিয়ে দেখতে হবে।

### 2026-12-27 — §১৪.ট দল ঘ: শিফট রোস্টার, কমিশন, লেটে কাটা, বেতনের ইতিহাস, পে স্লিপ SMS (v1.47.0, ফেজ ১৪) ✅
- **রোস্টার:** `Hrm/Roster`, `Shift`, `ShiftRoster`, পাতা `ShiftRosterPage`, `ShiftResource`; `HrService` আর `Biometric` শিফট ধরে হিসাব করে, রাতের শিফটসহ।
- **কমিশন:** `Hrm/Commissions`, `CommissionRule`, পাতা `CommissionPage`; payroll-এ নিজে থেকে বসে।
- **লেটে কাটা, ইতিহাস, SMS:** `HrService::lateCutEvery()`, `SalaryChange`, `SendPayslipSms`।
- **মাইগ্রেশন:** `2026_12_30_100000` (৪টা নতুন টেবিল, `payslips`-এ ৪টা কলাম)।
- **টেস্ট:** নতুন `HrRosterCommissionTest` (১০)। পুরো স্যুট ৫০৭ টেস্ট, ৬৪১৭ assertion, সব পাস। মোবাইল আর ডেস্কটপে চোখে দেখে যাচাই।

### 2026-12-27 — §১৪.ট দল গ: Fixed assets, Bank reconciliation (v1.46.0, ফেজ ১০) ✅
- **Fixed assets (`fixed_assets`):** `Services/Accounting/FixedAssets`, `FixedAssetResource`, `AssetRegisterController`, `assets:depreciate`; `PartyLedger` আর `payableAging()`-এ বাকিতে কেনা সম্পদ।
- **Bank reconciliation (`bank_recon`):** `Services/Accounting/BankReconciliation`, পাতা `BankReconciliation`, `Support/SheetReader`।
- **হিসাব:** ৭টা নতুন সিস্টেম হিসাব (`ChartOfAccounts::DEFAULTS`)। **মাইগ্রেশন:** `2026_12_29_100000`, `_110000` (৬টা নতুন টেবিল, পুরনো টেবিল অক্ষত)।
- **টেস্ট:** নতুন `FixedAssetTest` (৬), `BankReconciliationTest` (৬)। পুরো স্যুট: ৪৯৭ টেস্ট, ৬৩১২ assertion, সব পাস। মোবাইল আর ডেস্কটপে চোখে দেখে যাচাই।

### 2026-12-27 — §১৪.ট দল খ: Quotations, Feedback, Purchase orders, Repair (v1.45.0, ফেজ ৪/১১) ✅
- **Quotations (`quotations`):** `Services/Quotation/Quotations`, `QuotationResource`, `/q/{token}`; CreateSale/CreateOrder-এ `?quotation=`।
- **Feedback (`feedback`):** `Services/Feedback/Feedback`, `feedback:send`, `/r/{token}`, `FeedbackResource`।
- **Purchase orders (`purchase_orders`):** `Services/Inventory/PurchaseOrders`, `PurchaseOrderResource`, পাতা `ReorderSuggestions`, `/po/{token}`।
- **Repair (`repairs`):** `Services/Repair/Repairs`, `RepairJobResource`, `/job/{token}`, `/repair`; `AutoPoster`-এ Repair income আর `advance` পদ্ধতি; দৈনিক রিপোর্টের ক্যাশ ইন-এ অগ্রিম নেয়ার দিনে।
- **মাইগ্রেশন:** `2026_12_28_100000` থেকে `_130000` (৯টা নতুন টেবিল, পুরনো টেবিল অক্ষত)।
- **টেস্ট:** নতুন `QuotationTest` (৪), `FeedbackTest` (২), `PurchaseOrderTest` (৪), `RepairTest` (৩)। পুরো স্যুট ৪৮৫টা (৬১১৫ assertion) পাস। নতুন পাতাগুলো অস্থায়ী ডাটাবেজে মোবাইল (৩৯০px) আর ডেস্কটপে খুলে দেখা; মোবাইলের খুঁত ঠিক করা।

### 2026-12-27 — §১৪.ট দল ক: Affiliate, Offers, মালিকের দৈনিক রিপোর্ট + হাজিরার পাঞ্চ (v1.44.0, ফেজ ৯/১৩/১৪) ✅
- **Affiliate (`affiliate`):** মাইগ্রেশন `2026_12_27_100000_create_affiliate_tables`; `Services/Affiliate/Affiliates`; `AffiliateResource`, `AffiliatePayoutResource`; `/api/aff/click`, `/api/me/affiliate*`; স্টোরে `account/affiliate`; `affiliate:release`।
- **Offers (`offers`):** মাইগ্রেশন `2026_12_27_110000_create_offers`; `Services/Marketing/Offers`; `PriceCalculator::quote(offers:)`; `OfferResource`; হোমে Flash sale, `Countdown`; কার্ট/চেকআউট/প্রোডাক্ট পাতা।
- **মালিকের রিপোর্ট (`owner_report`):** `Services/Report/OwnerReport`, job `SendOwnerReport`, `owner-report:send`; Settings → General-এ সেকশন আর Send test now।
- **হাজিরা (মালিকের নিয়ম):** প্রথম পাঞ্চ In, শেষ পাঞ্চ Out আগে থেকেই ছিল; যোগ হলো মাঝের পাঞ্চ দেখানো, Out of office (`Biometric::awayMinutes`, ২ মিনিটের ভেতরের ডাবল পাঞ্চ একটা, বিজোড় হলে "odd punches"), আর আজ অফিস শেষের আগে Early out নয় (`HrService::earlyMinutes($out, $date)`)।
- **টেস্ট:** নতুন `AffiliateTest` (৩), `OffersTest` (৩), `OwnerReportTest` (৩), `BiometricAttendanceTest` +১। টেস্ট এখন আলাদা অস্থায়ী MariaDB-তে (port 3399, fsync বন্ধ) — ডাটাবেজ তৈরি ২০ মিনিট → ১ মিনিটের কম। পুরো স্যুট ৪৭২টা চালানো: ৪টা ফেল ঠিক করে আবার চালিয়ে পাস।

### 2026-12-26 — §১৪.ট-এর প্ল্যান লেখা (কোড শুরুর আগে)
- মালিক ১৪টা সাজেশনের সবগুলো ধাপে ধাপে করতে বললেন। plan.md v7.53 §১৪.ট-এ ক্রম, ফেজ, মডিউল key, প্রতিটার ডিফল্ট নিয়ম আর ডেপ্লয়ের দল (ক–ঙ) লেখা হলো।

### 2026-12-26 — erp সার্ভারে cron-এর কমান্ড চলছিল না (সার্ভার ফিক্স, কোড বদল নেই) ✅
- সমস্যা: হাজিরা মেশিন বারবার Offline, "Read now" চাপলে তবেই Online। কারণ: erp-এর CLI PHP wrapper extension দিত `-d` ফ্ল্যাগে; `schedule:run` যে কমান্ড আলাদা প্রসেসে চালায় (queue:work, biometric:pull, backup:run), সেগুলো খালি PHP পেত → `mb_split` নেই → ক্র্যাশ। `Schedule::call` (heartbeat) চলত বলে বোঝা যায়নি।
- ফিক্স: extension এখন সার্ভারের ini ফাইলে, wrapper শুধু `PHP_INI_SCAN_DIR` সেট করে (child প্রসেসও পায়)। যাচাই: ৫ মিনিটের অটো-রিড নিজে চলেছে, queue খালি, failed 0। বাকি ৩ সাইটে wrapper নেই, প্রভাব নেই।

### 2026-12-26 — ছবি না থাকলে দোকানের লোগো (v1.43.1, ফেজ ১৪) ✅
- `Brand::placeholder()` = Main logo (wide) → ছোট লোগো → `public/images/placeholder.svg` (নিরপেক্ষ)। `Ui::thumb`, প্রোডাক্ট তালিকা/কার্ড/সামারি, ড্যাশবোর্ড, অর্ডার quick view/view, স্টাফ প্রোফাইল, MetaInjector — সব `asset('images/logo-round.png')` বদলানো। এমন ছবিতে `data-ph` → CSS `object-fit: contain` (লোগো কাটে না)।
- টেস্ট: WhiteLabelTest-এ `test_missing_image_shows_main_logo_not_a_fixed_file`।

### 2026-12-26 — বেতন/পে স্লিপ/স্টাফ প্রোফাইল/Tasks + মেনুর লোগো (v1.43.0, ফেজ ১৪) ✅
- **মালিক:** স্যালারি শিট, পে স্লিপ, স্টাফকে বেতন দেয়া, প্রোফাইলে পে স্লিপ/ছুটি/হাজিরা/কাজের স্ট্যাটাস-ইতিহাস; প্ল্যান দেখিয়ে "মূল প্ল্যানের সবগুলো করো, বোনাস আর ওভারটাইমও যোগ করো"। মাঝে: Main logo (wide) থাকলে মেনুতে শুধু লোগো, না থাকলে শুধু নাম।
- মাইগ্রেশন `2026_12_26_100000_create_salary_payments_and_staff_tasks`: payslips.`paid_amount`/`paid_at`/`bonus_note`; নতুন `salary_payments`, `staff_tasks`, `staff_task_events`; আগের Paid মাসের স্লিপে paid_amount = net + পেমেন্ট সারি (ledger-এ নতুন এন্ট্রি নয়)।
- `PayrollService::payOne/pay/festivalBonus/summary/settle` (প্রতি পেমেন্টে ledger `salary.paid`: Salaries payable Dr, cash/bank Cr); `HrService::overtimeAuto/overtimeMin/overtimeMinutes/overtimeHours`; `TaskService` (create/update/setStatus/comment, ডাটাবেস নোটিফিকেশন)।
- UI: `EmployeeResource` → `ViewEmployee` (ট্যাব), `ViewPayrollRun` (Pay/Festival bonus/Print-Excel), `SalarySheetController` (`admin.salary-sheet`, A4/xlsx/csv), `StaffTaskResource` (Manage + View), My HR-এ My tasks, পে স্লিপ প্রিন্টে পেমেন্ট। এরিয়া `tasks`। `filament/brand.blade.php` — wide লোগো অথবা নাম।
- টেস্ট `HrSalaryTasksTest` (৬), `AdminBrandNameTest` (+১)।

### 2026-12-24 — Abandoned Carts: কাকে SMS গেছে (v1.42.1, ফেজ ১৫) ✅
- **মালিক:** মেসেজ পাঠানোর পরও New-এ সব দেখায়, কাকে পাঠানো হয়েছে বোঝা যায় না — আলাদা ফিল্টার। লাইভ gopickbd দেখে: ৪৯ SMS-এর ৪০টা গিয়ে Contacted-এ, ৯টা GreenWeb/BulkSMSBD-এ balance না থাকায় ব্যর্থ; আর কাস্টমার আবার এলে `LandingController::incomplete` নতুন New কার্ট বানায় (আগের SMS সেখানে দেখাত না)।
- `IncompleteOrder::scopeWithSmsInfo` / `scopeSmsState` — `notification_logs` (template `abandoned_cart`, sms) থেকে **ফোন ধরে** sent/failed/none; মাইগ্রেশন নেই (phone আগে থেকেই index)। তালিকায় Status-এর নিচে পিল, ফিল্টার `sms`, কার্ড `not_messaged`। `SendCartSms::warnFailed` — বেলে নোটিফিকেশন, Cache::add দিয়ে ১০ মিনিটে একবার।
- টেস্ট `AbandonedCartSmsTest` (+২)।

### 2026-12-24 — আঙুলের ছাপের হাজিরা মেশিন (v1.42.0, ফেজ ১৪) ✅
- **মালিক:** ZKTeco K40 (SN PAS4262600065) থেকে স্টাফের হাজিরা অটো; সব সাইটে মডিউল হিসেবে, Developer চালু করবে; port forward দিয়ে; In/Out, Late in, Early out। প্ল্যান দেখিয়ে অনুমোদনের পর কাজ।
- **মডিউল `biometric`** (`Modules::ALL`, NEEDS hrm, Customers & team সেকশন), এরিয়া `attendance_devices`। মাইগ্রেশন `create_attendance_devices`।
- **ADMS push:** `routes/iclock.php` (middleware ছাড়া, `then`), `IclockController` — হ্যান্ডশেক অপশন, ATTLOG POST, getrequest/devicecmd = OK; অচেনা SN cache-এ (অ্যাডমিনে দেখায়), বন্ধ মেশিন উপেক্ষা, মডিউল বন্ধ 404। SPA catch-all থেকে `iclock/` বাদ, `.htaccess`-এর https redirect থেকে বাদ।
- **সার্ভার pull:** `ZkClient` (ZK TCP: CONNECT/AUTH Comm Key, OPTIONS ~SerialNumber, GET_FREE_SIZES, PREPARE/READ_BUFFER, 40/16/8-বাইট রেকর্ড) — commkey/checksum pyzk-এর সাথে মেলানো; সিরিয়াল না মিললে error। `biometric:pull` ৫ মিনিট → `PullAttendanceDevice` (unique, ব্যর্থতা `last_error`-এ)। সার্ভার থেকে বাইরের 4370 খোলা যাচাই।
- **হিসাব:** `Biometric::store/rebuildDay/link` — প্রথম = In, শেষ = Out, Late = `HrService::lateMinutes`; manual/leave/holiday অপরিবর্তিত; Employee saved → link।
- **Late in / Early out:** `HrService::officeEnd/lateGrace/earlyGrace/lateMinutes/earlyMinutes`; GeneralSettings HR-এ নতুন ঘর; হাজিরা শিট, কর্মীর মাস, MIS Staff attendance।
- টেস্ট `BiometricAttendanceTest` (নকল ZK মেশিন socket দিয়ে)।

### 2026-12-24 — অনলাইন স্টোর বন্ধ থাকলে মেনুতে অনলাইনের অংশ নেই (v1.41.3, ফেজ ১৫) ✅
- **মালিক (erp.trnetbd.com):** "off rakhar por o" মেনুতে অনলাইন স্টোর দেখায়। `AdminNavigation`: "Online orders" গ্রুপের Orders লাইন `SalesChannels::online()` ছাড়া লুকানো (বাকি লাইন আগে থেকেই মডিউল ধরে লুকানো → পুরো গ্রুপ নেই)। `OrderResource` খোলা থাকে (সব বিক্রি `orders`-এ; POS/রিটার্ন/ওয়ারেন্টির লিংক)। `visit-website` hook আর অ্যাডমিন/ভেন্ডরের প্রোফাইল মেনুর Visit website অনলাইন বন্ধ থাকলে নেই। মোবাইল ট্যাব Orders → Sales; ড্যাশবোর্ড Recent Sales → Sales।
- টেস্ট `DisabledModulesHiddenTest` বাড়ানো; সংশ্লিষ্ট ১৯টা টেস্ট OK।

### 2026-12-24 — অনলাইন স্টোর বন্ধ = অ্যাডমিন লগইন, erp-এ intl (v1.41.2, ফেজ ১৫) ✅
- **মালিক:** ল্যান্ডিং পেজ বা অনলাইন স্টোর চালু না থাকলে ওয়েবসাইট দেখাবে না, সোজা অ্যাডমিন লগইনে যাবে। `SpaController`: `storefront` বন্ধ → `redirect('/admin/login')` (ল্যান্ডিং পেজ স্টোর ছাড়া চলে না, তাই একটাই শর্ত)। `shopInfo()` আর `storefront/shop-info.blade.php` মোছা; General settings থেকে `opening_hours`, `map_url` বাদ (শুধু ওই পাতায় ছিল)। টেস্ট `BusinessModesTest` আপডেট।
- **erp সার্ভার (root, মালিকের দেয়া):** `ea-php83-php-intl` ইনস্টল (সাথে ea-php83 8.3.36 → 8.3.38), PHP-FPM রিস্টার্ট। সার্ভারে আরো ~৭০টা সাইট (gopickbd, nokshirong, smartpos365-সহ) — সব চেক: ৬২টা 200; যেগুলো খোলে না (metstarlimited.com 503, soft.apkhaat.com 500, vat.smartpos365.click 503) লগ অনুযায়ী ইনস্টলের আগে থেকেই এমন, সবই ea-php82-এ (বদলানো হয়নি); বাকিগুলো DNS/Cloudflare (000/522) বা API-র মূল পাতা (404)।

### 2026-12-24 — বন্ধ মডিউল মেনুতে, নতুন সাইট erp.trnetbd.com (v1.41.1, ফেজ ১৫) ✅
- **সমস্যা (মালিক, erp.trnetbd.com):** Developer মডিউল বন্ধ রাখলেও কিছু মেনু দেখায়। কারণ: `Permissions::areas()`-এ প্রতিটা এরিয়ার মডিউল লেখা ছিল, কিন্তু `allows()` তা দেখত না, আর `Gate::before` Super Admin-কে আগেই ছেড়ে দিত — তাই যে পেজের নিজস্ব মডিউল-চেক নেই (যেমন `OrderCancellationResource`) সেটা Super Admin-এর মেনুতে থাকত।
- **ফিক্স:** `Permissions::moduleOf()`; `allows()` আর `Gate::before`-এ (Super Admin-এর ছাড়ের আগে) এরিয়ার মডিউল বন্ধ = false। টেস্ট `DisabledModulesHiddenTest`।
- **erp.trnetbd.com (মালিকের নির্দেশ):** নতুন cPanel অ্যাকাউন্ট (CloudLinux, Cloudflare-এর পেছনে)। কোড `~/erp`, ডকুমেন্ট রুট `public_html/erp/backend/public` → symlink `~/erp/backend/public` (এই শেল থেকে রুট বদলানো যায় না); `public_html/erp/.htaccess` মূল ডোমেইন দিয়ে খোলা আটকায়; PHP handler `public_html/erp/backend/.htaccess`-এ (আপডেটে মুছে না)। ওয়েব: ea-php83 FPM (**`intl` নেই** — WHM/EasyApache-এ `ea-php83-php-intl` লাগবে, নইলে টেবিলের পেজে 500); CLI/cron: `~/bin/php83` (alt-php83 + extension)। zip খোলার পর permission 755/644 করতে হয় (666 থাকলে 500)। Developer + Platform owner আর Admin মালিকের দেয়া ইমেইলে; দোকানের নাম "TR Net BD", ডেমো ডেটা নেই। তথ্য `deploy/trnetbd.local.md`-এ (gitignored)।

### 2026-12-24 — Android অ্যাপ (TWA), কাস্টমার + স্টাফ (v1.41.0, ফেজ ১৫) ✅
- **কী:** ওয়েবসাইট থেকে Android অ্যাপ (Trusted Web Activity)। কাস্টমার অ্যাপ দোকান খোলে, স্টাফ অ্যাপ `/admin`। নাম/রং/আইকন সাইটের `/manifest.webmanifest` থেকে (Customer app মডিউল লাগে)।
- **ফাইল:** `app/Support/AndroidApp.php` (প্যাকেজ/ফিঙ্গারপ্রিন্ট যাচাই, statements), `PwaController@assetLinks` + রুট `/.well-known/assetlinks.json` (সেট না থাকলে 404), `IntegrationSettings` → "Android app" সেকশন, `deploy/android/make-apk.mjs` + `README.md` + `.gitignore` (key/APK রিপোতে নয়), `tests/Feature/AndroidAppLinksTest.php`।
- **এই PC-তে টুল:** `C:\Users\IT\android-tools` (JDK 17, Android SDK — `tools` junction → `cmdline-tools\latest`, build-tools 36.1.0), `~/.bubblewrap/config.json`, `npm i -g @bubblewrap/cli`। Claude-এর শেলে `NoDefaultCurrentDirectoryInExePath=1` থাকে, তাই script প্রজেক্ট ফোল্ডার আর JDK bin PATH-এ দেয়।
- **smartpos365:** সাইনিং key `C:\Users\IT\android-keys\smartpos365.jks` (পাসওয়ার্ড পাশের `.local.txt`-এ — রিপোতে নয়, ব্যাকআপ লাগবে); প্যাকেজ `click.smartpos365.shop` আর `click.smartpos365.staff`; APK/AAB `C:\Users\IT\android-apps\smartpos365\`।
- **বাকি:** Play Store (মালিক এখনো বলেননি); অন্য দোকানের অ্যাপ চাইলে একই script।

### 2026-12-24 — পুরো সফটওয়্যারের অডিট, প্রথম দফার ফিক্স (v1.40.0, ফেজ ১৫) ✅
- **মালিক:** "পুরো সফটওয়্যার চেক করেন … বাগ, ইরোর, লুপ হোল, ডাটাবেজ … ফিক্সড করে ফেলবেন। যত এজেন্ট আর স্কিল আছে সব কাজে লাগান"; পরে "৫ টা এজেন্ট দিয়ে কাজ করেন", শেষে "এজেন্ট সব বন্ধ করেন … একটা একটা করে করেন"।
- **অডিট (read-only এজেন্ট):** Security, অ্যাডমিন অনুমতি, হিসাব/রিপোর্ট, ডাটাবেস, পারফরম্যান্স, React স্টোরফ্রন্ট — শেষ। লাইভ লগ: ৩ সাইটে failed job 0, error প্রায় নেই; smartpos365-এ PHP `intl` extension নেই (মালিককে cPanel-এ চালু করতে বলা)। বাকি ৭টা অডিট (অর্ডার, POS, wallet/coupon, ল্যান্ডিং, ইনভেন্টরি, HRM/রোল, multi-vendor) token সীমায় থেমেছে — পরের দফায়।
- **ফিক্স (এজেন্ট worktree-তে, পরে লিড নিজে রিভিউ, মিলিয়ে টেস্ট):** branch `security-logic-fixes`, `accounting-report-fixes`, `admin-authz-fixes`, `storefront-audit-fixes` → main। বিস্তারিত CHANGELOG 1.40.0। নতুন মাইগ্রেশন `2026_12_23_140000_add_wallet_customer_id_to_orders`। নতুন টেস্ট `SecurityLogicFixesTest`, `AccountingReportFixesTest`, `AdminAuthzFixesTest`।
- **এই দফায় যায়নি (টেস্ট-ছাড়া branch-এ রাখা):** `db-improvements` (index, prune, FK restrict, অর্ডার এডিটে সংযোগ), `perf-fixes` (স্টোরফ্রন্ট cache, N+1, ছবির thumbnail) — মালিক এজেন্ট থামানোর পর অসম্পূর্ণ।
- **শিক্ষা:** একসাথে ৬টা টেস্ট DB-তে migrate করলে লোকাল MariaDB আটকে যায় (information_schema query ১১+ মিনিট) — একসাথে সর্বোচ্চ ২টা টেস্ট রান।

### 2026-12-23 — Modules পেজের নতুন ডিজাইন (v1.39.6, ফেজ ১৫) ✅
- **মালিক:** (gopickbd-এর Modules পেজের স্ক্রিনশট) "Design thik nai ভালো করে চেক করে ডীজাইন ঠিক করেন"।
- **কী ছিল:** ৩০টা মডিউল একটা সেকশনে দুই কলামে, লম্বা লেখা আর অসমান ফাঁক, কোনটা চালু বোঝা কঠিন। মালিকের স্ক্রিনশটে শেষ সারি দুবার আর সাইডবার মাঝপথে শেষ — ওটা পুরো-পেজ স্ক্রিনশট জোড়া লাগানোর দাগ (লোকালে একই পেজে নেই)।
- **কী করা হলো:** `ModuleSettings::GROUPS` — ৫টা ভাগ (Sales channels, Orders & delivery, Stock & purchasing, Money & accounts, Customers & team), তালিকায় না থাকা নতুন মডিউল "Other"-এ; প্রতিটা Toggle একটা `nr-mod-card` Group-এ; Coming modules collapsed। CSS `admin-theme.css` (চালু = primary বর্ডার/পটভূমি, `:has([role=switch][aria-checked=true])`)। লজিক/সেভ অপরিবর্তিত।
- **টেস্ট:** নতুন `ModulesPageLayoutTest` (প্রতিটা তৈরি মডিউল ঠিক একটা ভাগে, পেজে ভাগ আর কার্ড); BusinessModesTest, DeveloperSubscriptionTest, WhiteLabelTest।

### 2026-12-23 — gopickbd লগইন OTP: ছোট ইংরেজি SMS (শুধু লাইভ সেটিং, ফেজ ১৫) ✅
- **সমস্যা:** OTP-র SMS ফোনে আসে না। `otp_codes`-এ কোড আছে, GreenWeb `SENT` দিয়েছে — মানে কোড/গেটওয়ে ঠিক, ডেলিভারি অপারেটর পর্যায়ে আটকেছে। টেমপ্লেট ছিল ~১৩০ অক্ষরের বাংলা (৩ ভাগের unicode SMS)।
- **ফিক্স:** লাইভ gopickbd `message_templates` id 22 (`otp`/sms/en) = `GoPick BD code: {code}. Valid for {minutes} minutes. Do not share it.` (৬১ অক্ষর, GSM, ১টা SMS)। আগে `backup:run` (db-2026-12-23_145125, 819 KB), পরে cache flush। কোডে কোনো বদল নেই।
- **ফলাফল:** মালিক নিজের নম্বরে টেস্ট করলেন — OTP এসেছে, লগইন কাজ করছে (2026-12-23)।

### 2026-12-23 — Landing Pages → Products ড্রপডাউনে (v1.39.5, ফেজ ১৫) ✅
- **মালিক:** "Landing Pages টা প্রোডাক্টস এর ড্রপ ডাউন এর মধ্যে ঢুকিয়ে দেন — Products, Categories, Brands, Landing Pages"।
- `AdminNavigation`: আলাদা লাইন বাদ, Products গ্রুপের শেষে। `LandingPagesMenuTest` সেই ক্রম যাচাই করে (পাস)। ম্যানুয়ালের পথ "Products → Landing Pages"।

### 2026-12-23 — Landing Pages মেনুতে আলাদা লাইনে (v1.39.4, ফেজ ১৫) ✅
- **কেন:** মালিক (gopickbd-এর Modules পেজের স্ক্রিনশটসহ) — "যেগুলা পার্মিশন দেয়া আছে অইগুলা একটিভ হয়নাই", "ল্যান্ডিং পেজ ইনাবল করা আছে তাও দেখা যায় না", "সব গুলো সাইট এই চেক করেন দিয়ে ফিক্সড করেন"। প্রশ্নের উত্তরে: সমস্যা = মেনু/পেজ দেখা যায় না।
- **যাচাই:** gopickbd-এর `platform.modules` আর পেজ মিলে যায় (সেভ ঠিক)। তিন সাইটে সার্ভারে Filament-এর মেনু বানিয়ে দেখা হলো — Landing Pages ছিল, কিন্তু বন্ধ (collapsed) Marketing গ্রুপের ভেতরে; সব admin-এর `canViewAny` ঠিক। লোকাল ডেমোতে gopickbd-এর মডিউল বসিয়ে পুরো মেনু — সব চালু মডিউলের পেজ আছে, খোলে (200)।
- **ঠিক করা:** `AdminNavigation` — Landing Pages নিজের লাইনে (রকেট আইকন) Online orders-এর নিচে; Marketing থেকে বাদ। মডিউল বন্ধ করলে লুকায় (লোকালে যাচাই)।
- টেস্ট: নতুন `LandingPagesMenuTest`; মেনু/ল্যান্ডিং সংশ্লিষ্ট ৪২টা পাস। ম্যানুয়ালে পথ "বাঁ মেনুতে Landing Pages"।
- **লাইভ:** gopickbd.com, nokshirong.com, smartpos365.click — আগে DB ব্যাকআপ, 1.39.4; সার্ভারে মেনু বানিয়ে দেখা: Dashboard → Online orders (→ Shop sales) → **Landing Pages**; ফেল হওয়া job ০। শাখার PC 1.39.4 + সিংক। সার্ভারের zip মোছা।

### 2026-12-23 — অ্যাডমিন মেনুর নাম সেটিং থেকে, সবসময় এক লাইনে (v1.39.3, ফেজ ১৫) ✅
- **কেন:** মালিক (সাইডবারের স্ক্রিনশটসহ) — "এইটা ফিক্সড থাকবে না, চাইলে কোম্পানী নাম বা কাস্টম নাম ব্যবহার করা যাবে"; "ডিফল্ট ভাবে কোম্পানী নাম রাখেন"; "খেয়াল রাখবেন লিখা টা যেনো এক লাইনে হয়। বড় হলে অটো ফন্ট সাইজ কমানো যাবে"। (2026-12-22-এ মালিকের কথায় কোডে "Smart POS 365" বসানো হয়েছিল, v1.37.1।)
- `App\Support\Brand::adminName()` + key `brand.admin_name_mode` / `brand.admin_name`। **Settings → General → Logo & icon:** "Name next to the logo in the admin menu" — Company name (এখনকার নামসহ দেখায়) / Custom name (২৪ অক্ষর, তখনই দরকারি)। কোম্পানির নামে ফিরলে কাস্টম লেখা থেকে যায়।
- `filament/brand.blade.php`: অ্যাডমিন সাইডবার + লগইন পেজে `adminName()`, বিক্রেতার প্যানেলে আগের মতো দোকানের নাম + Seller Panel। নামের পাশে ছোট inline স্ক্রিপ্ট: জায়গা না হলে ফন্ট ০.৫px করে কমায় (11px পর্যন্ত), ResizeObserver দিয়ে সাইডবার ছোট/বড়, মোবাইলের মেনু, জানালার মাপ বদলালে আবার মাপে; `wire:ignore` (লগইন ফর্ম জমা দিলে ছোট-করা ফন্ট মোছে না); ১৬ অক্ষরের বেশি হলে `title`। CSS: হেডারের বক্সগুলো সাইডবারের মাপে আটকানো (`min-width:0`), নাম `nowrap` + `…`, `line-height:1.3` (নিচের অংশ কাটে না)।
- ব্রাউজারে মাপা (লোকাল ডেমো, ডেস্কটপ 1366 + মোবাইল 390): ডিফল্ট "Your Shop" আর "Smart POS 365" ১৯.২px-এ এক লাইনে; ২৪ অক্ষরের নাম ডেস্কটপে ১১.২px, মোবাইলের মেনুতে ১৮.৭px — পুরোটা এক লাইনে; ৩০ অক্ষর ডেস্কটপে ১১px-এও ধরে না (তাই কাস্টম নাম ২৪ অক্ষর)। মেনু ছোট করে আবার খুললে আবার মাপে। পরে লোকাল সেটিং আবার কোম্পানির নামে।
- টেস্ট: নতুন `AdminBrandNameTest` ৩টা (ডিফল্ট কোম্পানির নাম সাইডবার + লগইনে, সেটিং থেকে কাস্টম আর ফেরত, খালি কাস্টম → কোম্পানির নাম, বড় নামের `title`, বিক্রেতার প্যানেল); `AdminV3Test`-এ "Smart POS 365"-এর বদলে `nr-brand-name`। মোট ৮৩টা টেস্ট পাস: অ্যাডমিন/সেটিং/বিক্রেতা সংশ্লিষ্ট ৩৬টা + /admin বা লগইন পেজ খোলে এমন আরও ১০টা ক্লাসের ৪৭টা (২৪ অক্ষরের সীমার পরে `AdminBrandNameTest` আবার পাস)।
- ম্যানুয়াল: শুরুর সেটিং তালিকা আর রেফারেন্সের General সারিতে "অ্যাডমিন মেনুর নাম" (PDF + Word আবার বানানো, ১০৯ পাতা)।
- **লাইভ:** gopickbd.com, nokshirong.com, smartpos365.click — আগে DB ব্যাকআপ, 1.39.3 চলছে, মাইগ্রেশন বাকি নেই, গত ঘণ্টায় ফেল হওয়া job ০। কোনো সাইটে কাস্টম নাম বসানো হয়নি — সাইডবার/লগইনে কোম্পানির নাম: GoPick BD, Bismillah Store, Tech Showroom; তিনটা লগইন পেজেই (ডেস্কটপ + মোবাইল) ১৯.২px-এ এক লাইনে, নতুন CSS আর স্ক্রিপ্ট লোড হয়। লোকাল সাইডবারে একই নামগুলো: Bismillah Store আর GoPick BD ১৯.২px, Tech Showroom ১৮.৭px। শাখার PC (D:\shop) 1.39.3 + সিংক, নাম Bismillah Store। সার্ভারের zip মোছা।

### 2026-12-23 — ল্যান্ডিং পেজের ছোট লিংক (v1.39.2, ফেজ ১৫) ✅
- 1.39.1 লাইভে দিয়ে gopickbd-এর খোলা ১৪২টা কার্টে ডিফল্ট লেখা বসিয়ে গোনা হলো (কিছু পাঠানো হয়নি): ১৩৬টা ১টা SMS, ৬টা ২টা — একটা ল্যান্ডিং পেজের slug ১১২ অক্ষর (লিংক ১৩৭)। সমাধান: `/l/{id}` → `/lp/{slug}` (`SpaController@shortLanding`), `smsVars()`-এ ল্যান্ডিং কার্টের লিংক এটা। টেস্ট: `AbandonedCartSmsTest` ৬টা পাস (রিডাইরেক্টসহ)।
- **লাইভ (1.39.1 + 1.39.2):** gopickbd.com, nokshirong.com, smartpos365.click — প্রতিবার আগে DB ব্যাকআপ, মাইগ্রেশন `abandoned_cart_sms_template` চলেছে, টেমপ্লেট ৩ সাইটেই আছে, `/p/{id}` আর `/l/{id}` রিডাইরেক্ট ঠিক, গত ঘণ্টায় ফেল হওয়া job ০; শাখার PC 1.39.2 + সিংক। কোনো আসল SMS পাঠিয়ে টেস্ট করা হয়নি। SMS গেটওয়ে শুধু gopickbd-এ সেট আছে — nokshirong আর smartpos365-এ Send SMS চাপলে "SMS is not set up" দেখাবে।

### 2026-12-23 — Abandoned Carts থেকে SMS (v1.39.1, ফেজ ১৫) ✅
- **কেন:** মালিক — Abandoned Carts-এ শুধু WhatsApp ছিল; যারা অর্ডার করেনি তাদের একজন করে আর বাছাই করে একসাথে SMS।
- **কোড:** `IncompleteOrderResource` — সারির অ্যাকশন `sms` (Converted-এ লুকানো) + বাল্ক অ্যাকশন `sendSms`; `smsTargets()` (Converted, ডেমো — এক কোয়েরিতে — আর একই নম্বর বাদ), `smsForm()` (টেমপ্লেট থেকে লেখা, live প্রিভিউ, অক্ষর/SMS সংখ্যা), `sendSms()` (গেটওয়ে না থাকলে থামে, প্রতিজনের জন্য আলাদা job)। নতুন job `SendCartSms`; `IncompleteOrder::smsVars()`; `SmsManager::ready/parts/plain/isPlain`; `MessageTemplate` — `abandoned_cart` (STAFF), `CART_VARIABLES`, `abandonedCartText()`; Message templates-এ এর ভেরিয়েবল আর ব্যাখ্যা; ছোট লিংক রাউট `/p/{id}`।
- **মাইগ্রেশন** `2026_12_23_120000_abandoned_cart_sms_template` (শুধু ডেটা), seeder-এও একই টেমপ্লেট।
- **ম্যানুয়াল:** ৫.৬ Abandoned Carts-এ SMS (একজন/একসাথে, ভেরিয়েবল, Contacted), ১৬.৩-এ টেমপ্লেটের নাম।
- **পাওয়া গেল:** এই লেআউটে (`nr-list`) টেবিলের হেডার CSS-এ লুকানো (`.nr-ol .fi-ta-header-ctn`), তাই Filament-এর "Bulk actions" বাটন কখনো দেখা যেত না — আগের Ignore/Delete বাল্কও এখানে হাতে পাওয়া যেত না। লেআউটে ঐচ্ছিক `nrBulk()` মেনু যোগ (Orders-এর মতো), শুধু Abandoned Carts-এ চালু। অন্য nr-list পেজে বাল্ক অ্যাকশন থাকলে সেগুলোও লুকানো — দরকার হলে একই `nrBulk()` দিয়ে খোলা যায়।
- **ব্রাউজারে দেখা (লোকাল ডেমো):** ডেস্কটপ + মোবাইল — খামের আইকন প্রতিটা সারিতে, একজনের ফর্ম, Bulk Action মেনু (মোবাইলে কেটে যাচ্ছিল → ঠিক), বাল্ক ফর্ম; ডেমো কার্টে "Demo data — no SMS will be sent" আর প্রিভিউ।
- **টেস্ট:** নতুন `AbandonedCartSmsTest` ৬টা (গেটওয়ে `Http::fake` দিয়ে একজনকে, বাল্কে Converted/একই নম্বর/ডেমো বাদ, job-এ Converted/ডেমো বাদ, ইংরেজি লেখা + ছোট লিংক + SMS গোনা, গেটওয়ে না থাকলে থামা, টেমপ্লেট) + সংশ্লিষ্ট ৭টা ক্লাস (Incomplete orders, নোটিফিকেশন, অর্ডার পাতা, ম্যানুয়াল অর্ডার, মার্কেটিং…) — সব পাস।

### 2026-12-23 — শুধু ইংরেজি + স্টক মুভমেন্ট রিপোর্ট (v1.39.0, ফেজ ১৫) ✅
- **ফ্রন্টএন্ড:** `i18n` শুধু `en` (`bn.json` মুছে ফেলা), `useLang()` সবসময় `en`, TopBar-এর ভাষার সুইচ বাদ, `/bn/*` → প্রিফিক্স ছাড়া পাথে `Navigate replace`, বাংলা সংখ্যায় দেখানো বাদ (ফোনে বাংলা সংখ্যা টাইপ করলে এখনো বোঝে)।
- **ব্যাকএন্ড:** `SetLocale` শুধু `en`; `SpaController` `/bn`, `/en` প্রিফিক্স 301; `MetaInjector`/`SeoSnapshot`/`SeoController`/`IndexNow` থেকে বাংলা আর hreflang bn বাদ; `Translatable::fallback('en', fallbackAny)` — শুধু বাংলা নাম থাকা পুরনো জিনিস খালি দেখায় না। `lang/bn` মুছে ফেলা।
- **কাস্টমারের দিকে:** NotificationService/OrderService/অর্ডারের locale `en`, শুধু ইংরেজি `MessageTemplateSeeder`, পুশ নোটিফিকেশন, অটো কল (DEFAULT_MESSAGE, ePBX confirm/cancel, "pcs"), বাকির রিমাইন্ডার, ইনভয়েস/POS ট্যাগলাইন (`tagline_en`), PWA, অফলাইন পেজ, shop-info, মেয়াদ শেষের পেজ।
- **অ্যাডমিন:** ~১০০টা বাংলা হেল্প-টেক্সট/লেবেল ইংরেজি (Settings, Products, Orders, Customers, Courier, Accounts, LiveCheck…); `Bilingual`/`FillsTranslations` শুধু ইংরেজি ঘর; General/Homepage/Integration settings থেকে বাংলা ঘর বাদ; ল্যান্ডিং পেজ আর মেসেজ টেমপ্লেটে ভাষার কলাম/ফিল্টার বাদ; Product CSV থেকে `_bn` কলাম বাদ।
- **মাইগ্রেশন** `2026_12_23_100000_english_only` (শুধু ডেটা)।
- **Stock movement রিপোর্ট:** `StockMovementPrintController` + রাউট `admin.stock-movement.print`; `StockMovementsRelationManager`-এ Print/CSV/Excel — টেবিলের ফিল্টার ধরে।
- **ডেটা:** gopickbd.com আসল দোকান — তার ডেটা (১০টা বাংলা ল্যান্ডিং পেজের লেখা, পণ্য) বদলানো হয়নি, শুধু ফর্ম/বাটন ইংরেজি। nokshirong.com-ও আসল দোকান — ডেটা বদলানো হয়নি। শুধু smartpos365 ডেমোতে বাংলা রিভিউ (৩৬টা) আর mesh-wifi ল্যান্ডিং পেজ ইংরেজি করা হয়েছে।
- **ম্যানুয়াল:** ভাষা, প্রোডাক্টের নাম, Stock movement-এর Print/CSV/Excel, SMS-এর ১৬০ অক্ষর; স্ক্রিনশট আবার তোলা; PDF/Word নতুন করে বানানো।
- **টেস্ট:** পুরো সুইট ৪০০টা — প্রথমবার ৩৯৫ পাস, ৫ ফেল: ড্যাশবোর্ডের কম স্টকে পণ্যের বাংলা নাম দেখাচ্ছিল (কোড ঠিক — সাথে ল্যান্ডিং পেজের তালিকা, অর্ডারের পপ-আপ/পাতা, প্রোডাক্টের সারাংশে একই ঠিক), বাকি ৪টা টেস্টে পুরনো বাংলা প্রত্যাশা (জেলা "Dhaka", পুশ "Order confirmed", ল্যান্ডিং `lang="en"`, বাংলা শব্দে সার্চে ইংরেজি নাম) আপডেট; এই ৫টা আবার চালিয়ে পাস। ফ্রন্টএন্ড `tsc` + oxlint পরিষ্কার, `npm run build` ঠিক।
- **লাইভ (2026-12-23):** gopickbd.com, nokshirong.com, smartpos365.click — আগে DB ব্যাকআপ, তারপর 1.39.0, মাইগ্রেশন `english_only` চলেছে, সার্ভারের পুরনো `lang/bn` মুছে ফেলা (ডেপ্লয় স্ক্রিপ্ট নতুন ফাইল কপি করে কিন্তু পুরনো ফাইল মোছে না)। যাচাই: `/bn/products` → 301 `/products`, `<html lang="en">`, sitemap/robots-এ `/bn` নেই, বাংলা টেমপ্লেট ০, ইংরেজি টেমপ্লেট ১১টা চালু, গত ঘণ্টায় ফেল হওয়া job ০, gopickbd-এর ল্যান্ডিং পেজ খোলে (200)। শাখার PC (`D:\shop`) 1.39.0 + সিংক, সেখানেও `lang/bn` মুছে ফেলা। smartpos365-এ ডেমোর ৩৬টা বাংলা রিভিউ আর mesh-wifi ল্যান্ডিং পেজ ইংরেজি করা হয়েছে।

### 2026-12-22 — লাইভে আলাদা Developer অ্যাকাউন্ট ✅
- তিন সাইটে (gopickbd, nokshirong, smartpos365) `app:developer ismail@syncsolutionbd.com --create` চালানো হয়েছে, পাসওয়ার্ড মালিকের দেয়া।
- user 1 (আগের Platform owner) থেকে `is_developer` সরানো হয়েছে; সে এখনো Platform owner, শুধু মডিউল আর মেয়াদ পারে না।
- এখন প্রতিটা সাইটে Developer একজনই। শাখার PC সিংক করা হয়েছে (received 2), সেখানেও একই অবস্থা।

### 2026-12-22 — ইউজার ম্যানুয়াল v1.38-এর জন্য আপডেট ✅
- `docs/user-manual/parts`:
  - ২.২ ড্যাশবোর্ডে To Do List আর খোলা Return Requests।
  - ২.৪-এ Per page (৫০/১০০/২০০/৫০০)।
  - নতুন ২.৫ সাবস্ক্রিপশন: হলুদ সতর্কবার্তা, ছাড়ের দিন, মেয়াদ-শেষের পেজ, ডেটা মোছে না।
  - ২১.২-এ Super Admin মডিউল আর মেয়াদ বদলাতে পারে না।
  - ২৩-এ Modules/Subscription শুধু সফটওয়্যার সরবরাহকারী।
  - ২৬-এ দুটো নতুন সমস্যা-সমাধান।
  - কভারে ভার্শন 1.38।
- Developer রোলের নাম বা `app:developer` ম্যানুয়ালে রাখা হয়নি, কারণ ম্যানুয়াল ক্লায়েন্টকে দেয়া হয়; সেখানে শুধু "সফটওয়্যার সরবরাহকারী" লেখা।
- নতুন ছবি লোকাল ডেমো থেকে: `list-per-page`, `subscription-banner`, `subscription-expired` (উদাহরণ নম্বর)। `dashboard` আর `menu` আবার তোলা হয়েছে (Smart POS 365 নাম)। `tools/shots.js` আর README-তে নিয়ম যোগ। ডেমো আবার Lifetime আর developer-এ ফেরানো।
- PDF আর Word আবার বানানো (Word ১০৮ পাতা)।

### 2026-12-22 — Developer রোল + সাবস্ক্রিপশন (v1.38.0) ✅
- **মালিক:** ডেভেলপার রোল — মাসিক সাবস্ক্রিপশনে ডেট বাড়ানো/কমানো, মেয়াদ শেষে শুধু Developer লগইন, বাকিরা পেমেন্টের পেজে; মডিউল চালু/বন্ধ শুধু Developer। পরে: "রোল ২টা… ডেভেলপার সব কিছু করতে পারবে কিন্তু প্লাটফরম অনার বা সুপার এডমিন… ডেট বাড়ানো, মডিউল… পারবে না"; "ডেভেলপার… কেউ দেখতে পাবে না… ডিলিট… ইডিট… করতে পারবে না"।
- **কোড:** মাইগ্রেশন users.`is_developer` (Platform owner → Developer-ও); `User::isDeveloper/roleLabel/scopeVisibleToStaff`; `Support/Subscription` (plan, expiresOn, graceDays, lockAt, expired, locked, blocks, warning, shift, log); `Http/Middleware/EnsureSubscription` (অ্যাডমিন+ভেন্ডর প্যানেলে persistent, `/admin/*` প্রিন্ট রাউট গ্রুপে; Livewire → 402, ব্রাউজারের হুক রিডাইরেক্ট করে); `SubscriptionController` + `resources/views/subscription-expired.blade.php`; `Filament/Pages/SubscriptionSettings`; ব্যানার `filament/hooks/subscription-banner`; `ModuleSettings`/SettingsHub → Developer; `UserResource`, Employee/Branch/Ticket ড্রপডাউন, Roles গোনায় Developer লুকানো; কমান্ড `app:developer`, `app:install --developer-email`।
- **তালিকা ৫০টা করে (মালিক: "পেজ ৫০ টা করে… ৫০,১০০,২০০, ৫০০ সিলেক্ট"):** `AppServiceProvider`-এ `Table::configureUsing` → `paginated([50,100,200,500])`, ডিফল্ট ৫০; রিসোর্স/পেজ/রিলেশন-ম্যানেজারের আলাদা `paginated()` সরানো (ড্যাশবোর্ডের LowStock কার্ড বাদে)। `OrderListPageTest` ২৫→৫০।
- **টেস্ট:** নতুন `DeveloperSubscriptionTest` (কমান্ড, অনুমতি, লুকানো, গ্রেসের হিসাব, মেয়াদ শেষে রিডাইরেক্ট/402/প্রিন্ট বন্ধ, Developer চালু, বাড়ানো/কমানো, প্ল্যান সেভ); WhiteLabel, BusinessModes আপডেট।


- **মালিক:** "Return Requests ৪৫ কোথা থেকে আসছে দেখেন" → "পরামর্শ মতো ঠিক করে ডেপ্লয় করেন"।
- **কারণ:** `DashboardData::todo()['returns']` গত ৩০ দিনে `returned` হওয়া অর্ডার গুনত (ডেমোতে ৪৫), লিংক অর্ডার লিস্টে; খোলা রিটার্ন অনুরোধ ছিল মাত্র ২টা।
- **ঠিক:** `ReturnRequest::OPEN` (requested/approved/received) গোনে; লিংক `ReturnRequestResource` `?card=open` (`ListReturnRequests::nrScope`-এ নতুন `open`); Returns মডিউল বন্ধ বা অনুমতি না থাকলে লাইন লুকানো। টেস্ট `ReturnsTest` (courier RTO: খোলা অবস্থায় ১, শেষে ০, ড্যাশবোর্ডে লিংক)।

### 2026-12-22 — অ্যাডমিনে "Smart POS 365" + smartpos-এ ২ বছরের শোরুমের ডেমো (v1.37.1) ✅
- **মালিক:** "smartpos এর ফুল ডেমো রিসেট করে আবার ডেমো ইমপোর্ট করেন প্রতিটা মডিউল এ… ২ বছরের একটা শোরুমের ডাটা"; পরে "এইখানে Company name বাদ দিয়ে এক লাইনে ফিক্সড Smart POS 365… এডমিন প্যানেল লিখার দরকার নাই"।
- **ব্র্যান্ড:** `resources/views/filament/brand.blade.php` — অ্যাডমিন প্যানেলে এক লাইনে "Smart POS 365" (`.nr-brand-app`, `admin-theme.css`), "Admin Panel" বাদ; ভেন্ডর প্যানেলে আগের মতো। টেস্ট `AdminV3Test`।
- **ডেমো:** নতুন `database/seeders/ShowroomDemoSeeder.php` (ComputerDemoSeeder-এর ক্যাটালগ, স্টক ০ থেকে; `ComputerDemoSeeder::openingStock()` বদলানো যায়)। `Carbon::setTestNow` দিয়ে ৭৩০ দিন এগোয়, সব আসল সার্ভিস দিয়ে: কেনা (সিরিয়ালসহ, সপ্তাহে ২ বার) ও সাপ্লায়ার পেমেন্ট, ২ শাখা (Elephant Road HO + Multiplan) আর ৩টা কাউন্টারে POS শিফট, New sale-এর সব ধরন (কর্পোরেট/ডিলার/সাধারণ, কাস্টমার গ্রুপ), অনলাইন অর্ডার (ওয়েবসাইট/ফেসবুক/ফোন/WhatsApp/২টা ল্যান্ডিং পেজ) → কল → manual কুরিয়ার বা নিজের রাইডার → ডেলিভারি/রিটার্ন → রাইডারের টাকা জমা, বাকি আদায় ও কিস্তি, চেক ক্লিয়ার/বাউন্স, কাস্টমার রিটার্ন (ওয়ালেট/বিকাশ), ড্যামেজ, ওয়ারেন্টি ক্লেইমের সব ধাপ, সাপ্লায়ারকে ফেরত, মাসিক ট্রান্সফার, ত্রৈমাসিক স্টক গণনা, খরচ (ভাড়া, বিল, বিজ্ঞাপন…), ১০ জন কর্মচারীর হাজিরা/ছুটি/অগ্রিম/মাসিক বেতন, ৬ ডিলার, ২ SR-এর ৪ রুটে ভিজিট আর টার্গেট, ২ ভেন্ডর (কমিশন, পেআউট), কম্বো প্যাকেট (BOM), গিফট কার্ড, হেল্পডেস্ক, সাবস্ক্রিপশন, প্রি-অর্ডার, VAT ৫% (দামের ভেতরে) + Mushak BIN, ভিজিটর। Queue/Mail/Notification fake, HTTP বন্ধ — কোনো SMS বা বাইরের কল নয়; আজকের এখনকার পরের কিছু তৈরি হয় না। শুধু নতুন ইনস্টলে (আসল অর্ডার থাকলে থামে)। টেস্ট `ShowroomDemoTest` (৬ দিন: সব উৎসে বিক্রি, সিরিয়াল = স্টক, ডেবিট = ক্রেডিট)।
- **smartpos365.click:** লোকালে নতুন ইনস্টল + seeder (২ বছর ≈ ১ ঘণ্টা) → DB আর `demo/` ছবি সার্ভারে → আগে DB + ছবির ব্যাকআপ, মালিকের লগইন আর দোকানের সেটিং (general/seo/theme) রেখে বদল।
- **টেস্ট:** AdminV3, ShowroomDemo, ComputerDemo, AdminFooter পাস।
- **ফলাফল (লাইভ, 2026-12-22):** smartpos365.click-এ ইমপোর্ট শেষ — 2024-12-22 থেকে আজ পর্যন্ত ৯,১১৫ অর্ডার, ১,৩২২ কেনা, ৮০৯ কাস্টমার, ১১২ প্রোডাক্ট, ৯,৭১১ সিরিয়াল; জার্নাল ডেবিট = ক্রেডিট; লোকালে অ্যাডমিনের ১১৭টা পেজ চেক করা হয়েছে, সব ঠিক। পুরনো ডেটার ব্যাকআপ সার্ভারে `~/backups/smartpos-before-showroom-20261222-*`। ভেন্ডরের payout নম্বর encrypted (লোকাল APP_KEY), তাই ইমপোর্টের পর সার্ভারের key দিয়ে আবার সেভ করা হয়েছে।

### 2026-12-22 — ইউজার ম্যানুয়াল v1.37-এর জন্য আপডেট ✅
- `docs/user-manual/parts/02-sales.html`: New sale-এ কাস্টমার গ্রুপ আর Sale type (Cash/Credit/Cheque/Card-Bank/Mixed, চেক Cleared/Bounced), ইনভয়েসের Payment Terms, Sales list-এ 💵 Receive payment আর মানি রিসিট `MR-…`।
- `03-stock.html`: নতুন ৯.২ কাস্টমার প্রোফাইল আর টাকা নেয়া (পুরনো বিল আগে), ৯.৫ কাস্টমার গ্রুপ আর গ্রুপের দাম, ১২.৩ সাপ্লায়ার প্রোফাইল আর টাকা দেয়া (`PV-…`), ১২.৪ সাপ্লায়ারকে মাল ফেরত (`PR-…`); বাকি অংশের নম্বর বদল।
- নতুন ছবি `customer-profile`, `receive-payment`, `supplier-profile`; নতুন ডিজাইনের `new-sale`, `new-sale-cart`, `sales-list` আবার তোলা (`tools/shots.js`-এ তিনটা নতুন শট)।
- HTML, PDF (৬৬ পৃষ্ঠা), Word (১০৪ পৃষ্ঠা) আবার বানানো; কভারে ভার্শন 1.37।

### 2026-12-22 — বিক্রির ধরন, চেক, কাস্টমার গ্রুপ (v1.37.0) ✅
- **মালিক:** New sale-এ ক্রেডিট/ক্যাশ/চেক/কার্ড/ব্যাংক বাছাই; কাস্টমার যোগের সময় গ্রুপ, গ্রুপ অনুযায়ী দাম → প্ল্যান "পরামর্শ মতো করেন"; পরে New sale পেজের ডিজাইন স্ক্রিনশটের মতো।
- **মাইগ্রেশন** `2026_12_22_200000_sale_types_cheques_customer_groups`: orders.`sale_type`; নতুন `customer_groups`, `product_group_prices`, `cheques`; customers.`customer_group_id`। পেমেন্ট পদ্ধতিতে `cheque` (হিসাবে ব্যাংক)।
- **কোড:** `PosService::sell` — sale_type থেকে পেমেন্ট, Credit/Cheque-এ ফোন লাগে, চেক রেকর্ড; নতুন কাস্টমারে গ্রুপ (না দিলে ডিফল্ট)। `PriceCalculator::quote(group:)` + `Services/Sales/GroupPricing` (নির্দিষ্ট দাম → নিয়ম → সাধারণ; ডিলারের দাম থাকলে সেটা)। `Services/Sales/Cheques` (record/clear/bounce — clear হলে `CustomerPayments` দিয়ে বিলে জমা)। নতুন `CustomerGroupResource`, `ChequeResource`; Product ফর্মে Group prices; Customer ফর্ম/তালিকায় গ্রুপ; মেনু। সিংক: `customer_groups`, `product_group_prices` (MASTER), `cheques` (অর্ডারের শাখা)।
- **ডিজাইন:** New sale-এর সেকশনে আইকন + `rgba(primary, .09)` পট্টি (রং থিম থেকে), খালি কার্টে আইকন।
- **ঠিক করা:** কাস্টমার/সাপ্লায়ার প্রোফাইলের ট্যাব আর Cheques/Groups তালিকায় `modifyQueryUsing(fn ($q))` → Filament শুধু `$query` নামে query দেয় (500 হচ্ছিল) — এখন প্রতিটা ট্যাব Livewire টেস্টে খোলা হয়।
- **টেস্ট:** নতুন `SaleTypeAndGroupPriceTest` + PartyPayments, StoreSales, Pos, DueBook, OfflineSync, Wholesale, Accounting।

### 2026-12-22 — টাকা নেয়া/দেয়া, প্রোফাইল, সাপ্লায়ার রিটার্ন (v1.36.0) ✅
- **মালিক:** প্রতিটা ইনভয়েসে পেমেন্ট (Sales তালিকায় আইকন), কাস্টমার প্রোফাইল থেকে টাকা নিলে ক্রম অনুসারে বিল শোধ (12000 টাকার উদাহরণ), কাস্টমার ও সাপ্লায়ারের প্রোফাইল — সেলস/পারচেজ, রিটার্ন, পেমেন্ট হিস্টোরি, স্টেটমেন্ট দেখা ও ডাউনলোড → প্ল্যান অনুমোদিত ("পরামর্শ মতো করেন")।
- **মাইগ্রেশন** `2026_12_22_100000_party_payments_and_purchase_returns`: order_payments/supplier_payments-এ `receipt_no`, `note`; purchases.`returned_amount`; নতুন `purchase_returns`, `purchase_return_items`। সিরিয়ালের নতুন স্ট্যাটাস `returned_supplier`, ওয়ালেটের লেনদেন `advance`।
- **সার্ভিস:** `Services/Payments/CustomerPayments` (dueBills/plan/receive/receiveOnInvoice/summary — `PosService::collectDue` এখন এটাই ডাকে, বাকির বেশি দিলে আগের মতো বাকিটুকু নেয়), `Services/Payments/SupplierPayments` (FIFO), `Services/Inventory/PurchaseReturnService`; `AutoPoster::purchaseReturned`; `PartyLedger`-এ সাপ্লায়ার রিটার্ন আর কাস্টমারের অগ্রিম। বাকি = `total − paid − returned_amount` (`Purchase::DUE_SQL`, সব তালিকা/রিপোর্টে)।
- **UI:** `Filament/Support/PartyPayment` (তিনটা বাটন), `PurchaseReturnAction`, `StatementTab` (ভিউ `filament/party/statement-tab`); Customer RM: Sales, Returns, Payments, Statement; Supplier: নতুন `ViewSupplier` + Purchases/Returns/Payments/Statement RM। প্রিন্ট: `PartyPrintController` (`admin.payments.receipt`, `admin.purchase-returns.print`, `admin.statement` + `format=csv`)।
- অফলাইন সিংক: `purchase_returns`, `purchase_return_items` (পারচেজের শাখা ধরে)। কাস্টমারের অগ্রিম ওয়ালেটে যায়, তাই শাখার PC-তে বাকির বেশি নেয়া যায় না।
- ফুটার: `.fi-main-ctn` স্ক্রিনের সমান উঁচু, ফুটার `margin-top:auto` — ছোট পেজে নিচে, স্ক্রিনে আটকে নয়।
- **টেস্ট:** নতুন `PartyPaymentsTest` (মালিকের 12000 উদাহরণ হুবহু, ওয়ালেটে অগ্রিম, ইনভয়েসে টাকা + Sales তালিকার আইকন, প্রোফাইল/স্টেটমেন্ট/CSV, সাপ্লায়ার FIFO, সিরিয়ালসহ রিটার্ন + টাকা ফেরত) + Pos/StoreSales/Accounting।

### 2026-12-22 — অ্যাডমিন প্যানেলে কপিরাইট ফুটার (v1.35.2) ✅
- **মালিক:** "admin panel a footer copyright add koren — © 2025-[year] Smart POS 365 All rights reserved. Developed by Sync & Solutions IT"।
- `config('app.admin_footer')` = `env('APP_ADMIN_FOOTER', '© 2025-{year} Smart POS 365 …')` (আগের `app.powered_by`-এর মতো — দোকানের নাম নয়, সফটওয়্যার/ডেভেলপারের নাম; ক্লায়েন্ট ধরে .env-এ বদলানো যায়)। ভিউ `filament/hooks/admin-footer`, `PanelsRenderHook::FOOTER` (মূল লেআউট + লগইন)। মোবাইলে ট্যাব বারের জন্য নিচে ফাঁকা, প্রিন্টে লুকানো।
- **টেস্ট:** নতুন `AdminFooterTest`। লোকাল ডেমোতে ডেস্কটপ/মোবাইল/লগইনে চোখে দেখা।

### 2026-12-21 — ম্যানুয়ালে স্ক্রিনশট ✅
- **মালিক:** "স্ক্রিনশট যোগ করে দেন"। ডেমো সাইটের admin পাসওয়ার্ড `hosting.local.md`-এর সাথে মেলেনি, আর লাইভ ডেমোতে অস্থায়ী admin খোলা অনুমোদন পায়নি → লোকাল ডেমো (`gopickbd_manual` DB, দোকানের নাম "Your Shop", ComputerDemoSeeder, সব মডিউল চালু) থেকে Playwright দিয়ে ৩৫টা ছবি (`docs/user-manual/img/`), প্রতিটার নিচে বাংলা ক্যাপশন। POS-এর `5*` (একসাথে ৫টা) টিপ যোগ।
- PDF এখন ৬০ পাতা, Word ৯৮ পাতা (ছবি ফাইলের ভেতরে)। স্ক্রিপ্ট `docs/user-manual/tools/shots.js`, নিয়ম README-তে। লাইভ সাইটে কিছু বদলানো হয়নি।

### 2026-12-21 — পুরো সফটওয়্যারের ইউজার ম্যানুয়াল ✅
- **মালিক:** "পুরো সফটওয়্যার এর ইউজার ম্যানুয়াল বানান" → জিজ্ঞাসায় বাছাই: **আলাদা PDF/Word ফাইল** (অ্যাপের ভেতরে নয়)।
- `docs/user-manual/`: বাংলা ম্যানুয়াল, ২৬ অধ্যায় (শুরু, সেটআপ চেকলিস্ট, প্রোডাক্ট, অনলাইন অর্ডার, কুরিয়ার, New sale/Sales, POS, কাস্টমার/বাকি, স্টক, সিরিয়াল-ওয়ারেন্টি, কেনা, রিটার্ন, হিসাব, রিপোর্ট, মার্কেটিং, SR, ডিলার/হেল্পডেস্ক, মার্কেটপ্লেস, HR, রোল, শাখা/অফলাইন, সেটিংস, মডিউল, কাস্টমারের দিক, সমস্যা-সমাধান)। মেনু/বোতামের নাম কোড থেকে মেলানো (v1.35.1 অনুযায়ী); কোনো দোকানের নাম নেই।
- ফাইল: `user-manual.pdf` (৪৪ পাতা, Edge headless), `user-manual.docx` (MS Word COM), উৎস `parts/*.html`; আবার বানানোর নিয়ম `docs/user-manual/README.md`। নতুন ফিচার/মেনু বদলালে সংশ্লিষ্ট অধ্যায় আপডেট করতে হবে।

### 2026-12-21 — ডিটেইলসে স্টকে থাকা সিরিয়াল (v1.35.1) ✅
- **মালিক:** "product er kon kon serial number gula stock a ache eigulaw dekha jabe" + "veriant thakle oitaw dekha jabe"।
- `Product::serials()` রিলেশন; নতুন `ProductResource/RelationManagers/SerialsRelationManager` (ViewProduct-এ প্রথম ট্যাব; দেখা যায় `ProductSerialResource::canAccess()` আর প্রোডাক্ট track_serial বা সিরিয়াল আছে হলে; badge = in_stock সংখ্যা; ডিফল্ট ফিল্টার status=in_stock; Variant কলাম/ফিল্টার শুধু ভ্যারিয়েন্ট থাকলে; history modal + sticker)।
- `ProductHistory::summary()` → `stock[].serials`, `serials_in_stock`, `track_serial`; summary ভিউতে "Serials in stock" কলাম।
- **টেস্ট:** `ProductDetailsTest::test_serial_tab_shows_pieces_in_stock_by_variant` + SerialWarrantyTest পাস।

### 2026-12-21 — প্রোডাক্টের ডিটেইলস পেজ (v1.35.0) ✅
- **মালিক:** "proti ta product er details page koren, proti ta products er sales history, purchase history, stock movement sob dekha jabe"।
- `ProductResource` → নতুন পেজ `view` (`Pages/ViewProduct`, infolist ভিউ `filament/products/summary`), RelationManagers `SalesRelationManager` (orderItems), `PurchasesRelationManager` (purchaseItems), `StockMovementsRelationManager` (stockMovements) — শুধু এই পেজে; `Services/Product/ProductHistory::summary()`; `Product::orderItems()/purchaseItems()/stockMovements()`; তালিকার সারি = ডিটেইলস; StockLevels/LowStockProducts/ড্যাশবোর্ড লিংক → ডিটেইলস।
- **টেস্ট:** নতুন `ProductDetailsTest` + Product/Production/Grocery/AdminV3/StoreSales (২৯ টেস্ট) পাস।

### 2026-12-21 — অ্যাডমিন মেনু গোছানো (v1.34.3) ✅
- **মালিক:** "menu gulo guchiye den" → প্রস্তাব (কাজ ধরে গ্রুপ) দেখানো হলো, মালিক: "প্রস্তাব মতো করেন"।
- `Filament/Support/AdminNavigation::build()` নতুন ক্রম: Online orders, Shop sales (খোলা), Customers, Field sales, Products, Inventory, Serial & warranty, Returns, Delivery, Purchases, Accounts (Payments + Expenses + Accounting মিলিয়ে), Reports, MIS Reports, Marketing (Notifications মিলিয়ে), Marketplace, HR, Staff & Roles, Settings। `PaymentResource` লেবেল "Online payments"।
- **টেস্ট:** মেনু/অ্যাক্সেস-সংক্রান্ত ১৬টা ফাইল (৮৩ টেস্ট) পাস।

### 2026-12-21 — Sales মেনুতে + A4/থার্মাল প্রিন্ট (v1.34.2) ✅
- **মালিক:** "সেলস লিস্ট পেজ কোথায়, আর নতুন সেলস পেজ কোথায় ?" → কারণ: মেনু `AdminNavigation` নিজে বানানো, সেখানে SaleResource যোগ হয়নি → এখন Orders-এর নিচে "Sales" আর "New sale"।
- **মালিক:** "ইনভয়েস এও প্রিন্ট নেয়া যাবে আবার থার্মাল প্রিন্টার এও প্রিন্ট নেয়া যাবে পজ রিসিপ্ট স্টাইলে"; "যেগুলা পজ থেকে সেল অই গুলাও a4 ইনভয়েস এ প্রিন্ট নেয়া যাবে চাইলে"।
- `SalesPrintController::receipt()` (রুট `admin.sales.receipt`, ভিউ `print.pos-receipt`), `invoice()` এখন POS-এর বিক্রিও নেয়; `PosPrintController::shopInfo()` (static); `pos-receipt`-এ কাউন্টার না থাকলে "Sold by"; `SaleResource::printUrl()/receiptUrl()`; ViewSale আর CreateSale-এ দুই রকম প্রিন্ট।
- **টেস্ট:** `StoreSalesTest` — মেনুতে লিংক (মডিউল বন্ধে লুকায়), দোকানের সেলের থার্মাল রসিদ, POS বিক্রির A4।
- nokshirong.com-এ মালিকের কথায় Sales আর Due book মডিউল চালু; smartpos365-এ দুটোই চালু।

### 2026-12-21 — New sale-এ স্ক্যান/সার্চে পণ্য + নতুন ইনভয়েস ডিজাইন (v1.34.1) ✅
- **মালিক:** "সেল পেজ এ নতুন সেল করার সময় বার কোড করে করে প্রোডাক্ট এড করবে, অথবা সার্চ করে প্রোডাক্ট সিলেক্ট করে এড করবে … আগে আমাকে প্ল্যান দেখান" → প্ল্যান দেখে "করেন"; তারপর "সেলস invoice এর ডিজাইন এইটার মত করে হবে" (একটা কম্পিউটার দোকানের PDF ইনভয়েস নমুনা)।
- `CreateSale`: পণ্যের রিপিটার আর আলাদা স্ক্যান ঘর বাদ; নতুন পাবলিক `$cart` আর মেথড `searchProducts()` (Renderless), `enterCode()` (সিরিয়াল → বারকোড/SKU → নামে একটাই মিল), `addItem()`, `changeQty()`, `setQty()`, `removeItem()`, `addSerial()`, `removeSerial()`, `cartRows()`; ভিউ `filament/sales/cart.blade.php` (Alpine, নিজস্ব `.ns-*` CSS — অ্যাডমিনে Tailwind বিল্ড নেই)।
- `print/sales-invoice.blade.php` নতুন লেআউট; `SalesPrintController` → stock location, ওয়ারেন্টির দিন (warranty_months: ১২ মাস = ৩৬৫), শর্ত, সার্ভিস সেন্টার, সময়, ওয়েবসাইট, কে প্রিন্ট করলেন। `GeneralSettings` → ৩টা নতুন ঘর।
- **টেস্ট:** `StoreSalesTest` — নতুন `test_new_sale_adds_products_by_scan_or_search` (সার্চ, বারকোড, ভ্যারিয়েন্ট, সিরিয়াল, পরিমাণ, স্টক সতর্কতা, সেভ) + ইনভয়েসে শর্তের তালিকা।
- smartpos365.click-এ মালিক নিজে Sales মডিউল চালু রেখেছেন।

### 2026-12-21 — More couriers + More payment gateways + Sales মডিউল (v1.34.0) ✅
- **মালিক:** "পরামর্শ মতো courier আর payment gateway একসাথে শুরু করেন"; কাজের মাঝে নতুন অনুরোধ: অনলাইন অর্ডার Orders পেজে, দোকানের বিক্রি নতুন "Sales" পেজে (Sales + POS), Sales-এর আলাদা ইনভয়েস, New sale-এ আগে কাস্টমারের ফোন → থাকলে নাম/ঠিকানা/ইমেইল নিজে থেকে, না থাকলে ইনভয়েস সেভে কাস্টমার তৈরি — "এইটাও একটা মডিউল"। প্ল্যান দেখে: "পরামর্শ মতো করেন, Sales মডিউল শুরু করেন"।
- **More couriers:** `Services/Courier/RedxDriver`, `PaperflyDriver`, `ECourierDriver`; `CourierManager` (driver, মডিউল চেক, bulk-এ জেলা/থানা আন্দাজ, polling সব API কুরিয়ারে); `Shipment::EXTRA/API_COURIERS/couriers()/label()`; `CourierActions` (জেলা/থানার ঘর ৪টা কুরিয়ারে, RedX এরিয়া + ওজন, Paperfly ওজন); `Webhook/CourierWebhookController` (RedX, token)।
- **More payment gateways:** `Services/Payment/Gateways/{PaymentGateway, SslCommerzGateway, NagadGateway}`, `Services/Payment/OnlinePayments` (methods, start, handleReturn — locked, একবারই জমা, markRefunded); `PaymentController` (sslcommerzReturn/Ipn, nagadCallback, retry); CSRF-মুক্ত `payments/sslcommerz/*`; Checkout/Landing/CancelUnpaidOrders/AutoPoster/OrderResource/ViewOrder (রিফান্ড) আপডেট; React চেকআউট, ল্যান্ডিং ফর্ম, PaymentStatus।
- **Sales:** `Services/Sales/StoreSales` (lookup, warehouses, ইনভয়েস নম্বর, create), `PosService::sell()/quoteAt()` (POS checkout এখন এটা দিয়ে), `Filament/Resources/SaleResource` (+ ListSales, CreateSale, ViewSale), `SalesPrintController` + `print/sales-invoice`, `Support/AmountInWords`; ListOrders-এ দোকানের বিক্রি বাদ (মডিউল চালু থাকলে); DueBook/PartyLedger/MisReport/DuplicateOrders/Subscriptions-এ `Order::COUNTER_SOURCES`; GeneralSettings → Sales invoices।
- **মাইগ্রেশন:** `2026_12_21_100000_more_couriers_and_gateways` (shipments.courier, orders.payment_method, payments.method ENUM-এ নতুন মান), `2026_12_21_120000_add_store_sales_source` (orders.source-এ `store` + পার্মিশন sync)।
- **টেস্ট:** `MoreCouriersTest`, `MoreGatewaysTest`, `StoreSalesTest` + পুরো স্যুট।
- **লাইভের আগে:** প্রতিটা কুরিয়ার/গেটওয়ের অফিসিয়াল ডকুমেন্ট দেখে sandbox-এ যাচাই করতে হবে (মার্চেন্ট অ্যাকাউন্ট পেলে)।

### 2026-12-21 — সাইটের ডেটা বদল + কম্পিউটার শোরুমের ডেমো (v1.33.1) ✅
- **মালিক:** "nokshirong-কে smartpos-এর ডেটা দিয়ে replace করেন, আর smartpos-কে একটা কম্পিউটার, ল্যাপটপের শোরুমের ডেটা দিয়ে fresh start করে দেন।"
- **nokshirong.com ← smartpos-এর হুবহু কপি:** দুই সাইটেই আগে DB ব্যাকআপ; smartpos maintenance-এ → DB dump + `storage/app/public` + `storage/app/sync` (cloud node) → nokshirong-এ `db:wipe` + import, ফাইল বদল, smartpos-এর APP_KEY (encrypted সেটিং পড়ার জন্য)। মিলিয়ে দেখা: ১১৮ টেবিল, ১৭৩ পণ্য, ৪৩২ অর্ডার, ১৩১ কাস্টমার, সব সেটিংয়ের md5 এক। nokshirong-এর আগের ডেটা ব্যাকআপে (সার্ভারে)।
- **শাখার PC (BR1, অফলাইন সিংক):** `node.json`-এর `cloud_url` → nokshirong.com; `sync:run` সফল (pending ০)।
- **smartpos365.click ← নতুন "Tech Showroom":** নতুন APP_KEY, `app:install` (online + POS, সিরিয়াল/ওয়ারেন্টিসহ দরকারি মডিউল), আগের অ্যাডমিন লগইন একই রাখা, নীল থিম, `ComputerDemoSeeder`।
- **কোড:** `database/seeders/ComputerDemoSeeder.php` (নতুন), `DemoPurge` (ক্লেইম/সিরিয়াল), টেস্ট `ComputerDemoTest`।

### 2026-12-20 — নতুন মডিউল: Serial numbers & warranty (v1.33.0) ✅
- মালিক: সিসি ক্যামেরার মতো পণ্যে প্রতিটা পিসের সিরিয়াল — স্টক, পারচেজ, বিক্রি, ওয়ারেন্টি; প্ল্যান দেখে "পরামর্শ মতো করেন, তিন ধাপ একসাথে শুরু করেন" (plan.md §১৪.ঝ)।
- নতুন: মাইগ্রেশন `2026_12_20_200000_create_serial_warranty_tables`, মডেল `ProductSerial`, `SerialEvent`, `WarrantyClaim`, সার্ভিস `App\Services\Serial\Serials` + `Warranty`, job `SendWarrantySms`, `Admin\SerialLabelController` (ভিউ `print/serial-labels`), API `Storefront\WarrantyController`, রিসোর্স `ProductSerialResource`, `WarrantyClaimResource`, পাতা `WarrantyCheck`, `SerialReport` (ভিউ `warranty-check`, `serial-report`, পার্শিয়াল `serial-history`, `warranty-claim`), ফ্রন্টএন্ড `pages/WarrantyPage.tsx`।
- বদল: `StockService` (receivePurchase, unsellOrder, ট্রান্সফার), `PurchaseService::receive`, `OrderStatusService` (শিপ/ডেলিভারির আগে সিরিয়াল, ওয়ারেন্টি শুরু/মোছা), `CourierManager::send`, `ReturnService::receive`, `PosService::checkout`, `PointOfSale` (+ `pos.blade`), `AutoPoster` (`warrantyCharge`, স্টক মুভ `warranty`), `StockMovement::TYPES`, `Product`, `PurchaseItem`, `StockTransferItem`, `ProductResource`, `PurchaseResource` (সিরিয়ালের ঘর, স্টিকার), `StockTransferResource`, `ViewOrder` (+ ভিউ), `invoices/print`, `print/pos-receipt`, `Modules`, `Permissions`, `AdminNavigation`, `Sync\Tables`, `routes/web.php`, `routes/api.php`, `CatalogController` (`warranty_check`), CSS `.nr-sn-*`, `.nr-wc-*`, `.nr-sr-*`, `.nr-od-sn`; ফ্রন্টএন্ড `App.tsx`, `Footer.tsx`, `types.ts`, `api.ts`, i18n `warranty.*`।
- টেস্ট: পুরো স্যুট 363টা পাস; `tsc -b`, `oxlint` পরিষ্কার। নতুন `SerialWarrantyTest` (পারচেজে কম/ডুপ্লিকেট/আগে-থাকা সিরিয়াল আটকায়, নিজে নম্বর + স্টিকার; কুরিয়ারের আগে সিরিয়াল লাগে, Assign, অন্য অর্ডারে একই পিস নয়, ডেলিভারিতে ওয়ারেন্টি শুরু, ইনভয়েসে S/N, বাতিলে স্টকে, খোঁজা; POS-এ স্ক্যান ছাড়া বিক্রি নয়, স্ক্রিনে স্ক্যান/বাদ, রসিদে S/N; ক্লেইম → বদল (ওয়ারেন্টির তারিখ একই, স্টক কমে) → SMS → মেরামত + চার্জ → হিসাবে Other income; ওয়েবসাইটের চেক কাস্টমারের তথ্য দেখায় না, মডিউল বন্ধ = 404; ট্রান্সফারে সিরিয়াল, স্টক চেক, হারানো = স্টক কমে)।

### 2026-12-20 — আসন্ন মডিউল ১০: Field sales / SR (v1.32.0) ✅
- একই ব্যাচ (৯–১০)।
- নতুন: মাইগ্রেশন `2026_12_20_190000_create_field_sales_tables`, মডেল `SrRoute`, `SrVisit`, `SrTarget`, সার্ভিস `App\Services\FieldSales\FieldSales`, পাতা `Field\MyRoute` (ভিউ `my-route`), `FieldSalesReport` (ভিউ `field-sales`), `SrRouteResource` + Create/Edit/List পাতা।
- বদল: `Order` (`SOURCE_FIELD`), `DashboardData` (`SOURCE_COLORS`; মডিউল বন্ধ আর কোনো অর্ডার না থাকলে ডোনাটে Field দেখায় না), `Customer` (`address`), `CustomerResource` (দোকানের নাম/ঠিকানা), `User::ROLE_SR`, `RolesSeeder`, `Roles`, `Permissions` (`sr_routes`, `field_sales`, `my_route`), `AdminNavigation` (+ homeUrl), `Modules`, `Sync\Tables`, CSS `.nr-fs-*`।
- টেস্ট: পুরো স্যুট 363টা পাস। নতুন `FieldSalesTest` (মডিউল বন্ধ; SR-এর পাতায় শুধু নিজের রুট, অ্যাডমিন পাতা বন্ধ; Take order → source field, দাম ১০০০, ডেলিভারি ফ্রি, দোকানের ঠিকানা, স্টক কমে, ভিজিট; অন্যের রুটে নয়; নতুন দোকান রুটে; No order কারণসহ; টার্গেট ২৫% → ২০%, স্ট্রাইক ৫০%; রিপোর্ট পাতা)।
- **বাকি:** মডিউল ১১–১৪ বাইরের অ্যাকাউন্ট/চাবি লাগে; লাইভে ডেপ্লয় এই ব্যাচের পরে একবারে (মডিউল বন্ধ থাকবে)।

### 2026-12-20 — আসন্ন মডিউল ৯: Customer app / PWA (v1.31.0) ✅
- মালিক: "PWA আর Field sales একসাথে শুরু করেন" (মাঝে "next") — ৯ আর ১০ এক ব্যাচে, পুরো টেস্ট একবার, commit আলাদা।
- নতুন: মাইগ্রেশন `2026_12_20_180000_create_push_tables`, মডেল `PushSubscription`, `PushCampaign`, `PushMessage`, সার্ভিস `App\Services\Push\WebPush` + `Push`, job `SendPush`, `PwaController` (+ ভিউ `pwa/sw`, `pwa/offline`), API `Storefront\PushController`, পাতা `AppPush` (ভিউ `app-push`), ফ্রন্টএন্ড `components/AppPrompt.tsx` (`InstallBar`, `NotificationSwitch`)।
- বদল: `routes/web.php`, `routes/api.php`, `SpaController`, `CatalogController::bootstrap` (`app`), `OrderStatusService` (push), `Modules` (+ NEEDS storefront), `Permissions` (`app_push`), `AdminNavigation`, `SalesChannels`, `Sync\Tables`, CSS `.nr-ap-*`; ফ্রন্টএন্ড `types.ts`, `api.ts`, `StoreLayout`, `AccountPages` (Profile), i18n `app.*` (en/bn)।
- টেস্ট: পুরো স্যুট 363টা পাস (৯–১০ একসাথে); `tsc -b`, `oxlint` পরিষ্কার। নতুন `PwaTest` (মডিউল বন্ধ = 404; manifest/sw/offline/আইকন; VAPID key ও JWT openssl দিয়ে যাচাই; অচেনা/HTTP endpoint আটকায়; লগইন কাস্টমার bn → কনফার্মে push, inbox একবারই; 201 / 410 → মুছে; unsubscribe; অ্যাডমিনের অফার + বাইরের লিংক আটকায় + opened গোনা)।

### 2026-12-20 — Edit Order-এ সব এক পাতায় (v1.30.2) ✅
- মালিক: "ইডিট অর্ডার করলেই সব কিছু ইডিট করা যাবে, আলাদা আলাদা করার দরকার নাই" → "আগে এইটা ঠিক করে ডেপ্লয় করেন সব জাইগাই"।
- বদল: `OrderResource::form` (Products সেকশন, `lines` রিপিটার), `EditOrder` (`mutateFormDataBeforeFill`, `handleRecordUpdate` — এক transaction-এ কাস্টমার + পণ্য + চার্জ; ভুল হলে নোটিফিকেশন + Halt), `OrderItemsEditor` (ছাড়/ডেলিভারি/এলাকা প্যারামিটার, `charges()`, `same()` — পণ্য না বদলালে স্টক নয়, `linesEditable`, `updateCharges`), ViewOrder-এর "Edit products" বাদ।
- টেস্ট: `OrderItemsEditTest` (Edit Order পাতা: আগের লাইন ভরা, নাম + ছাড় + A×3 + B×2 → ১৯৬০), `AdminOrderTest`, `AdminListPagesPhase2Test`, `OrderDetailsPageTest` পাস।
- লাইভ: gopickbd (v1.30.1 → v1.30.2), nokshirong ও smartpos365 (v1.22.2 → v1.30.2, আগে DB ব্যাকআপ; নতুন মডিউল বন্ধ), smartpos365-এর শাখা PC (D:\shop)।

### 2026-12-20 — জরুরি: অর্ডারের পণ্য বদলানো (v1.30.1) ✅
- মালিক (PWA/Field sales-এর মাঝে): "Order er qty, amount, details change kora jayna vai only customer info change kora jay … akta order courier e jabe atke ace" — "এইটা খুব জরুরী দরকার", "কাজ শেষ হলে লাইভে ডেপ্লয় করে দিবেন"।
- নতুন: `App\Services\Order\OrderItemsEditor` (শুধু Pending/On hold/Confirmed, স্টক ফেরত-কমানো লেজারসহ, subtotal/VAT/total/COD আবার, ইতিহাসে আগে-পরে), `App\Filament\Support\ProductPicker` (পণ্য/ভ্যারিয়েন্ট খোঁজা), `ViewOrder`-এ **Edit products** পপ-আপ (Edit Order-এর অনুমতি লাগে)।
- টেস্ট: নতুন `OrderItemsEditTest` (A×3 + B×2 হাতে দাম → মোট ২০৬০, স্টক ৭/৮; B বাদ → স্টক ফেরত, ৫৬০; Shipped-এ আটকায়)।
- লাইভ gopickbd: v1.22.2 → v1.30.1 (DB ব্যাকআপের পরে; নতুন মডিউলগুলো বন্ধ থাকে)।

### 2026-12-20 — আসন্ন মডিউল ৮: VAT Mushak (v1.30.0) ✅
- একই ব্যাচ (৬–৮)।
- নতুন: মাইগ্রেশন `2026_12_20_170000_create_vat_mushak_columns`, সার্ভিস `App\Services\Vat\Mushak`, পাতা `VatMushak` (ভিউ `vat-mushak`)।
- বদল: `PrintController` (`mushak63`) + `routes/web.php`, `ViewOrder` (Mushak 6.3 বাটন), `Customer`/`Supplier`/`Purchase` মডেল আর ফর্ম (BIN, সাপ্লায়ারের চালান, input VAT), `GeneralSettings` (Your BIN), `Modules`, `Permissions` (`vat_mushak`), `AdminNavigation`, CSS `.nr-vm-*`।
- টেস্ট: পুরো স্যুট ৩৫২টা পাস। নতুন `VatMushakTest` (১৫% VAT যোগ করা অর্ডার → Delivered; পারচেজে VAT ১৫০; মডিউল বন্ধে পাতা/6.3 নেই; 9.1: বিক্রি ২০০০/VAT ৩০০, কেনা ১০০০/VAT ১৫০, দিতে হবে ১৫০; 6.3-এর লাইন ও প্রিন্টে BIN; ট্যাব, CSV, অন্য মাস ফাঁকা)।
- **বাকি:** লাইভে ডেপ্লয় সব মডিউল শেষে একবারে। পরের ব্যাচ: ৯. Customer app (PWA), ১০. Field sales।

### 2026-12-20 — আসন্ন মডিউল ৭: Production / BOM (v1.29.0) ✅
- একই ব্যাচ (৬–৮)।
- নতুন: মাইগ্রেশন `2026_12_20_160000_create_production_tables`, মডেল `BomItem`, `ProductionRun`, `ProductionRunItem`, সার্ভিস `App\Services\Production\Production`, `ProductionRunResource` + `ListProductionRuns`।
- বদল: `Product::bomItems`, `ProductResource` (Materials (recipe)), `StockMovement::TYPES`, `AutoPoster::productionMade`, `Modules`, `Permissions` (`production`), `AdminNavigation`, `Sync\Tables`।
- টেস্ট: পুরো স্যুট ৩৫২টা পাস। নতুন `ProductionTest` (মডিউল বন্ধ; রেসিপি সেকশন; কাঁচামাল কম → আটকায়, কিছু বদলায় না; নিজেকে দিয়ে নয়; ৫টা বানানো → স্টক, খরচ ১১৫০+৬০০, প্রতিটা ৩৫০, হিসাবে Inventory ৬০০ / ক্যাশ −৬০০; দ্বিতীয়বার গড় ২৯০; তালিকা)।

### 2026-12-20 — আসন্ন মডিউল ৬: Own delivery riders (v1.28.0) ✅
- মালিক: "আর কি কি বাকি আছে এক সাথে ২-৩ টা মডিউল এর কাজ করতে পারবেন না?" → "৩টা একসাথে শুরু করেন": ৬, ৭, ৮ এক ব্যাচে, পুরো টেস্ট একবার, commit আলাদা।
- নতুন: মাইগ্রেশন `2026_12_20_150000_create_rider_tables`, মডেল `RiderDeposit`, সার্ভিস `App\Services\Rider\Riders`, `RiderResource` + `ListRiders`, পাতা `Rider\MyDeliveries` (ভিউ `my-deliveries`)।
- বদল: `CourierManager` (rider, ডেমো চেক, apply-এ বাদ), `CourierActions` (Own rider + `bulkRider`), `Shipment` (`RIDER`, `rider()`, লেবেল), `AutoPoster::codSettled`, `OrderResource` (bulk + কুরিয়ারের নাম), `ShipmentResource`/`ListShipments` (রাইডারের COD হাতে-বদল বন্ধ, রাইডার ফিল্টার), `User::ROLE_RIDER`, `RolesSeeder`, `Roles`, `Permissions` (`riders`, `my_deliveries`), `AdminNavigation` (+ homeUrl), `Modules` (+ NEEDS storefront), `SalesChannels`, `Sync\Tables`, `GeneralSettings` (Rider fee), CSS `.nr-rd-*`।
- টেস্ট: পুরো স্যুট ৩৫২টা পাস (৬–৮ একসাথে)। নতুন `RidersTest` (মডিউল বন্ধ; Own rider-এ পাঠানো + ফি; রাইডারের পাতা, Orders বন্ধ, লগইনে নিজের পাতা; Couldn't deliver → Delivered → Returned; অন্য রাইডার নয়; Receive cash → বিকাশ ১০১০ + ফি ৫০ + কুরিয়ারের পাওনা ০; দুবার জমা নয়)।
- **বাকি:** লাইভে ডেপ্লয় সব মডিউল শেষে একবারে।

### 2026-12-20 — আসন্ন মডিউল ৫: Wholesale & dealer (v1.27.0) ✅
- মালিক: "next" → plan.md §১৪.জ-এর ক্রমে ৫ নম্বর।
- নতুন: মাইগ্রেশন `2026_12_20_140000_create_wholesale_columns`, সার্ভিস `App\Services\Wholesale\Wholesale`, `DealerResource` + `ListDealers`, API `Api\Account\DealerController`, ফ্রন্টএন্ড `AccountDealer`।
- বদল: `PriceCalculator` (ডিলার দাম + ডিলারের সর্বনিম্ন অর্ডার), `OrderService`, `CheckoutController`, `CreateOrder` (সারাংশে ডিলার দাম), `PosService` (দাম + credit limit), `pos.blade.php`, `ProductResource` (Dealer price), `ProductDetailResource` (`dealer`), `OrderResource` (চিহ্ন), `GeneralSettings` (Wholesale সেকশন), `Modules`, `Permissions` (`dealers`), `AdminNavigation`, `Sync\Tables::CLOUD_AUTHORITY`, CSS `.nr-dealer`, ProductPage/CartPage/App/api/types/i18n।
- টেস্ট: পুরো স্যুট ৩৪৯টা পাস। নতুন `WholesaleTest` ৩টা (দামের নিয়ম: মডিউল বন্ধ, min qty, ডিফল্ট %, খুচরার বেশি নয়; আবেদন → স্টাফের খবর → Approve → লগইন করা ডিলারের কোট/অর্ডার/ডিলারের সর্বনিম্ন অর্ডার, অতিথি ডিলারের নম্বরে খুচরা, ফোন অর্ডারে ডিলার দাম, ল্যান্ডিং নয়, Not a dealer; Add dealer + POS দাম + credit limit)। ফ্রন্টএন্ড `tsc` আর oxlint পরিষ্কার।
- **বাকি:** লাইভে ডেপ্লয় সব মডিউল শেষে একবারে। পরের মডিউল ৬. Own delivery riders।

### 2026-12-20 — আসন্ন মডিউল ৪: Helpdesk (v1.26.0) ✅
- মালিক: "next" → plan.md §১৪.জ-এর ক্রমে ৪ নম্বর।
- নতুন: মাইগ্রেশন `2026_12_20_130000_create_helpdesk_tables`, মডেল `Ticket`, `TicketMessage`, সার্ভিস `App\Services\Helpdesk\Helpdesk`, job `SendTicketSms`, `TicketResource` + `ListTickets` + `ViewTicket` (ভিউ `ticket-resource/pages/view-ticket`), API `Api\Account\TicketController`, ফ্রন্টএন্ড `AccountSupport`, `AccountTicket`, `HelpLink`।
- বদল: `Modules` (`helpdesk` তৈরি), `Permissions` (`helpdesk`), `AdminNavigation` (Customers → Helpdesk + খোলা সংখ্যা), `Sync\Tables::ONLINE_ONLY`, `routes/api.php`, CSS `.nr-tk-*` (+ `filament:assets`), App/api/i18n।
- টেস্ট: পুরো স্যুট ৩৪৬টা পাস। নতুন `HelpdeskTest` ৩টা (মডিউল বন্ধ; কাস্টমারের টিকিট + অন্যের অর্ডার নয় + স্টাফের খবর + নোট লুকানো + উত্তর ও SMS + আবার open + অন্য ইউজার 404 + solve/close; স্টাফের ফোন-টিকিট + assign খবর + Late + বন্ধে উত্তর নয়)। ফ্রন্টএন্ড `tsc` আর oxlint পরিষ্কার।
- **বাকি:** লাইভে ডেপ্লয় সব মডিউল শেষে একবারে। পরের মডিউল ৫. Wholesale & dealer।

### 2026-12-20 — আসন্ন মডিউল ৩: Pre-order & subscription (v1.25.0) ✅
- মালিক: "নেক্সট" → plan.md §১৪.জ-এর ক্রমে ৩ নম্বর।
- নতুন: মাইগ্রেশন `2026_12_20_120000_create_preorder_subscription_tables`, মডেল `Subscription`, সার্ভিস `App\Services\Order\PreOrders` আর `App\Services\Subscription\Subscriptions`, কমান্ড `subscriptions:run` (দৈনিক ০৭:০০, ক্লাউড), `SubscriptionResource` + `ListSubscriptions`, API `Api\Account\SubscriptionController` (index/store/update), ফ্রন্টএন্ড `AccountSubscriptions` + `SubscribeBox`।
- বদল: `PriceCalculator` (pre-order লাইন: এরর নয়, `preorder`, অগ্রিম), `OrderService` (`is_preorder`, `subscription_id`), `Order` (source `subscription`, `subscription()`), `Product` (`preorder`, `preorder_ships_on`), `Branches::ONLINE_SOURCES`, `ProductCardResource` (`preorder`), `ProductResource` (Status বক্সে টগল + তারিখ), `GeneralSettings` (Pre-orders সেকশন), `OrderResource`/`ListOrders`/`list-orders`/`view-order` (চিহ্ন, ফিল্টার, নোটিশ), CSS `.nr-pre`, `.nr-od-pre`, `.src-subscription` (+ `filament:assets`), `Modules`, `Permissions`, `AdminNavigation`, `Sync\Tables::ONLINE_ONLY`, `AccountController::order` (`can_subscribe`), ফ্রন্টএন্ড ProductPage/ProductCard/CartPage/AccountPages/App/types/api/i18n।
- `DashboardData::sources()`: নতুন source-এর রং (না থাকলে ড্যাশবোর্ড ভাঙত — পুরো স্যুটে ধরা পড়ে), মডিউল বন্ধ থাকলে সারি লুকানো।
- টেস্ট: পুরো স্যুট ৩৪৩টা পাস। নতুন `PreorderSubscriptionTest` ৩টা (মডিউল বন্ধ/চালু, quote, চেকআউট, ঋণাত্মক স্টক, অ্যাডমিন তালিকা ও পাতা; কাস্টমারের সাবস্ক্রিপশন, দৈনিক রান, দাম, একই দিনে দুবার নয়, বাদ/থামানো/চালু/বাতিল, স্টক শেষ; অ্যাডমিনের New subscription, Order now, বাতিল)। ফ্রন্টএন্ড `tsc` আর oxlint পরিষ্কার।
- **বাকি:** লাইভে ডেপ্লয় সব মডিউল শেষে একবারে। পরের মডিউল ৪. Helpdesk।

### 2026-12-20 — আসন্ন মডিউল ২: Gift cards & vouchers (v1.24.0) ✅
- মালিক: "নেক্সট" → plan.md §১৪.জ-এর ক্রমে ২ নম্বর। আগের সেশনে কোড আধা-লেখা ছিল (commit হয়নি), এই সেশনে দেখে, টেস্ট চালিয়ে আর ডকুমেন্ট লিখে শেষ।
- নতুন: মাইগ্রেশন `2026_12_20_110000_create_gift_cards_table`, মডেল `GiftCard`, সার্ভিস `App\Services\GiftCard\GiftCards` (issue/find/redeem/disable/enable/totals), `GiftCardResource` + `ListGiftCards` (Make gift cards, Use a card for a customer, কার্ড, ফিল্টার, কোড ড্যাশসহ সার্চ), `GiftCardPrintController` + ভিউ `print/gift-cards` (`/admin/gift-cards/print?ids=`), API `POST /api/me/wallet/gift-card` (throttle 5,1), ফ্রন্টএন্ড `GiftCardBox` (Wallet পাতা), POS `giftCardAction`।
- বদল: `Modules` (`gift_cards` তৈরি, NEEDS wallet), `Permissions` (`gift_cards`), `AdminNavigation` (Marketing → Gift cards), `ChartOfAccounts` (2070 `gift_card_liability`), `WalletTransaction::TYPES` (`gift_card`), `Sync\Tables::ONLINE_ONLY` (`gift_cards`), i18n en/bn।
- টেস্ট: `GiftCardTest` ৩টা (মডিউল/অনুমতি, বিক্রি + হিসাব + প্রিন্ট + সার্চ + কাস্টমারের API, ফ্রি ভাউচার + বন্ধ/চালু + কাউন্টারে + মেয়াদ)। ফ্রন্টএন্ড `tsc` আর oxlint পরিষ্কার।
- **বাকি:** লাইভে ডেপ্লয় সব মডিউল শেষে একবারে (মালিকের নির্দেশ)। পরের মডিউল ৩. Pre-order & subscription।

### 2026-12-20 — আসন্ন মডিউল ১: Due book (v1.23.0) ✅
- মালিক: "Coming modules গুলো একে একে করতে হবে" → ক্রমের প্রস্তাব (plan.md §১৪.জ) → "হ্যাঁ, Due book দিয়ে শুরু করেন", "ধাপে ধাপে সব গুলো করেন"। ডেপ্লয় সব শেষে একবারে (মালিকের আগের নির্দেশ), প্রতিটা মডিউল আলাদা commit।
- নতুন: মাইগ্রেশন `2026_12_20_100000_create_due_instalments_table`, মডেল `DueInstalment` (+ `Order::dueInstalments`), সার্ভিস `App\Services\Due\DueBook` (বাকির SQL `dueOrders/perCustomer/customers/totals`, কিস্তি `makePlan/plan/nextInstalment/overdueInstalments`, আদায় `collect` → `PosService::collectDue`, SMS `message/cannotRemind/remind/runAuto`), job `SendDueReminder` (লগ `notification_logs`, template_key `due_reminder`), কমান্ড `due:remind` (দৈনিক ১০:৩০, শুধু ক্লাউড), পাতা `Filament/Pages/DueBook` (`/admin/due-book`) + ভিউ `due-book` ও partial `due-instalments`, MIS `customers.collections`।
- বদল: `Modules` (`due_book` তৈরি; NEEDS নয় — ইনস্টলারের অনলাইন মোডে POS বন্ধ থাকে, তাই `DueBook::on()` POS দেখে), `Permissions` (`due_book`), `AdminNavigation` (Customers → Due book), `Sync\Tables` (`due_instalments` BRANCH, parent orders), CSS `.nr-due-plan`।
- টেস্ট: `DueBookTest` ৪টা (পাতা/অনুমতি/তালিকা/ফিল্টার/সাজানো, আদায় + রিপোর্ট, কিস্তি ও পেমেন্ট, হাতে ও নিজে থেকে SMS + সেটিং); POS/সিঙ্ক/অনুমতি/MIS/ব্যবসার ধরন মিলিয়ে ৪০টা পাস।
- ব্রাউজারে দেখা হয়নি: লোকাল gopickbd-তে POS নেই আর এই কপিতে আসল SMS key আছে, তাই নকল বাকি বানানো হয়নি।

### 2026-12-19 — অটো কলের সার্ভিস ePBX (v1.22.2) ✅
- মালিক: "ePBX দিয়ে শুরু করেন"। ডক: https://epbx.bd/docs/api (মার্কেটিং পাতায় `calls/initiate`, ডকে `calls/verify` — ডকেরটা ডিফল্ট, Settings-এ বদলানো যায়)।
- নতুন `App\Services\AutoCall\EpbxVoiceCaller`: `POST https://epbx.bd/api/v1/calls/verify`, Bearer token; বডি phone_number, is_ivr, custom_text (আমাদের বার্তা), confirm_text, cancel_text, ivr_timeout 10, caller_id, webhook_url = `/api/webhooks/auto-call?ref={কলের id}&token={autocall.webhook_token}` (ePBX webhook সই করে না)। উত্তরে call_id থাকলে `provider_ref` = `epbx-{id}`, না থাকলে `epbx-ref-{id}`।
- বদল: webhook রুট GET + POST; token query-তেও; `ref`; `AutoCallWebhookController::parse()` — confirmed/rejected/pressed_N/NOANSWER/No Response/BUSY/CANCELLED/FAILED/completed; id দিয়ে খোঁজায় আর `provider_ref` লাগে না (token-ই সুরক্ষা)। `AutoCallService::PROVIDERS` + `driver()`; IntegrationSettings-এ `autocall.epbx.token` (secret), `autocall.epbx.url`, `autocall.epbx.caller_id`, Call service `live()`।
- টেস্ট: `AutoCallTest` ১০টা (নতুন ৩টা: Http::fake দিয়ে ePBX কল + GET ফল + ভুলের পরে আবার কল; status নাম; Settings-এর ঘর)। কোনো আসল কল নয়।
- **লাইভ gopickbd (2026-12-20, মালিকের কথায়):** মডিউল `auto_call` চালু (শুধু এটাই বদলেছে), `autocall.provider` = epbx, `autocall.webhook_token` তৈরি (৪০ অক্ষর); `autocall.enabled` খালি, তাই কোনো কল যায় না (`on()` = false)। nokshirong/smartpos365-এ মডিউল বন্ধ।
- **বাকি:** মালিকের ePBX অ্যাকাউন্ট + token → প্রথম কল শুধু মালিকের নম্বরে। ePBX-কে জিজ্ঞাসা: verify-এর উত্তরে call id, callback আবার পাঠায় কিনা, BTRC, caller ID।

### 2026-12-19 — সম্ভাব্য ডুপ্লিকেট অর্ডারের চিহ্ন (v1.22.1) ✅
- মালিকের অনুরোধ: "Duplicate চিহ্ন টাও করে দেন"।
- নতুন `app/Support/DuplicateOrders.php`: একই `phone`, ±৭২ ঘণ্টা, অন্যটা বাতিল/ফেরত নয়, বাইরের অর্ডার Pending/On hold আর POS নয়। তালিকায় এক কোয়েরিতেই (correlated subquery → `dup_nos`, GROUP_CONCAT), সারি প্রতি আলাদা কোয়েরি নয়; `phone` কলামে index আছে।
- বদল: `OrderResource::baseQuery` + Customer কলামের নিচের লাইনে `.nr-dup` চিহ্ন (title-এ নম্বর; সারিটা লিংক, তাই ভেতরে লিংক নয়); `ListOrders` স্ট্যাটাস ফিল্টারে `duplicates`; `view-order.blade.php`-এ `.nr-od-dup` সতর্কবার্তা (লিংকসহ); CSS `admin-theme.css` + `filament:assets`।
- কোনো মাইগ্রেশন নেই, কিছু নিজে থেকে বাতিল হয় না।
- টেস্ট: `OrderListPageTest::test_same_phone_within_three_days_is_marked_possible_duplicate` + অর্ডার-সংক্রান্ত টেস্ট পাস।

### 2026-12-19 — অর্ডার কনফার্মেশনের অটো কল, টেস্ট মোড (v1.22.0) ✅
- মালিকের অনুমোদিত প্ল্যান `plan.md` §৯.ক। মডিউল `auto_call` (ডিফল্ট বন্ধ, Platform owner), দোকানের সুইচ `autocall.enabled`।
- নতুন: মাইগ্রেশন `2026_12_19_100000_create_auto_calls_table` (প্রতিটা চেষ্টা এক সারি; সিংক হয় না), `AutoCall` মডেল, `Services/AutoCall/{AutoCallService, VoiceCaller, TestVoiceCaller}`, `Jobs/PlaceAutoCall` (queue), কমান্ড `autocall:run` (প্রতি মিনিটে, শুধু মূল সাইটে), webhook `POST /api/webhooks/auto-call` (`X-Webhook-Token`, throttle 120/মিনিট), `partials/auto-call-card.blade.php`।
- বদল: `OrderService::place` (commit-এর পরে `schedule()`), `Order::autoCalls/latestAutoCall`, `OrderResource::autoCallLine`, `ViewOrder::simulateAutoCall` (শুধু টেস্ট মোড + orders.edit), `IntegrationSettings` সেকশন (token খালি থাকলে নিজে তৈরি), `Modules::ALL`, `routes/console.php`। "Confirmation calls"-এ স্টাফ না থাকলে "Auto call"।
- নিয়ম: ১ চাপলে Pending → Confirmed (`OrderStatusService`, source `system`); ২/৩ শুধু `order_calls`-এ লগ; না ধরা/ব্যস্ত/ব্যর্থ → আবার কল, শেষে "No answer"; একই ফল দুইবার এলে একবারই কাজ। শাখার নিজের PC থাকলে কল নয় (অর্ডার সেখানে বদলায়)। ফল না এলে ১৫ মিনিট পরে "No answer" (টেস্ট মোডে নয়)।
- টেস্ট: `AutoCallTest` (৭টা); পুরো টেস্ট সেট ৩২৯টা পাস। ব্রাউজারে লোকালে: কার্ড, তালিকার লেখা, Settings, বাটনে চাপলে সাথে সাথে বদল (`wire:key`)।
- **বাকি:** আসল কল সার্ভিস (মালিক বাছাই করবেন) → তার `VoiceCaller` ড্রাইভার + `PROVIDERS`-এ নাম; প্রথম আসল কল শুধু মালিকের নম্বরে।
- লোকাল কপিতে আমার ১৫ ডিসেম্বরের ব্রাউজার-টেস্টের ৩টা SMS জব কিউতে জমে ছিল (লোকালে আসল SMS key আছে) — মুছে দেওয়া হয়েছে। একটা পুরনো ফ্রড-চেক জব ভুলে চলে গিয়েছিল (শুধু Steadfast-এ একটা নম্বরের রেকর্ড দেখা, কোনো মেসেজ নয়)।

### 2026-12-19 — Orders তালিকায় পণ্য আর পরিমাণ, অপশন হিসেবে (v1.21.4) ✅
- মালিক: "1 Item" দেখে বোঝা যায় না কয়টা আর কী পণ্য; আগে শুধু gopickbd-তে চাইলেন, পরে অপশন হিসেবে সব সাইটে।
- সেটিং `general.order_list_products` ('1' = চালু, খালি = বন্ধ): `GeneralSettings` → "Orders list" সেকশন। `OrderResource::showProducts()`/`productsHtml()`; চালু থাকলেই `items` eager load (বাড়তি কোয়েরি নেই)।
- CSS `.nr-ol-prod` (১৬০০/১৪৪০/১৩৬৬px-এ টেবিল পাশে সরে না: ছোট পর্দায় কলাম সরু আর ঘরের ফাঁকা কম)। মোবাইলে টেবিল আগের মতোই পাশে সরে।
- টেস্ট: `OrderListPageTest::test_products_column_is_a_shop_setting_off_by_default` (বন্ধ/চালু/আবার বন্ধ, ×২, ভ্যারিয়েন্ট, "+2 more · 4 pcs total", HTML escape)। মাইগ্রেশন নেই।
- চালু: শুধু gopickbd (মালিকের ইচ্ছা)। nokshirong, smartpos365-এ বন্ধ।
- **পরের কাজ (মালিক অনুমোদিত প্ল্যান):** অর্ডার কনফার্মেশনের অটো কল, `plan.md` §৯.ক।

### 2026-12-15 — ল্যান্ডিং পেজের ছোট ফন্ট (v1.21.3) ✅
- `index.css`-এ `.lp` (LandingShell) Tailwind-এর `--text-*` মাপ ছোট করে; px-এ লেখা মাপগুলো `Sections.tsx`, `OrderForm.tsx`, `LandingThankYou.tsx`-এ। ফর্মের ঘর ১৬px-ই (iOS zoom এড়াতে)।
- ৩৯০px-এ আগের/পরের ছবি মিলিয়ে দেখা। ব্যাকএন্ড বদল নেই, মাইগ্রেশন নেই।

### 2026-12-15 — Orders তালিকা: চোখ → পপ-আপ, Order details আলাদা আইকন (v1.21.2) ✅
- `OrderResource::table()`: `ViewAction` → `quickView` (modal, `filament/partials/order-quick-view.blade.php`, শুধু দেখা; নিচে "Full details" বাটন)। `details` 3-dot থেকে বের হয়ে চোখের পাশে।
- `ViewAction` না থাকলে Filament সারিতে ক্লিকে Edit খোলে, তাই `recordUrl` এখন স্পষ্টভাবে বিস্তারিত পাতায়।
- CSS: `.nr-qv*` (`admin-theme.css`)। টেস্ট: `OrderListPageTest`। ব্রাউজারে ১৪০০ আর ৩৯০px-এ দেখা। মাইগ্রেশন নেই।

### 2026-12-15 — Orders ব্যাজ = Pending কার্ড (v1.21.1) ✅
- ল্যান্ডিং Hero: `sub_title` (নামের নিচে, মাঝখানে, ছোট)। gopickbd-এর Fog Light পেজে নাম → heading, "প্রোডাক্টের বিশেষ বৈশিষ্ট্য:" → sub_title।
- মালিক: মেনুতে ১১ কিন্তু Pending ১০। ব্যাজে On hold যোগ হতো (`AdminNavigation`); এখন শুধু Pending। `DashboardData::todo` আলাদা `on_hold`। তালিকার Livewire বদলে ব্যাজ মেলানো (`list-orders.blade.php`)।

### 2026-12-15 — Processing ধাপ, ল্যান্ডিং পেজের স্লাইডার, Orders তালিকা (v1.21.0) ✅
- **Processing:** আগে এটা কুরিয়ারে পাঠানোর *আগের* ধাপ ছিল আর কেউ ব্যবহার করত না, তাই সবসময় ০। এখন Shipped-এর পরে; `SteadfastDriver::mapStatus` pending/hold/*_approval_pending → Processing (in_review → Shipped-ই), `PathaoDriver` picked…assigned_for_delivery → Processing। কাস্টমারকে বাড়তি মেসেজ যায় না। ট্র্যাকিং পাতা, অ্যাকাউন্ট, স্টেপার (In Transit ধাপের জায়গায়), ফিল্টার, ড্যাশবোর্ড "Ready to ship" মেলানো।
- **মাইগ্রেশন** `2026_12_15_100000_processing_after_shipped_and_hero_images`: কুরিয়ারে যায়নি এমন Processing → Confirmed; Hero-র `image` → `images[]`।
- **ল্যান্ডিং Hero:** `images[]` (১০) + `videos[]` (৩, MP4/WebM, ৫০ MB) + ভিডিও লিংক → `MediaSlider.tsx`। আগে `aspect-[4/3] object-cover`-এ ছবি কাটা পড়ত, আর subheading-এর লাইন জোড়া লেগে যেত — দুটোই ঠিক।
- **Orders তালিকা:** ২৫/৫০/১০০ (Per page দেখা যায়); On hold বার (মেনুর ব্যাজ = Pending + On hold)।
- **মালিকের PC (শাখা BR1):** MySQL চালু হয়ে সাথে সাথে পড়ে যাচ্ছিল। কারণ: MariaDB 10.4.32 চালু হওয়ার পরে `log_error` ফাইল আবার খোলে, আর তার পরের log-এর লাইন `mysql/db.MAI`-তে লেখা হয়। `F:/web/mysql/bin/my.ini`-তে `log_error` বন্ধ + `console`; টেবিল ফেরানো; ৪ বার চালু করে দেখা, নতুন লেখা ঢোকে না। অন্য শাখার XAMPP PC-তেও একই সেটিং দিতে হবে।

### 2026-12-14 — শাখার PC Apache-র sub-folder আর IP দিয়ে (v1.20.2) ✅
- `App\Sync\LocalWeb` (শুধু শাখার PC-তে): ছবির ঠিকানা, কুকির path/secure আর Livewire-এর update/JS ঠিকানা রিকোয়েস্ট থেকে। `SpaController` → `/admin`; Visit Website → মূল সাইট; `install.ps1 -Htdocs -WebPath` (junction)।
- **বাগ:** production-এ `session.secure=true` বলে HTTP-তে IP দিয়ে ঢুকলে লগইন হতো না — এখন রিকোয়েস্ট HTTPS হলেই secure।
- মালিকের PC: `htdocs\smartpos` → `D:\shop\backend\public`। localhost আর IP, দুই ঠিকানাতেই ব্রাউজারে লগইন ফর্ম পরীক্ষা করা (ভুল তথ্যে ঠিক বার্তা)। OfflineSyncTest ১০টা পাস।

### 2026-12-14 — প্রথম শাখার কম্পিউটার বসানো (v1.20.1) ✅
- **smartpos365 লাইভ:** DB ব্যাকআপ → Multi-branch + Offline sync চালু; শাখা "Branch 1" (BR1), নিজের গুদাম, Counter 1, একটা কম্পিউটার। মালিকের PC (`D:\shop`, DB `smartpos365_branch1`, পোর্ট 8080) জোড়া লাগানো।
- **ফল:** ১৭৩ পণ্য, ১৩১ কাস্টমার আর সব ছবি নেমেছে; মূল সাইটে Online, waiting 0, issues 0; অ্যাডমিন, POS, অর্ডার, পণ্য, খরচ পাতা 200। শাখার স্টক ০ (ট্রান্সফার দিয়ে পাঠাতে হবে)।
- **বসানোর সময় ধরা পড়া সমস্যা, ঠিক করা:**
  - `install.ps1`/`update.ps1`: PowerShell 5.1-এ `param()`-এ `$PSScriptRoot` খালি, আর ডিফল্ট ফোল্ডারও এক ধাপ ভুল ছিল।
  - PHP-তে CA তালিকা না থাকলে HTTPS আটকায় (cURL 60) → `resources/certs/cacert.pem` + `Node::httpOptions()` (SSL যাচাই চালুই থাকে)।
  - Administrator ছাড়া Task বানানো যেত না → `Register-ScheduledTask`, `run-hidden.vbs`, `run-scheduler.bat`।
  - পণ্যের ছবি/লোগো নামত না → `App\Sync\Files`।
- **টেস্ট:** OfflineSyncTest + MultiBranchTest ১৫টা পাস। Administrator (SYSTEM) হিসেবে Task বানানোর পথ আর `update.ps1`-এর নতুন অংশ এখনো আসল PC-তে চালিয়ে দেখা হয়নি।
- **জানা সীমা:** শাখার PC-তে আপলোড করা ছবি (যেমন ক্ষতিগ্রস্ত মালের) মূল সাইটে যায় না।

### 2026-12-14 — Offline sync: ধাপ ২–৪ (v1.20.0) ✅
- **মালিক:** "এই কাজ শেষ হলে পরের ধাপ ২-৫ পর্যন্ত শেষ করে লাইভে আপডেট এবং গিটহাবে পুশ"; "এইটাই একটা শাখার কম্পিউটার ধরে কাজ করবে" (এই PC-তে টেস্ট)।
- **লাইভ চেক:** cPanel-এর MySQL-এ TRIGGER অনুমতি নেই → পরিবর্তন অ্যাপে ধরা হয়: সব Eloquent লেখা `App\Sync\SyncBuilder` দিয়ে (Model::$builder, AppServiceProvider), সিংক বন্ধ থাকলে সরাসরি চলে যায়।
- **মাইগ্রেশন** `2026_12_14_100000_create_sync_tables`: `sync_changes`, `sync_devices`, `sync_aliases`, `sync_issues`, `sync_state`; `stock_movements.affects_total`।
- **`App\Sync`:** `Node` (storage/app/sync/node.json — role cloud/local, slot, টোকেন; ID ভাগ `auto_increment_increment=100`), `Tables` (MASTER/SNAPSHOT/SHARED/BRANCH/DUAL, শাখা খোঁজা, নিজে-হিসাব-করা কলাম), `Capture` (পাহারা + নোট), `Changes` (outbox পড়া, ৫ সেকেন্ড lag, coalesce), `Applier` (idempotent বসানো, মালিকানা যাচাই, id/নম্বর মিল হলে issue, কাস্টমার মার্জ, স্টক delta, কাস্টমারের গণনা), `Merger`, `Effects`, `Agent` (pair, bootstrap, push, pull, snapshot), `Cloud` (চালু, PC যোগ, আগেই হিসাবের খাত)।
- **API** `/api/sync/{pair,ping,push,pull,begin,snapshot,stock}` (module:offline_sync, device token, X-Sync-Schema)।
- **কমান্ড:** `sync:pair`, `sync:run` (প্রতি মিনিটে, শুধু শাখার PC), `sync:status`, `sync:backup` (দৈনিক); শাখার PC-তে কুরিয়ার/বাতিল/ব্যাকআপ/মার্কেটপ্লেসের schedule বন্ধ, বাইরের HTTP বন্ধ।
- **নম্বরে শাখার কোড (শুধু PC-তে):** Purchase, Transfer, Stock count, Damage, Return, হিসাবের ভাউচার; অর্ডারে আগে থেকেই।
- **অ্যাডমিন:** Settings → Offline sync (`OfflineSync` পেজ), টপবারে Online/Offline ব্যাজ (PC-তে)।
- **ইনস্টলার:** `deploy/branch-pc/` — install.ps1 (XAMPP, .env, DB, pair, Task Scheduler), start-server.bat, update.ps1, sync-now.bat, backup-now.bat, README-bn.md; release zip-এ যোগ।
- **টেস্ট:** নতুন `OfflineSyncTest` (৮টা) + পুরো স্যুট। **E2E (এই PC-তে, দুই DB, দুই সার্ভার):** pair+bootstrap (১ মিনিট), মূল সাইট বন্ধ অবস্থায় POS বিক্রি ×৩ + খরচ, মূল সাইটে একই ফোনের নতুন কাস্টমার + দাম বদল, নেট ফিরলে সিংক → দুই দিকে অর্ডার/খরচ/হিসাব/স্টক একই, কাস্টমার মার্জ, দাম শাখায়; HO→শাখা ট্রান্সফার Send (ক্লাউড) → Receive (PC) → completed, স্টক দুই দিকে ১৬/২০/৩৬; ০টা issue। E2E-তে পাওয়া ৩টা বাগ ঠিক: PowerShell 5.1-এ BOM, built-in সার্ভার public থেকে, **PC-র নতুন id ক্লাউডের পুরনো id-র সাথে মিলে যাওয়ার ঝুঁকি** (এখন bootstrap-এ AUTO_INCREMENT তোলা + ক্লাউডে id_clash পাহারা)।
- **লাইভে:** কোড আর মাইগ্রেশন তিন সাইটে; মডিউল বন্ধ, node.json নেই → আগের মতো চলে।
- **বাকি (ধাপ ৫):** smartpos365-এ শাখা তৈরি + প্রথম শাখার PC-তে ইনস্টল — মালিকের শাখার নাম/কোড আর PC লাগবে।
- **জানা সীমা:** প্রতি শাখায় একটা সিংক-PC; HO ক্লাউডে; অফলাইনে কুপনের used_count ক্লাউডে দেরিতে মেলে; ওয়ালেট শুধু অনলাইনে; ৬০ দিনের বেশি বন্ধ PC আবার pair।

### 2026-12-13 — Multi-branch মডিউল, Offline Sync-এর ধাপ ১ (v1.19.0) ✅
- **মালিক:** লোকাল + cPanel, নেট না থাকলে লোকালে কাজ, নেট এলে অটো-সিঙ্ক; মাল্টি-ব্রাঞ্চ; মডিউল সিস্টেম + আসন্ন মডিউল; ৫ ধাপে। প্ল্যান ও সিদ্ধান্ত: plan.md §১৪.ছ।
- **মাইগ্রেশন** `2026_12_13_100000_create_branches`: `branches`, `branch_user`, ৮টা টেবিলে `branch_id` (সব পুরনো → HO), ট্রান্সফারে `in_transit`/`sent_at`/`received_by`, `Permissions::sync()`।
- **`App\Support\Branches`:** `filterIds()` (শুধু অ্যাডমিনের লগইন করা স্টাফ; বাছা শাখা → নিজের শাখা → সব), `currentId()` (নতুন রেকর্ড), `withoutFilter()`, `apply()/applyOrders()` (কাঁচা রিপোর্ট query), `stockWarehouses()`, `onlineStock()`, `otherStock()`, `of()` (হিসাবের এন্ট্রির শাখা)।
- **মডেল:** `BelongsToBranch` (Order, PosTerminal, PosSession, Expense, JournalEntry, Employee, Purchase, Warehouse), `ScopedByWarehouse` (StockMovement, StockCount, ProductBatch, StockTransfer from/to), `ScopedByEmployee` (Attendance, LeaveRequest, SalaryAdvance, Payslip)।
- **ফিল্টার ছাড়া:** অর্ডার/হিসাব/পারচেজ/গণনা/ট্রান্সফার/কর্মীর নম্বর, ফ্রড হিস্ট্রি, ডুপ্লিকেট অর্ডার চেক, আগের ঠিকানা, স্ট্যাটাস বদলের lock, Ledger::find, বছর ক্লোজিং, মাসের বেতন, ডিফল্ট গুদাম।
- **স্টক:** অনলাইন (website/landing) → Online (ডিফল্ট) গুদাম; ওয়েবসাইটের in_stock/stock/in-stock ফিল্টার শুধু সেই গুদাম; শাখার অর্ডার শুধু শাখার গুদাম; `PriceCalculator::quote(warehouses:)`।
- **হিসাব:** `Ledger::post` এন্ট্রিতে `branch_id` (উৎস থেকে), `totals()/balance()` শাখা ফিল্টার; `ChartOfAccounts::cashFor()` — শাখার ক্যাশ, POS শিফট/Cash in-out/পেমেন্ট/খরচে।
- **অ্যাডমিন:** BranchResource (Inventory → Branches; নতুন শাখায় গুদাম আর স্টাফ), টপবারে শাখা বাছাই (`POST /admin/branch`), Staff ফর্মে Branches, Expense/Employee/Warehouse ফর্মে Branch, অর্ডার/খরচ/কর্মী/কাউন্টার তালিকায় শাখার কোড, Transfers-এ Send/Receive, POS-এ অন্য শাখার স্টক, শাখার রসিদের ঠিকানা/ফোন, রিপোর্ট (MIS, Sales, POS, Returns, Dashboard) শাখা অনুযায়ী।
- **মডিউল:** `branches` (Inventory লাগে; একাধিক চালু শাখা থাকলে বন্ধ নয়), `offline_sync` (ফেজ ৯) আর ১৪টা আসন্ন ("coming soon")। পার্মিশন: Branches, See all branches।
- টেস্ট: নতুন `MultiBranchTest` + পুরনো স্যুট।
- বাকি (ধাপ ২–৫): সিঙ্কের ভিত্তি, ক্লাউড API, লোকাল এজেন্ট, ইনস্টলার, পাইলট।

### 2026-12-13 — ট্র্যাকিং লিংক কপি বাটন (v1.18.1) ✅
- **মালিক:** "steadfast website e aei tracking no kaz kore na"। যাচাই: Steadfast এখন শুধু নিজের `/tl/<token>` লিংকে ট্র্যাক দেখায়; `SFR…` কোড (সাইটে বা `/tl/<code>`) → 404। আমাদের সেভ করা লিংক (API-র `tracking_link`) সব শিপমেন্টে 200।
- অর্ডার ডিটেইলস (`view-order.blade.php`) — লিংক থাকলে "Copy link" বাটন (`@js` দিয়ে লিংক, Alpine clipboard); CSS `.nr-od-track`, `.nr-od-copy` (`admin-theme.css` + `public/css/app/shop-admin.css`)।
- টেস্ট: `OrderUndoAndReorderTest::test_order_page_has_copy_tracking_link_button`।

### 2026-12-12 — ভুল ডেলিভারি ফেরানো + Reorder (v1.18.0) ✅
- **মালিক:** অর্ডার ১১২ ভুল করে Delivered; আবার Confirmed/Shipped করার উপায়, আর অ্যাডমিন ও কাস্টমার পোর্টালে Reorder।
- **Undo delivery:** `OrderStatusService::undoDelivery($order, SHIPPED|CONFIRMED, reason)` — Delivered/Partial থেকেই; COD settle হলে আটকায়; `delivered_at` (Confirmed হলে `shipped_at`-ও) মোছে; শেষ শিপমেন্ট `is_final` = Confirmed হলে true (নতুন পাঠানো), Shipped হলে false (সিঙ্ক আবার চলে); কাস্টমারের `delivered_orders`/`total_spent` কমে; হিস্ট্রিতে "Delivery undone: কারণ"। ক্যাশব্যাক ফেরত, ভেন্ডরের pending আয় মোছে (paid হলে reverseOrder)। `AccountingObserver` → `AutoPoster::orderDeliveryUndone` (Ledger::reverseFor → আবার ডেলিভারিতে নতুন এন্ট্রি)। `WalletService::cashbackOnDelivered` এখন নেট ক্যাশব্যাক দেখে (আবার ডেলিভারিতে আবার দেয়)।
- **ViewOrder:** Update Status-এ "Undo delivery" (Super admin/Manager); হেডারে "Reorder" → `orders/create?reorder={id}`। অর্ডার ডিটেইলসের স্টেপার এখন `delivered_at` আর বর্তমান স্ট্যাটাস দেখে টিক দেয় (undo-র পরে পুরনো টিক থাকে না)।
- **CreateOrder:** `?reorder=` → ফোন, নাম, ঠিকানা, জেলা/থানা/এরিয়া, ডেলিভারি জোন, পণ্য (`App\Services\Order\Reorder::lines`); বাদ পড়া পণ্যের নোটিশ। জেলা/থানা এখানেও তালিকা থেকে।
- **কাস্টমার:** `GET /api/me/orders/{orderNo}/reorder` → `{items, skipped}` (শুধু নিজের অর্ডার, এখনকার দাম, স্টকে নেই/বন্ধ পণ্য বাদ); React `ReorderButton` (My orders + অর্ডার ডিটেইল) → কার্টে যোগ → `/cart`-এ নোটিশ।
- টেস্ট: নতুন `OrderUndoAndReorderTest` (৫টা) + সংশ্লিষ্ট স্যুট।

### 2026-12-12 — জেলা/থানা মেলানো উন্নত (v1.17.1) ✅
- লাইভে `pathao:locations --now`: gopickbd আর nokshirong — ৬৪ city, ৭৪০ zone (smartpos365-এ Pathao নেই)। সাম্প্রতিক ১২ অর্ডারে ৬টায় জোন নিজে মিলল; Brahmanbaria (Pathao: "B. Baria") মেলেনি, বানানভেদ (khilket, chokbazar, Maniknagar, fotullah/narayangonj) মেলেনি।
- `BdLocations::bestMatch()` — ৩ ধাপ: হুবহু শব্দ → স্পেস ছাড়া → বানানের তফাত ১ (৬–৮ অক্ষর) / ২ (৯+), শব্দ আর পাশাপাশি দুই শব্দ জোড়া ধরে; নামের ব্র্যাকেট বাদ; Pathao-র ভেতরের জোন (lost, On-demand, Pathao Central…) বাদ। `matchZone()` আর `guess()` (জেলা/উপজেলা ফলব্যাক) এটা ব্যবহার করে। alias `brahmanbaria → bbaria`।
- বাংলায় লেখা ঠিকানা Pathao-র ইংরেজি জোনে মেলে না (যেমন "শনির আখড়া") — স্টাফ বাছবে।

### 2026-12-12 — Create Shipment-এ জেলা / থানা / এরিয়া, Pathao + Steadfast (v1.17.0) ✅
- **মালিক:** অর্ডার এডিট পেজে বা Create Shipment পপ-আপে District, Upazila / Thana, Area বাছাই করে সাবমিট → কুরিয়ারে পোস্ট; "শুধু পাঠাও না, স্টেডফাস্ট এর জন্য ও"। প্ল্যান দেখিয়ে অনুমোদন নিয়ে কাজ।
- **তালিকা:** `resources/data/bd-locations.json` — nuhil/bangladesh-geocode (MIT) থেকে ৬৪ জেলা + ৪৯৫ উপজেলা, সাথে হাতে ঢাকা মেট্রোর ৫০ থানা, চট্টগ্রাম মেট্রোর ১৫, Tongi/Fatullah/Siddhirganj (মোট ৫৬৩)। `App\Support\BdLocations`: `districts()`, `upazilas()`, `guess()` (ঠিকানার শব্দ, বাংলা/ইংরেজি; জেলার নাম থাকলে সেই জেলার থানা আগে), `compose()` (ঠিকানার শেষে না-থাকা অংশ), `label()` ("Dhaka · ঢাকা")।
- **পপ-আপ** (`CourierActions::form`): নাম/ফোন/COD/ঠিকানা; Pathao → District/Upazila/Area = Pathao city/zone/area (তালিকা DB-তে ক্যাশ), Steadfast → `sf_district`/`sf_upazila`/`sf_area` + "Address sent to Steadfast" (বদলালে নিজে আপডেট)। `opts()` নামগুলো `CourierManager::send()`-এ দেয় → অর্ডারের district/upazila/area সেভ; Steadfast `recipient_address` = `opts.address` বা `compose()`।
- **আগে-থেকে-পূরণ** `CourierManager::locationDefaults()`: অর্ডারে থাকলে → একই ফোন+একই ঠিকানার আগের অর্ডার → `guess()` → একই ফোনের আগের অর্ডার; Pathao চালু থাকলে `PathaoDriver::matchCity()` (পুরনো বানান: Chittagong, Comilla, Barisal…) আর `matchZone()` (ঠিকানায় zone-এর নাম, না হলে থানার নাম)।
- **Bulk Pathao:** ID না থাকলে `locationDefaults()`; না মিললে "choose District / Thana (send one by one)"।
- **Edit Order:** District/Upazila এখন Select (তালিকার বাইরের পুরনো মানও দেখায়), Area লেখা। `Order::saving` — জেলা/থানা বদলালে পুরনো Pathao ID মুছে যায়।
- **Pathao তালিকা রিফ্রেশ:** `RefreshPathaoLocations` job, `pathao:locations [--now]`, সাপ্তাহিক (শুক্র ৪:৩০), Integrations-এ বাটন।
- টেস্ট: `CourierAndFraudTest` — তালিকা/আন্দাজ/compose, Steadfast পপ-আপ (ঠিকানা "…, Bashabo, Sabujbag, Dhaka"), Pathao মেলানো + bulk; `OrderDetailsPageTest` এডিট ইংরেজি নামে।

### 2026-12-12 — Pathao webhook, Steadfast ট্র্যাকিং লিংক, স্টেপারের In Transit (v1.16.2) ✅
- **Pathao webhook** (মালিক: "যা যা করা লাগবে করো"): `PathaoWebhookController` → `POST /api/webhooks/pathao`। `event=webhook_integration` → 202 + `X-Pathao-Merchant-Webhook-Integration-Secret` হেডার ফেরত (ডেটা বদলায় না); বাকিতে `X-PATHAO-Signature` = সেটিং `courier.pathao.webhook_secret` (hash_equals), না মিললে 401। শিপমেন্ট `consignment_id` বা `merchant_order_id` দিয়ে; স্ট্যাটাস `order_status_slug`/`order_status`/`order.<x>` → `CourierManager::apply()`। Integrations-এ "Pathao webhook secret" + "Pathao integration secret (only if Pathao asks)"। অফিসিয়াল ডক লগইনের পেছনে, তাই ফরম্যাট third-party প্যাকেজ (devrkb21/pathao-laravel) দেখে; সব হিট `courier_logs`-এ।
- **Steadfast ট্র্যাকিং লিংক ভুল** (মালিকের স্ক্রিনশট: "This link is not available"): `SteadfastDriver` `/t/<tracking_code>` বানাত; Steadfast API নিজেই `tracking_link` (`/tl/<token>`) দেয় — এখন সেটা (`trackingLink()` শুধু steadfast.com.bd-র https)। ডেটা মাইগ্রেশন পুরনো শিপমেন্ট লগ থেকে ঠিক করে।
- **স্টেপারে In Transit-এর সময় Delivered-এর পরে** (অর্ডার ১১২: Delivered Dec 9, In Transit Dec 12 — শেষ সিঙ্কের সময়): এখন Delivered-এর পরে হলে পাঠানোর সময়।
- Steadfast webhook URL মালিক Steadfast প্যানেলে বসিয়েছেন (gopickbd)। লাইভে এখনো হিট আসেনি — পরের স্ট্যাটাস বদলে আসবে।

### 2026-12-12 — ছোট হেডার, ছবি আপলোড, শূন্য ছাড়া অর্ডার নম্বর, Pathao v2 রেটিং, সেটিংসে key চেনা (v1.16.1) ✅
- **ডেস্কটপ হেডার ছোট** (মালিক: "এই জাইগা টুকু যত টা মিনিমাইজ করা যায়"): `TopBar.tsx` `sm:py-1`, `sm:text-[13px]`, ভাষার পিল `sm:py-0`; `Header.tsx` সারি `sm:py-2`, লোগো ৬৪→৫২px, সার্চ ৪৬→৪২px, মেনুর লিংক `py-3.5`→`py-2.5`। মোবাইল বদলায়নি।
- **ছবি আপলোডে "This file type is not allowed"** (Canva/AI-র ~২MB PNG): `UploadGuard` প্রথম ১০২৪ বাইটে `<svg`/`<script`/`<html` খুঁজত — XMP/C2PA metadata-তে মিলে আসল ছবি আটকাত। এখন `getimagesize()` সত্যিকারের PNG/JPEG/GIF/WebP চিনলে (আর MIME মিললে) লেখা খোঁজা হয় না; আটকালে `security` লগে কারণ। SVG/HTML/মুখোশ-পরা ফাইল আগের মতোই আটকায় (`SecurityHardeningTest`)।
- **অর্ডার নম্বর শূন্য ছাড়া** (মালিক: "0 dorkar nai serially 1 theke"): `OrderNumberGenerator` → `PREFIX-YYMMDD-N` (GP-261212-1)। শেষ নম্বর সংখ্যা হিসেবে (MAX), পুরনো `-0004` ধাঁচ থেকেও ক্রম চলে। General settings-এর উদাহরণ `-1`।
- **Pathao ফ্রড চেক v2:** Pathao এখন `show_count:false` + `customer_rating` (যেমন `excellent_customer`) দেয়, সংখ্যা নয় — `PathaoDriver` রেটিং রাখে (`rating`), Customer Information-এ দেখায়; সংখ্যা কোথাও না থাকলে ঝুঁকির রেটিং (risk/fraud/bad/poor) → `caution` (On hold নয়)। লাইভে Pathao লগইন এখন সফল (মালিক key ঠিক করেছেন)।
- **Settings → Integrations-এ চোখের বাটন ফাঁকা দেখাত:** সেভ করা key ব্রাউজারে যায় না (ইচ্ছাকৃত)। এখন "✓ Saved · ends with …abcd" (পাসওয়ার্ড বাদে) + "(hidden for safety)"।
- **অ্যাডমিন কমপ্যাক্ট** (মালিক: "prottek page e gap gula komaile … total order 119 niche na aisa samne"): `admin-theme.css`-এর শেষে `@media (min-width:701px)` ব্লক — `.fi-main` প্যাডিং, পেজ হেডার, `.nr-ol-stat` লেবেল+সংখ্যা এক লাইনে, `.nr-stat`/`.nr-card`/`.nr-hero` ছোট, `.nr-table` আর Filament `.fi-ta-*` সেলের প্যাডিং, ফর্ম সেকশনের গ্যাপ। Orders সারি ~৬০→৪৮px। মোবাইল (≤৭০০px) বদলায়নি। লোকালে Orders/Products/Customers/Dashboard স্ক্রিনশটে যাচাই।
- **পুরনো টেস্ট:** `AdminAccessTest::test_customer_cannot_open_admin_panel` v1.15.2-এর আচরণে (লগআউট → `/admin/login`) আপডেট। পুরো স্যুট (v1.16.0): ২৮৯-এর মধ্যে ২৮৮ পাস, ফেল ছিল শুধু এটা।
- Steadfast webhook token মালিক বসিয়েছেন (লাইভে যাচাই: সেট আছে, token ছাড়া POST → 401); Steadfast প্যানেলে URL + token বসানো বাকি।

### 2026-12-12 — ফ্রড চেকে Steadfast + Pathao, অর্ডার ডিটেইলসে কুরিয়ার রেকর্ড (v1.16.0) ✅
- মালিক: "ফ্রড চেকিং Steadfast ও পাঠাও ২ টা দিয়েই হবে"। আগে শুধু Pathao + নিজস্ব হিস্ট্রি ছিল (Steadfast-এর API তখন পাওয়া যায়নি)।
  - `SteadfastDriver::customerSuccess()` → `GET /fraud_check/score/{phone}`। `parseScore()`: delivered_count/cancelled_count থাকলে সেটা; null হলে delivery/cancellation ratio × volume_range থেকে আনুমানিক (`estimated`); `total_reports` → `reports`। ভুল/429 হলে সোর্স ব্যর্থ, বাকিগুলো দিয়ে ফলাফল।
  - `FraudCheckService`: Pathao আর Steadfast একই লুপে (যেটার key দেয়া আছে)। Integrations → Fraud check-এর বিবরণ বদলানো।
  - সূত্র: Steadfast-এর Laravel প্যাকেজ আর একটা SDK-এর README (অফিসিয়াল Postman ডক সরাসরি পড়া হয়নি)। লাইভ key দিয়ে প্রথম আসল চেকের পরে `courier_logs` (action `fraud`) দেখে উত্তরের ঘর মিলিয়ে নিতে হবে।
- মালিক: অর্ডার ডিটেইলসের Customer Information-এ ফ্রড তথ্য নিজে থেকে — কতটা ডেলিভারি, কতটা ক্যান্সেল, রেশিও।
  - `view-order.blade.php`: "Courier record" বক্স — Total / Delivered / Cancelled / Success %, রঙিন বার, প্রতিটা সোর্সের লাইন (Pathao, Steadfast, This shop; `~` = আনুমানিক, fraud report, "couldn't check"), Re-check। CSS `.nr-od-fraud` (`admin-theme.css`)।
  - `ViewOrder::autoFraudCheck()`: অর্ডারে চেক না থাকলে — ক্যাশ থাকলে সাথে সাথে লাগায় (API ছাড়া), নইলে `RunFraudCheck($id, actions: false)` queue-তে (১০ মিনিটে একবার), বক্সে `wire:poll.15s`। পুরনো অর্ডার দেখলে On hold/অগ্রিম হয় না।
- টেস্ট: `CourierAndFraudTest` ১৩টা (নতুন ৩টা: দুই সোর্স একসাথে, আনুমানিক + 429, অর্ডার ডিটেইলসে অটো রেকর্ড)। পুরনো দুটো টেস্টে Steadfast fake ঠিক করা — Laravel মিলে-যাওয়া সব stub চালায়, তাই `'*'` sequence ফ্রড চেকের GET-এও খরচ হত।

### 2026-12-11 — হিরো স্লাইডার আবার পুরো চওড়া, পাশে কিনারার রং (v1.15.15) ✅
- মালিক: "স্লাইডার গুলা সাইডে ছোট হয়ে আছে" (v1.15.13-এর ১২০০px সীমা)।
- `HeroSlider.tsx`: শুধু-ছবি ব্যানারের ট্র্যাক `aspect-[1200/378] max-h-[390px] w-full` — পুরো চওড়া, উচ্চতা সর্বোচ্চ ৩৯০px (`w-full` না দিলে aspect-ratio + max-height চওড়াও কমিয়ে দেয়)। ছবি `object-contain` (কাটা পড়ে না); চওড়া স্ক্রিনে দুই পাশে `edgeBackground()` — canvas-এ ছবির বাঁ/ডান কিনারার রং উপর→নিচে মেপে দুটো খাড়া gradient। অন্য ডোমেইনের ছবিতে canvas আটকালে সাধারণ ব্যাকগ্রাউন্ড।
- লাইভে মাপা: ১৯২০px → ১৮০৮×৩৯০, ১৬০০px → ১৫০৪×৩৯০, ১২৮০px → ১২০৩×৩৭৯ (পুরো ছবি), ৩৯৩px → ৩৬১×১১৪। প্রথম স্ক্রিনে প্রোডাক্ট দেখা যায়। ঝাপসা-ছবির পাশ চেষ্টা করে বাদ (ধূসর দেখাত)।

### 2026-12-11 — লোডের সময় SEO লেখার ঝলক বন্ধ (v1.15.14) ✅
- মালিক: "homepage load er time a ki jeno age dekhai tarpor site asche"। কারণ: `SeoSnapshot` সার্ভার থেকে `#root`-এর ভেতরে সাদামাটা লেখা + ছবির তালিকা পাঠায়, React চালুর আগে সেটা দেখা যেত।
- `frontend/src/index.css`: `.seo-snapshot` এখন visually-hidden (sr-only ধাঁচ) — HTML-এ থাকে, ক্রলার পড়ে, দর্শক দেখে না। সব পেজে (প্রোডাক্ট, ক্যাটাগরি) একই সমাধান। CSS `<head>`-এ, তাই প্রথম paint-এর আগেই প্রযোজ্য।

### 2026-12-11 — ডেস্কটপে হিরো ছোট + Orders-এ Pending কার্ড (v1.15.13) ✅
- মালিক: ডেস্কটপে হিরো ব্যানার পুরো প্রথম স্ক্রিন নিয়ে নেয়, কোনো প্রোডাক্ট দেখা যায় না। কারণ: Full width লেআউটে ১২০০×৩৭৮ অনুপাতের ব্যানার ১৫০০px+ চওড়া হয়ে ~৪৮০px উঁচু হয়।
  - `HeroSlider.tsx`: শুধু-ছবি ব্যানার সর্বোচ্চ ১২০০px চওড়া, মাঝখানে (ছবির আসল মাপ, কাটা পড়ে না) → উচ্চতা সর্বোচ্চ ~৩৭৮px। লেখাওয়ালা হিরো `md:h-[430px]` → `md:h-[360px]`।
- মালিক: Orders পেজে Total Orders-এর পাশে "Pending" কার্ড, নতুন অর্ডার সেখানে থাকবে, কনফার্ম করলে Confirmed-এ যাবে।
  - `ListOrders::statusCounts()`-এ `pending`; `list-orders.blade.php`-এ Total-এর পরে Pending কার্ড (amber, ঘড়ি আইকন), চাপলে `status=pending` ফিল্টার। ৭টা কার্ড: `--nr-cols:7`, ১২৮০px-এর নিচে ৪ কলাম (`.is-7`), `admin-theme.css`।
  - নতুন অর্ডার আগে থেকেই `pending` status-এ তৈরি হয় (`OrderService`), তাই লজিক বদলায়নি।
- টেস্ট: `OrderListPageTest` (নতুন `test_pending_card_counts_new_orders_and_filters`) + `AdminOrderTest` — ৯টা পাস।

### 2026-12-11 — নিউজলেটার আইকন + লেখা এক লাইনে (v1.15.12) ✅
- মালিক: "আইকোন টাও লিখার লাইনে করেন ... জাইগা বেশি নেয়া যাবে না"। `Newsletter.tsx`: আইকন + `<p>` এক `flex` সারিতে, `min()` দিয়ে ফন্ট/আইকনের সর্বোচ্চ মাপ। ৩৬০/৩৯৩/৬৩৯/১২৮০px-এ en/bn মেপে দেখা — এক লাইন, কোথাও বেরোয় না।

### 2026-12-11 — নিউজলেটারের শিরোনাম মোবাইলে এক লাইনে (v1.15.11) ✅
- মালিক: মোবাইলে শিরোনাম ২ লাইনে যায়, ছোট করে ১ লাইনে; তিনটা সাইটে + GitHub। `Newsletter.tsx`: `w-full text-[3.2vw] whitespace-nowrap sm:w-auto sm:text-xl`। ৩৬০/৩৯৩px-এ en/bn মেপে দেখা — overflow নেই।

### 2026-12-11 — ফুটারের কপিরাইট + Developed by (v1.15.10) ✅
- মালিক: "© [year] [Company_Name]. All rights reserved. Developed by Sync & Solutions IT", মোবাইলেও দেখা যাবে; তিনটা সাইটে + GitHub।
- config `app.developed_by` (env `APP_DEVELOPED_BY`), `Brand::forApi()`-এ `developed_by`, `Footer.tsx` কপিরাইট লাইন (মোবাইলে `pb-20`)। About খালি হলে tagline (আগের কোডের ডিফল্ট লেখা ছিল কাপড়ের দোকানের)। ইমেইল আইকন `shrink-0`। টেস্ট `FooterPagesTest` পাস।

### 2026-12-11 — মোবাইল ফুটার (v1.15.9) ✅
- মালিক (নমুনা ছবি): মোবাইলে ফুটার এভাবে — লোগোর পাশে লেখা, নিচে সোশ্যাল, Important Links | Customer Service পাশাপাশি। `Footer.tsx`: base `grid-cols-2`, ব্র্যান্ড ব্লক `col-span-2` + `flex-row`, ছোট লেখা/ফাঁক।

### 2026-12-11 — nokshirong + smartpos365: মোবাইলে ৩ কলাম (সেটিং) ✅
- মালিক: "দুটো সাইট ঠিক করে দেন"। লাইভ DB-তে `theme.mobile_cols` = `3` (Settings → Theme-এর মতোই, `SettingsRepository::set`), cache পরিষ্কার; `<html data-mcols="3">`। কোডে বদল নেই।

### 2026-12-11 — মোবাইলে ক্যাটাগরি এক লাইনে (v1.15.8) ✅
- মালিক: "করেন" (প্রথম স্ক্রিনে পণ্য আনতে)। সেকশন বন্ধ না করে `CategoryTiles` মোবাইলে `flex overflow-x-auto` + `w-[88px]` টাইল; `SectionHeading center` মোবাইলে ছোট; হিরো শিরোনাম `text-[17px]`। তিনটা সাইটে।

### 2026-12-11 — মোবাইলে লেখাওয়ালা হিরো ব্যানার ছোট (v1.15.7) ✅
- মালিক: nokshirong/smartpos365-এ মোবাইলে প্রথম স্ক্রিনে পণ্য নেই, কারণ লেখাওয়ালা ব্যানার লম্বা → উপায় ১ (কোডে ছোট) + তিনটা সাইটে।
- `HeroSlider` TextSlide: ছবি absolute ডানে, গ্রেডিয়েন্ট সব স্ক্রিনে, লেখা `max-w-[62%]`, subtitle `hidden sm:block`, slider `h-[190px] sm:h-[300px] md:h-[430px]`।

### 2026-12-11 — gopickbd: মোবাইলের উপরের অংশ ছোট (v1.15.6) ✅
- মালিক (মোবাইল স্ক্রিনশট): সার্চ বক্স, ট্রাস্টের ৪টা লেখা, উপরের "Home delivery all over Bangladesh" অনেক জায়গা নেয়; ছোট করলে প্রথম স্ক্রিনেই ৩-৪টা পণ্য দেখা যাবে।
- `TopBar`, `Header` (SearchBox h-10), `HeroSlider` (pt), `Sections` (TrustStrip, SectionHeading, Popular ট্যাব overflow-x-auto) — শুধু `sm`/`md`-এর নিচে।

### 2026-12-11 — ট্রাস্ট স্ট্রিপ এক লাইনে (v1.15.5) ✅
- মালিক (স্ক্রিনশট): "Aei 4ta ektu choto kore 1 line w kore diyen"। `TrustStrip`: `grid-cols-4` সব স্ক্রিনে, ছোট আইকন/লেখা, মাঝে বর্ডার। gopickbd, nokshirong, smartpos365 তিনটাতেই।

### 2026-12-11 — gopickbd: Popular Products মোবাইলে সব + View all (v1.15.4) ✅
- মালিক (মোবাইল স্ক্রিনশট): সব পণ্য হোমপেজে নেই, পরের পেজে যাওয়ার বা আরো দেখার অপশন নেই। কারণ: সাইটে ১০টা পণ্য (সব Featured), Popular ১০টাই পায়, কিন্তু মোবাইলে প্রথম ৬টা (`hidden lg:block`), আর এই সেকশনে View all ছিল না।
- ফিক্স: `PopularProducts` → `ProductGrid mobileAll` + নিচে "View all products" বাটন (`/products` বা `/category/{tab}`)। i18n `home.view_all_products`।

### 2026-12-10 — gopickbd: Cancellations ব্যাজ যায় না (v1.15.3) ✅
- মালিক: মেন্যুর Cancellations-এর লাল "1" যায় না। কারণ: ব্যাজ = follow_up `new`। এখন `seen_at` (নতুন কলাম) null-এর সংখ্যা; `ListOrderCancellations::mount()` পেজ খুললে seen_at বসায়।
- মাইগ্রেশন `2026_12_10_120000_add_seen_at_to_order_cancellations`। টেস্ট `OrderCancellationTest` পাস।

### 2026-12-10 — gopickbd: অ্যাডমিন লগইন হচ্ছিল না (v1.15.2) ✅
- মালিক: "admin panel login hocche na"। লাইভ access log: একটা ব্রাউজারে `/admin` → 403; ওই ব্রাউজারে ওয়েবসাইটে কাস্টমার অ্যাকাউন্টে লগইন (একই web সেশন) — Filament `canAccessPanel` false → 403, লগইন পেজ আসে না।
- ফিক্স: `App\Http\Middleware\PanelAuthenticate` (Filament `Authenticate` subclass) দুই প্যানেলের authMiddleware-এ; কাস্টমার হলে লগআউট + সেশন invalidate → লগইন পেজ। আলাদা middleware হিসেবে দিলে Laravel-এর middleware priority Authenticate-কে আগে নিয়ে যায়, তাই subclass।
- টেস্ট: `AdminLoginWithCustomerSessionTest` (২টা) + `OrderCancellationTest` পাস।

### 2026-12-10 — gopickbd: অর্ডার বাতিলে OTP (v1.15.1) ✅
- মালিক: সিকিউর না করলে যে কেউ বাতিল করতে পারে — অর্ডারের নম্বরে OTP যাবে, কোড দিলে তবেই বাতিল।
- `CustomerCancellation::sendOtp()` (বাতিলযোগ্য হলে অর্ডারের `phone`-এ OTP, purpose `cancel`), `cancel(..., $otp)` কোড যাচাই করে; `rules()`-এ `otp` digits:6; `maskPhone()`। রুট `orders/{no}/cancel/otp`, `me/orders/{no}/cancel/otp` (throttle:otp)। অ্যাকাউন্ট থেকেও OTP লাগে (অর্ডারের নম্বরে)।
- ফ্রন্টএন্ড `CancelOrderBox`: দুই ধাপ (কারণ → কোড পাঠান → কোড দিয়ে নিশ্চিত), ৬০s পরে আবার পাঠানো।
- মাইগ্রেশন `2026_12_10_100000_add_cancel_purpose_to_otp_codes`। টেস্ট: `OrderCancellationTest` OTP ফ্লোসহ, `AccountTest` পাস।

### 2026-12-09 — gopickbd: কাস্টমারের নিজে অর্ডার বাতিল + এক বক্সে ট্র্যাকিং (v1.15.0) ✅
- মালিক: ফুটারে "order cancellation" অপশন (গেস্ট অর্ডার নম্বর + মোবাইল দিয়ে, অ্যাকাউন্ট থাকলে My Orders থেকে), কারণ বাধ্যতামূলক, কনফার্মের পরে নয়; অ্যাডমিনে তারিখ অনুযায়ী তালিকা আর কল/SMS-এর রেকর্ড। সাথে: Track Order-এ দুই বক্সের বদলে এক বক্স।
- নিরাপত্তার সিদ্ধান্ত: এক বক্সে (শুধু নম্বর/শুধু মোবাইল) খুঁজলে ব্যক্তিগত তথ্য নয়; বাতিলে মোবাইল মিলতে হয়; আগাম টাকা থাকলে অনলাইনে বাতিল নয় (রিফান্ড)।
- নতুন: `order_cancellations` টেবিল, `CustomerCancellation` সার্ভিস, `OrderCancellationResource`, `CancelOrderBox.tsx`, `/cancel-order` রুট।
- শিক্ষা: Filament closure-এ প্যারামিটারের নাম `$query` হতে হয় (`$q` দিলে খালি Builder → পেজ ভেঙে যায়)।

### 2026-12-09 — gopickbd: পেজের দুই ভাষার লেখা, Meta test code (ডাটা) ✅
- পুরনো সাইট থেকে আনা Privacy/Terms/Contact-এর বাংলা লেখা English ঘরে ছিল, HTML এলোমেলো (`</p>` ছাড়া `<p>`, খালি `<h1>`)। লাইভে: বাংলা লেখা পরিষ্কার করে bn-এ, নতুন English অনুবাদ en-এ; About-এর English লেখা। DB ব্যাকআপ `gopickbd_app_before_pages.sql.gz`। IndexNow নিজে থেকে পাঠিয়েছে।
- `marketing.capi_test_code` মোছা হলো — থাকলে আসল CAPI ইভেন্ট শুধু Test Events-এ যায়।

### 2026-12-09 — gopickbd: ফুটারের পেজ 404 (v1.14.11) ✅
- মালিক: ফুটারের পেজগুলো 404। কারণ: ফুটারে slug কোডে বাঁধা, লাইভের পেজ (পুরনো সাইট থেকে আনা) `about`, `privacy`, `terms`, `return-refund-policy`, `contact`। এখন লিংক অ্যাডমিনের চালু পেজ থেকে; About-এর English খালি ছিল → বাংলা দেখায়। ব্রাউজারে যাচাই: সব লিংক ঠিক, সব 200।

### 2026-12-09 — gopickbd: OTP SMS টেমপ্লেট (v1.14.10) ✅
- মালিক: OTP SMS-এ "GoPick BD" পাশাপাশি দুবার, আর টেমপ্লেট এডিটের অপশন নেই।
- কারণ: আমাদের লেখায় নাম একবার; দ্বিতীয়টা GreenWeb (নন-মাস্কিং) নিজে বসায়। OTP-কে Message templates-এ আনা হলো (`OtpService::message()`), লাইভে `{site}` বাদ। টেস্ট `AccountTest::test_otp_sms_text_comes_from_admin_template`।

### 2026-12-09 — gopickbd: IndexNow, মোবাইলে ৩ কলাম, OTP, অর্ডার বাটন (v1.14.9) ✅
- মালিক: Bing-এ সাইট যোগ; মোবাইলে মাত্র ২টা প্রোডাক্ট (৪-৫টা চাইলেন); OTP যাচ্ছে না (GreenWeb টোকেন দিলেন); WhatsApp অর্ডার বাটন অন/অফ; 01717589069-এ OTP পাঠাতে বললেন।
- IndexNow: `Services/Seo/IndexNow`, `Jobs/SubmitIndexNow`, `Observers/IndexNowObserver` (created/updated আলাদা — `wasRecentlyCreated` পরের save-এও true থাকে), `SeoController::indexNowKey`, কমান্ড `seo:indexnow`। লাইভে ৪২টা URL পাঠানো।
- মোবাইল: ৪-৫ কলামে কার্ড খুব ছোট হয়ে পড়া যায় না, তাই ৩টা ছোট কার্ড — অ্যাডমিন থেকে ২/৩।
- OTP: আসল কারণ — লাইভে কাস্টমার অ্যাকাউন্ট ০টা, আর লগইনের OTP শুধু অ্যাকাউন্টে যেত (টোকেন ঠিক ছিল)। এখন OTP দিয়েই অ্যাকাউন্ট। মালিকের অনুরোধে 01717589069-এ লগইন OTP পাঠানো হয়েছে।
- টেস্ট নোট: দুটো `artisan test` একসাথে চালালে একই টেস্ট DB-তে সংঘর্ষ হয় — একটা একটা করে চালাতে হবে।

### 2026-12-09 — gopickbd: বাকি ৯টা প্রোডাক্টের নিজস্ব লেখা (v1.14.8) ✅
- মালিক: "baki product gulo o thik koren"।
- স্ক্রিপ্ট দিয়ে ৯টা প্রোডাক্ট (লোকালে আগে, তারপর লাইভে, আগে ব্যাকআপ): en/bn বিবরণ, বাংলা নাম, SEO টাইটেল/বিবরণ (টাইটেল ≤৬০, বিবরণ ≤১৫৫), ছবির alt। শুধু আগের বিবরণ আর ছবিতে থাকা তথ্য; নতুন স্পেসিফিকেশন বানানো হয়নি।
- কোড: `index.css`-এ `.prose-rich` টেবিল স্টাইল।

### 2026-12-09 — gopickbd: রিটার্ন পলিসি schema + Daraz তুলনায় প্রোডাক্ট ঠিক (v1.14.7) ✅
- মালিক: Search Console কোড, Facebook ডোমেইন কোড, রিটার্ন ২ দিন; তারপর Daraz-এর Police LED Shoulder Light পেজ বিশ্লেষণ করে আমাদের একই প্রোডাক্ট ঠিক করতে বললেন।
- যাচাই কোড দুটো আর রিটার্ন ২ দিন লাইভ সেটিং-এ আগেই ছিল; মেটা ট্যাগ পেজে আসছে নিশ্চিত।
- কোড: `MetaInjector::returnPolicySchema()` (OnlineStore + Offer), `SeoSnapshot`-এ ছবির alt; টেস্ট `SeoAuditFixesTest` (৫টা পাস)।
- ডেটা (ব্যাকআপ `gopickbd_app_before_v1147.sql.gz`, `gopickbd_app_before_shoulder.sql.gz`): রিটার্ন পলিসি পেজ নতুন করে; শোল্ডার লাইটের বিবরণ/নাম/SEO/alt।
- Daraz-এর পেজে: টাইটেল = পুরো নাম + "| Daraz.com.bd", meta description = পুরো বিবরণ (খুব লম্বা), Product schema (brand "No Brand", AggregateOffer, রিটার্ন "NotPermitted"), খালি breadcrumb, রিভিউ নেই। ওদের মূল শক্তি ডোমেইনের জোর। আমাদের বিবরণ হুবহু ওদের মতো ছিল — এটাই সবচেয়ে বড় সমস্যা ছিল, ঠিক করা হয়েছে।

### 2026-12-09 — gopickbd: SEO ফলো-আপ (v1.14.6) ✅
- মালিক: "za za kora lagbe koro" → SEO অডিটের বাকি কাজ যা নিজে করা যায়।
- **ডেটা স্ক্রিপ্ট (লোকালে আগে, তারপর লাইভে; ব্যাকআপ `gopickbd_app_before_v1146.sql.gz`):** ক্যাটাগরি `rain-gear`, `torch-lights` (প্রোডাক্ট সরানো, SEO টাইটেল/বিবরণ en+bn, ছবি, হোমে); `watch` বন্ধ; ব্যানার ৪ আর ৬-এর লিংক; ৫টা ব্র্যান্ড; ছবি ছোট করা (`opt/` ফোল্ডারে নতুন JPEG, আসল অক্ষত; প্রোডাক্ট 800px q80, ব্যানার 2000px q82, লোগো 512px PNG, favicon 192px)।
- **কোড:** `HomePage.tsx` লোডার `min-h-[100svh]` (CLS)।
- **লাইভ মাপ (Chrome, হোমপেজ):** LCP ডেস্কটপ ~1.5s / মোবাইল ~1.0s, CLS 0.006 / 0.058, মোট ~2.6 MB (আগে 3.6 MB, CLS 0.29/0.42)।
- **ডেপ্লয়ের সময় ঘটনা:** Windows-এ `tar` "C:" পাথকে রিমোট ধরে ব্যর্থ হয়েছিল, স্ক্রিপ্ট আগেই `public/app` মুছে ফেলায় কয়েক সেকেন্ড সাইটের JS ছিল না; `app.prev` থেকে সাথে সাথে ফেরত। শিক্ষা: `tar --force-local`, আর পুরনো ফোল্ডার না মুছে উপরে এক্সট্র্যাক্ট।
- **মালিকের হাতে বাকি:** Search Console যাচাই কোড, Google Business Profile ও রিভিউ, Facebook ডোমেইন যাচাই, Pathao-র সঠিক credential, রিটার্ন পলিসির দিন।

### 2026-12-09 — gopickbd: SEO অডিট আর ফিক্স (v1.14.5) ✅
- **মালিক:** "ekhn seo korte hobe, joto gulo skill ache ar agent ache sob gulo kaje lagiye seo kore daw", "Claude SEO skill kew kaje lagaw"।
- **অডিট:** seo-audit skill + ১৪টা SEO agent (technical, content, schema, sitemap, performance, visual, geo, agentic, cluster, sxo, ecommerce, local, images, backlinks)। performance agent সেশন বন্ধ হওয়ায় শেষ হয়নি; বাকিদের রিপোর্ট রিপোর বাইরে `gopickbd-seo/gopickbd.com-audit/` (commit হয় না)।
- **মূল সমস্যা:** সার্ভার HTML-এ body খালি; অজানা URL-এ 200 (soft 404); http/www রিডাইরেক্ট নেই; `/bn` পেজে ইংরেজি টাইটেল; লম্বা টাইটেল/বিবরণ; schema অসম্পূর্ণ; llms.txt নেই।
- **কোড:** `SeoSnapshot` (নতুন), `MetaInjector` (টাইটেল, বিবরণ, 404/noindex, schema), `SpaController` (স্ন্যাপশট, 404, `/en` রিডাইরেক্ট), `SeoController` (sitemap, robots, llms), middleware `CanonicalHost`, `IntegrationSettings` (হোমপেজের Google টাইটেল), `CatalogController::home` (`title`), `HomePage.tsx` (sr-only H1), `Header.tsx` (aria-label), `index.css` (`.seo-snapshot`)।
- **ডেটা (লাইভে স্ক্রিপ্টে):** content agent-এর প্রস্তাব থেকে প্রোডাক্ট/ক্যাটাগরির `seo_title`/`seo_description` (en+bn), ক্যাটাগরি/পেজের বাংলা নাম, `seo.home_*`। যাচাই না করা দাবি ("We reply to every message") বাদ।
- **মালিকের সিদ্ধান্ত লাগবে:** নতুন ক্যাটাগরি (Rain gear, Torch & lights) আর ভুল জায়গার প্রোডাক্ট সরানো (লেজার পয়েন্টার Watch-এ); ছবি ছোট করা (প্রোডাক্টের ছবি ১.৫–২.৯ MB PNG); রিটার্ন পলিসির দিনসংখ্যা (schema-র জন্য); Google Search Console যাচাই আর sitemap জমা; Google Business Profile; সোশ্যাল প্রোফাইল।

### 2026-12-09 — gopickbd: ওয়েবসাইট Boxed / Full width, প্রিন্টে Powered by বন্ধ (v1.14.4) ✅
- **মালিক:** "website ta box style a ache, client chacche eita full width korte", "admin panel a system kore den, chaile box style kora jabe or full width kora jabe", "protita report & invoice theke powered by Sync & Solutions IT bad den"।
- **কোড:**
  - `ThemeColors::LAYOUT` (`theme.layout`) আর `fullWidth()`; Settings → Theme-এ "Website layout" রেডিও।
  - `SpaController` full হলে `<html data-layout="full">` বসায়।
  - `frontend/src/index.css`-এ `@custom-variant wide` আর full-এর `.container-x` নিয়ম; গ্রিডে `wide:xl:` / `wide:2xl:` কলাম।
- **লাইভ (gopickbd):**
  - `theme.layout=full`।
  - `.env`-এ `APP_POWERED_BY=` খালি। কোডের ডিফল্ট আগের মতো, অন্য ক্লায়েন্টের প্রিন্টে লেখাটা থাকে।

### 2026-12-09 — gopickbd: চেকআউট বন্ধ ছিল, ফিক্স (v1.14.3) ✅
- **মালিক:** "অর্ডার পেজ এ কি সমস্যা? চেক করে ফিক্সড করেন"।
- **পাওয়া গেল:** লাইভ চেকআউট আর ল্যান্ডিং পেজে "Online ordering is not available right now"। কারণ লাইভে দুটো ডেলিভারি জোনই `is_active=0` ছিল: সিডার জোন বন্ধ রাখে, আর ইমপোর্ট শুধু চার্জ বসিয়েছিল। ফলে 2026-12-08-এ সুইচের পর থেকে অনলাইন অর্ডার বন্ধ ছিল।
- **লাইভ ফিক্স (ডেটা):** চার্জ থাকা জোন দুটো চালু করা হয়েছে (ঢাকার ভিতরে ৳৭০, বাইরে ৳১৩০)। চেকআউট আর `/lp/...` ফর্মে এলাকা আর চার্জ দেখা গেছে; অর্ডার জমা দেয়া হয়নি।
- **কোড:** `ImportLegacyShop` চার্জ বসালে জোনও চালু করে; `resources/views/filament/pages/dashboard.blade.php`-এ "Online ordering is closed" সতর্কবার্তা।
- **লগে আরো পাওয়া (অর্ডার পেজ নয়):**
  - Pathao token প্রতি ৩০ মিনিটে ব্যর্থ ("The user credentials were incorrect")। পুরনো সাইট থেকে আনা Pathao username/password ভুল বা বদলে গেছে, মালিককে ঠিকটা দিতে হবে।
  - প্রোডাক্ট আছে এমন ক্যাটাগরি ডিলিট করতে গিয়ে ৩ বার FK এরর (2026-12-08 23:54)।
- **টেস্ট:** নিচে "টেস্ট" ঘরে।

### 2026-12-08 — gopickbd: হিরো স্লাইডার, ব্যানার, ল্যান্ডিং পেজ (v1.14.2) ✅
- **মালিকের নির্দেশ:** স্লাইডার সুন্দর করা আর একই রকম আরো ব্যানার; প্রতিটা প্রোডাক্টের ল্যান্ডিং পেজ; GTM; সব শেষে একবারে ডেপ্লয়।
- **কোড:** `frontend/src/components/home/HeroSlider.tsx` নতুন করে (Slide কম্পোনেন্ট, ট্র্যাক translateX, সোয়াইপ/ড্র্যাগ, হোভারে থামা, পিল ডট)।
- **ডেটা (লাইভে স্ক্রিপ্টে, কোডে নয়):** ব্যানার `storage/banners/gopick-*.jpg` (2400×756, HTML থেকে Chromium-এ বানানো, প্রোডাক্টের আসল ছবি), পুরনো ব্যানারের লিংক `/products`; ১০টা ল্যান্ডিং পেজ (bn, published, hero/features/gallery/package/cta/order_form/faq; offer_price = এখনকার দাম)।
- **চেক:** `tsc`/oxlint পরিষ্কার; Chromium-এ ডেস্কটপ ১৩৬৬ আর মোবাইল ৩৯০-এ স্লাইডার আর ল্যান্ডিং পেজ দেখা হয়েছে।

### 2026-12-08 — gopickbd: লয়্যালটি পয়েন্ট → ওয়ালেট, হোমপেজ টগল, SMTP, GTM (v1.14.1) ✅
- **মালিকের নির্দেশ:** পয়েন্ট কাস্টমার চাইলে ওয়ালেটে টাকা করে নেবে; Meta test code থাকবে; SMTP সেট; লাইভ অ্যাডমিন চেকে অস্থায়ী অ্যাডমিনের অনুমতি; হোমপেজে Popular Categories / Popular Products অ্যাডমিন থেকে চালু/বন্ধ; GTM কোড বসানো।
- **কাজ:**
  - মাইগ্রেশন `add_loyalty_points_to_customers`; `WalletService::convertPoints()`; API `POST /api/me/wallet/convert-points`; অ্যাকাউন্ট → Wallet-এ পয়েন্টের বক্স; Settings → General → Wallet-এ রেট আর সর্বনিম্ন; Customers → Edit-এ পয়েন্ট।
  - ইমপোর্টার পয়েন্ট ঘরে আনে (একবারই), পুরনো রেট সেটিংসে।
  - Settings → Homepage-এ দুই টগল; `/api/home`-এ `show`।
  - লাইভ: DB ব্যাকআপ (`gopickbd_app_before_v1141.sql.gz`), মাইগ্রেশন, ৬৯ কাস্টমারের ৩৭,৩৭৮ পয়েন্ট (রেট ১ পয়েন্ট = ৳১, সর্বনিম্ন ৫০), নোট থেকে পয়েন্টের লাইন সরানো (পুরো ইমপোর্ট আবার চালানো হয়নি, যাতে সুইচের পরের অ্যাডমিনের কাজ না মোছে)।
  - SMTP: cPanel মেইলবক্স `noreply@`, mail সার্ভার 465/smtps, নিজের মেইলবক্সে টেস্ট মেইল পৌঁছেছে।
  - GTM: সেটিং `marketing.gtm_id` = মালিকের দেয়া ID (কোড বদল লাগেনি — `analytics.ts` আগেই লোড করে)।
- **টেস্ট:** `LoyaltyPointsTest` ৪টা + Wallet/Import/Security মিলিয়ে ২২টা পাস; ফ্রন্টএন্ডে `tsc` আর oxlint পরিষ্কার।

### 2026-12-08 — gopickbd: পুরনো সাইটের ডেটা আনা আর লাইভে সুইচ (v1.14.0) ✅
- **মালিকের নির্দেশ:** নতুন প্রজেক্ট gopickbd (রিপো `gopickbdnew`, নতুন cPanel); সেখানে চলা পুরনো সাইটের ডেটা দিয়ে আমাদের সিস্টেম; সব API আনা; Obscura দিয়ে চেক করে ডেপ্লয় আর push।
- **পুরনো সাইট:** Node/Express + knex, MySQL। ডেটা: ৫৬৯টা প্রোডাক্ট (৫৫৯টা ট্র্যাশে), ১৮টা ভ্যারিয়েন্ট, ১১১ কাস্টমার, ১১২টা অর্ডার, ৯৩টা শিপমেন্ট, ৩৮৪MB ছবি।
- **প্রথমে ব্যাকআপ:** সার্ভারে `~/migration_backup_20261208/` (DB dump + পুরনো অ্যাপ), কপি লোকালে।
- **কাজ:**
  - কমান্ড `import:legacy-shop` (`app/Console/Commands/ImportLegacyShop.php`), মাইগ্রেশন `legacy_imports`।
  - দাম ০ রেখে শুধু ছাড়ের দাম → সেই দাম; ক্যাটাগরি ছাড়া প্রোডাক্ট → পুরনো হোমপেজের ক্যাটাগরি-সেকশন থেকে, না থাকলে লুকানো "Others"; লম্বা SKU বাদ; benefits তালিকা বিবরণের শুরুতে।
  - অর্ডারের নম্বর পুরনো short code (ট্র্যাক করতে একই), মোট = আইটেম + ডেলিভারি − ছাড়, ডেলিভারড/লেনদেন হলে paid, বাতিলে স্টক ফেরত-চিহ্ন, Purchase ইভেন্ট আবার যায় না।
  - শিপমেন্ট: Steadfast consignment id/tracking code/link, Pathao consignment, কুরিয়ার স্ট্যাটাস আর COD settled।
  - সেটিংস: দোকানের নাম/ফোন/ইমেইল/ঠিকানা/সোশ্যাল, লোগো, favicon, মূল রং (HSL → hex), ডেলিভারি চার্জ, SMS টেমপ্লেট, ৭টা API key encrypted।
  - হিরো ব্যানার শুধু ছবি (শিরোনাম খালি) — পুরনো সাইটের মতো।
  - সার্ভার: Laravel `~/gopickbd_app/backend`, DB `gopickbd_app`, `app:install --mode=online`, ইমপোর্ট, `public_html` → নতুন অ্যাপ; পুরনো Passenger কনফিগ আর ক্রন ব্যাকআপে।
- **চেক (Obscura):** লোকালে আর লাইভে হোম, প্রোডাক্ট পেজ, অ্যাডমিন (ড্যাশবোর্ড, অর্ডার, অর্ডারের বিস্তারিত, কাস্টমার, প্রোডাক্ট, শিপমেন্ট) — ত্রুটি নেই। পুরনো আর নতুনের সংখ্যা ও মোট টাকা মিলেছে (মোট ৳৭৭,২০৭, ডেলিভারড ৳৪১,৫৯৪)।
- **টেস্ট:** `ImportLegacyShopTest` (২টা: সব ধরনের ডেটা + কোনো SMS/HTTP নয়; দুবার চালালে ডুপ্লিকেট নয়)।
- **বাকি:** cPanel পাসওয়ার্ড বদলানো, SMTP, লয়্যালটি পয়েন্ট (নোটে রাখা)।

### 2026-12-04 — অ্যাডমিন প্যানেল মনোক্রোম (v1.13.12) ✅
- **মালিকের নির্দেশ:** অ্যাডমিনে মনোক্রোম, সরাসরি লাইভে, সাথে ব্যাকআপ যাতে পছন্দ না হলে ফেরানো যায়।
- **কাজ:** সেটিং `theme.admin_style`; `ThemeColors::adminMono()/adminBrand()`, `adminStyleTag()` মনোক্রোমে zinc শেড আর সাজানোর রং (স্ট্যাট কার্ড, Quick Actions, মোবাইলের ৩ নম্বর কার্ড, Create Order বাটন) ধূসর; Filament primary/gray; অ্যাডমিনের চার্ট, অ্যাভাটার, মিটার `adminBrand()`; Theme colors পেজে "Admin panel" সেকশন (ধরন বদলালে পেজ আবার খোলে)।
- **রং যেখানে থাকে:** অর্ডারের স্ট্যাটাস, লাল সতর্কতা, তীর, চার্ট, Orders-এর স্ট্যাটাস কার্ড।
- **ডিজাইন চেক:** মনোক্রোম চালু রেখে সব অ্যাডমিন পেজ ৩৯০ আর ১৩৬৬px।
- **টেস্ট:** `ThemeColorsTest`-এ মনোক্রোমের টেস্ট।
- **ফেরত:** Style → Brand colours, বা লাইভের ব্যাকআপ।

### 2026-12-04 — রোল আর পার্মিশন, মেনু আর মডিউল, POS Cash in/out-এর কারণ (v1.13.11) ✅
- **মালিকের নির্দেশ:** পুরো সিস্টেম দেখে মেনু আর মডিউলের তালিকা হালনাগাদ, তারপর রোল আর রোলের পার্মিশন ঠিক করা ("শুরু করেন")। মাঝে: POS Cash in/out-এ কারণ।
- **চেক:** সব রিসোর্স/পেজ মেনুতে আছে (`navcheck.py`)। ৬টা রোল-কম্বিনেশনের অ্যাক্সেস টেবিল (`rolematrix.php`) আগে আর পরে মেলানো হয়েছে: তৈরি থাকা রোলের অ্যাক্সেস একই; Cashier এখন URL দিয়েও Orders/Customers খুলতে পারে না (আগে শুধু middleware রিডাইরেক্ট করত)।
- **কাজ:**
  - `App\Support\Permissions`: এরিয়ার তালিকা (মেনু অনুযায়ী ৫০টা), ডিফল্ট টিক, `sync()` (একটা কুয়েরিতে দেখে শুধু নতুনগুলো), `allows/canOpen/keyForModel/actionAllowed`।
  - `Gate::before`: রিসোর্সের viewAny/create/update/delete → পার্মিশন। Filament action `configureUsing`: নিজস্ব বাটন = Edit, export/CSV = Export।
  - `CatalogAccess`/`PosAccess`/`ModuleAccess`, সব পেজের `canAccess`, Dashboard → `Permissions::canOpen`। POS ছাড়ের সীমা → `pos.discount`। লেবেল/POS/ডকুমেন্ট প্রিন্ট আর ভেন্ডর স্টেটমেন্টের কন্ট্রোলার → পার্মিশন।
  - `Pages\Roles`: এডিটর (কাস্টম রোল তৈরি/মুছা, টিকের টেবিল, সারিতে All, Super Admin লক, Shareholder শুধু View)।
  - `CashierOnly` → `LandingRedirect`। `AdminNavigation`: ক্যাশিয়ারের আলাদা মেনু বাদ, "My sales report", Accounting আইকন `book-open`। মোবাইল ট্যাবে Dashboard টিক মেনে।
  - `ReadOnlyAccess::isReadOnly` = শুধু Shareholder রোল (কাস্টম রোলসহ অন্য রোল থাকলে সেটার টিক চলে)।
  - `Modules::ALL` বিবরণ হালনাগাদ। Staff ফর্মে রোলের নাম + Roles পেজের লিংক।
  - POS Cash in/out: মাইগ্রেশন `add_purpose_to_pos_cash_movements`, `PosCashMovement::PURPOSES`, খরচ হলে `Expense` তৈরি, বাকি `AutoPoster::posCashMoved()`; শিফট প্রিন্টে কারণ; MIS Cash রিপোর্টে খরচ দুইবার গোনা নয়।
  - মাইগ্রেশন `create_default_role_permissions`।
- **ডিজাইন:** Roles পেজ ১৩৬৬ আর ৩৯০px-এ দেখা হয়েছে; মোবাইলে টেবিলের লুকানো হেডার পেজ চওড়া করছিল (ঠিক করা হয়েছে)। সব অ্যাডমিন পেজের অডিট দুই মাপে।
- **টেস্ট:** নতুন `RolePermissionsTest` (৬টা) আর `ChartOfAccountsFixTest`-এ Cash in/out-এর টেস্ট। পুরনো ৩টা টেস্ট এখন রিডাইরেক্টের বদলে 403 আশা করে। মোট ২৬০।

### 2026-12-04 — চার্ট অফ অ্যাকাউন্টস: সহজ ভাষা আর সংশোধন (v1.13.10) ✅
- **মালিকের নির্দেশ:** ডেবিট/ক্রেডিট ঠিক করা আর পুরো চার্ট দেখা। মালিক "সহজ ভাষায় দেখান" বেছে নিয়েছেন: হিসাবের নিয়ম বদলায়নি।
- **কাজ:**
  - `Account::sideWords()` আর `SIDE_WORDS`।
  - `accounting-reports` লেজার আর ক্যাশ বুক: কলামের নাম আর ক্রম অ্যাকাউন্টের ধরন অনুযায়ী। Trial balance-এ ব্যাখ্যা।
  - `partials/journal-entry` আর ভাউচার প্রিন্ট (`PrintController::voucher`): টাকার পাশে সহজ নাম।
  - `JournalEntryResource`: Debit/Credit ঘরের নিচে helperText।
  - `AccountResource`: Type-এর নিচে "Dr/Cr" কী মানে।
- **চার্ট দেখে পাওয়া সমস্যা (লোকাল আর লাইভ, লাইভে শুধু পড়া):**
  1. খরচের ক্যাটাগরির ডুপ্লিকেট অ্যাকাউন্ট। সমাধান: `ChartOfAccounts::aliasFor()` (courier/delivery, salary/wage, gateway, cashback), আর মাইগ্রেশন `merge_duplicate_expense_accounts` reclassification ভাউচার দেয়। লোকালে 6102-এর ৳3,250 গেছে 6010-এ।
  2. শিফটের ক্যাশ পার্থক্য পোস্ট হত না। সমাধান: নতুন অ্যাকাউন্ট `cash_over_short` (6050) আর `AutoPoster::posShiftClosed()`।
  3. Bank মাইনাস: ডেমো ডাটায় ওপেনিং ব্যালেন্স নেই। মালিককে জানানো হয়েছে।
  4. POS Cash in/out হিসাবে যায় না। মালিককে প্রস্তাব দেয়া হয়েছে।
- **ভুল ঠিক করা:** Python এডিটে `\b` ভুল করে backspace অক্ষর হয়ে গিয়েছিল (alias কাজ করছিল না)। ঠিক করে সব ফাইলে `\x08` খোঁজা হয়েছে, আর কোথাও নেই।
- **প্রিন্ট:** `print/doc`-এর গোলাপি রং থিম থেকে।
- **টেস্ট:** নতুন `ChartOfAccountsFixTest` (৩টা)। `AccountingTest` আর `PosTest` পাস।

### 2026-12-04 — প্রিন্টে লোগো অথবা নাম, টপবার সব পেজে একই (v1.13.9) ✅
- **মালিকের নির্দেশ:**
  - সব রিপোর্ট, ইনভয়েস আর POS থার্মাল রসিদে লোগো থাকলে শুধু লোগো, না থাকলে শুধু নাম। প্ল্যান দেখে অনুমোদন দিয়েছেন; বারকোড লেবেলে নাম।
  - প্রোফাইলের পুরো জায়গায় চাপলে মেনু খুলবে।
  - ছোট সাইডবার ঠিক করা।
  - Visit Website টপবারে।
  - টপবার সব পেজে একই।
- **প্রিন্ট:**
  - নতুন partial `print/brand.blade.php`।
  - লাগানো হয়েছে: `invoices/print`, `print/doc` (ভাউচার, ভেন্ডর স্টেটমেন্ট, পে-রোল), `print/payslips`, `print/mis`, `print/pos-receipt` (আগে দুটোই আসত), `print/pos-shift` (আগে শুধু নাম আসত), আর স্ক্রিনের `accounting-reports`, `party-ledger`, `mis-reports`, `pos-report` (এটায় নতুন `.nr-print-only` হেডার)।
  - `print/labels` বদলায়নি, সেখানে নামই থাকে।
- **টপবার:**
  - `AdminNavigation::title()` থেকে "তালিকা পেজে শুধু ☰" নিয়ম বাদ।
  - `topbar-title` সবসময় ☰ + নাম দেখায়।
  - Orders/Products-এর সার্চের আলাদা লেখা বাদ।
  - Visit Website `GLOBAL_SEARCH_AFTER` হুকে।
  - `user-meta` চাপলে মেনু খোলে।
  - CSS: খোলা সাইডবার `flex-shrink: 0`, সার্চ flex, ছোট সাইডবার ৪.৫rem আর স্ক্রলবার লুকানো।
  - ১৩৬৬, ১১০০ আর ১০২৪px-এ পাঁচটা পেজের টপবার মিলিয়ে দেখা হয়েছে।
- **লাইন-এন্ডিং:** আগের Python এডিটে কিছু ফাইল CRLF হয়ে গিয়েছিল। সব LF-এ ফেরানো হয়েছে, কোডে কোনো বদল নেই।
- **টেস্ট:**
  - নতুন: `PrintBrandTest` (৭টা পাতা, লোগো আছে/নেই, রসিদে লোগো বন্ধ)।
  - পুরো স্যুট আর ৯৩ পেজের অডিট: ফলাফল নিচে।

### 2026-12-04 — ডিজাইন অডিট, টপবার, সার্চ, SKU, POS-এর দুই প্রিন্ট (v1.13.8) ✅
- **মালিকের নির্দেশ:**
  - সব পেজ মোবাইল আর ডেস্কটপে চেক করা।
  - টপবার থেকে লোগো + "Admin Panel" বাদ।
  - POS-এ SKU দেখানো; বড়-ছোট অক্ষর যা-ই হোক সার্চ কাজ করবে।
  - POS বিক্রি থার্মাল রসিদ আর A4 ইনভয়েস দুইভাবেই প্রিন্ট।
- **অডিট:** ৯৩টা অ্যাডমিন পেজ (`route:list`-এর সব GET পেজ আর একটা করে view/edit) ৩৯০px আর ১৩৬৬px-এ পুরো স্ক্রিনশট নেয়া হয়েছে।
  - পাশে স্ক্রল (overflow) বা JS error কোথাও পাওয়া যায়নি।
  - ৮টা পেজ 403 দিয়েছে। এগুলো শুধু Platform owner-এর পেজ বা বন্ধ থাকা মডিউল, এটাই হওয়ার কথা।
  - **যা পাওয়া আর ঠিক করা হয়েছে:**
    - লিস্ট পেজের কার্ড মোবাইলে চেপে যেত। কারণ `nr-list.blade.php`-এর inline `grid-template-columns` মোবাইলের নিয়মকে চাপা দিত। সমাধান: `--nr-cols` ভ্যারিয়েবল, আর ৬টার বেশি কার্ড হলে দুই সারি।
    - ফর্মের ঘর মোবাইলে সরু হয়ে যেত। কারণ Filament-এর `columnSpan(2)` ছোট স্ক্রিনেও ২ ঘর নেয়। সমাধান: ৬৪০px-এর নিচে ঘর পুরো চওড়া।
    - ড্যাশবোর্ডের রং অন্য পেজে লাগত। সমাধান: সেই CSS এখন `.nr-dash`-এর নিচে।
    - ব্রাউজার পুরনো CSS রেখে দিত। সমাধান: CSS-এর লিংকে ফাইলের hash (`FilamentAsset::appVersion`)।
- **সার্চ:** নতুন `App\Support\ProductSearch`। লাইভ MariaDB-তে নামের JSON কলাম `utf8mb4_bin`, তাই "rice" লিখলে কিছু আসত না, "Rice" লিখলে ১১টা আসত।
  - এখন `LOWER()` দিয়ে তুলনা হয়, প্রতিটা শব্দ আলাদা মেলে, আর নাম EN/BN, SKU ও বারকোড সব জায়গায় খোঁজে।
  - ১১টা জায়গায় লাগানো হয়েছে: POS, স্টোরফ্রন্ট, Products, ProductResource, Purchase, ম্যানুয়াল অর্ডার, Count sheet, Stock movements, Batches, StockItemSelect।
- **POS প্রিন্ট:**
  - নতুন রুট `admin/pos/invoice/{order}`।
  - `printInvoice()`।
  - সেটিং `pos.print_type`।
  - শিফট মেনুতে দুই বাটন।
  - Orders-এর ⋮ মেনুতে "Print POS receipt"।
  - ট্যাব/মোবাইলে প্রিন্ট ঠিক করা: ট্যাব/মোবাইলে বিক্রির পর POS পেজটাই প্রিন্ট হত (মালিক ট্যাবে দেখেছেন)। কারণ Android/iPad-এর ব্রাউজার লুকানো iframe-এর প্রিন্টে পুরো পেজ ছাপে। এখন ট্যাব/মোবাইলে রসিদ বা ইনভয়েস নতুন ট্যাবে খোলে (`?popup=1`), শুধু সেটা প্রিন্ট হয়, তারপর ট্যাব নিজে বন্ধ হয়। পপ-আপ আটকালে স্ক্রিনে "🖨 Print receipt" বাটন আসে। ডেস্কটপে আগের মতো (লুকানো iframe, kiosk printing)। মোবাইল (৩৯০), ট্যাব (৮০০) আর ডেস্কটপে (১৩৬৬) Playwright-এ আসল বিক্রি করে পরীক্ষা করা হয়েছে: POS পেজে `print()` একবারও ডাকা হয়নি, শুধু রসিদের পাতায় হয়েছে। পপ-আপ আটকানো অবস্থাতেও বাটন এসেছে।
  - `invoices/print` POS অর্ডার চিনে ঠিকানা আর COD বাদ দেয় আর পেমেন্টের ভাগ দেখায়। ইনভয়েসের হালকা রং এখন থিম থেকে।
- **টপবার:** `hooks/topbar-title.blade.php` থেকে লোগো + "Admin Panel" বাদ।
- **টেস্ট:**
  - নতুন: `ProductSearchTest` (২টা), `PosScanPrintTest::test_pos_sale_prints_as_receipt_or_a4_invoice`।
  - বদলানো: `MobileAdminTest` (টপবারে লোগো নেই, CSS-এর hash)।
  - পুরো স্যুট: **248 টেস্ট OK** (2270 assertion)। পরে প্রিন্টের পরিবর্তনের পর সংশ্লিষ্ট ৯টা ফাইল আবার চালানো হয়েছে: **49 OK**।

### 2026-12-04 — মোবাইল ড্যাশবোর্ড আর POS মালিকের নমুনায় (v1.13.7) ✅
- **মালিকের নির্দেশ:** দুটো ছবি (মোবাইল ড্যাশবোর্ড আর POS) দিয়ে বলেছেন "ঠিক এইটার মত করে করেন", শেষে cPanel-এ ডেপ্লয় আর GitHub-এ push।
- **কাজ:** গাঢ় সবুজ টপবার; ড্যাশবোর্ডে ব্যানারে পাতা, আলাদা তারিখের বাক্স, সবুজ কার্ড, পাশাপাশি donut/Quick Actions; ট্যাব বারে Landing Page আর গাঢ় চালু ট্যাব; POS-এ টপবারে শিফট পিল, বারকোড বাটন, দুই কলামের পণ্যের কার্ড, ছবিসহ কার্ট, নিচে Pay বার।
- **ফাইল:** `dashboard.blade.php`, `pos.blade.php` (মোবাইল অংশ + CSS), `hooks/mobile-tabs.blade.php`, `admin-theme.css` ("মোবাইল অ্যাডমিন v2"), `public/css/app/shop-admin.css`।
- **লেখা:** নমুনার লেখা বাংলায়, কিন্তু অ্যাডমিন প্যানেল ইংরেজিতে (ডিফল্ট ভাষা English), তাই লেবেল ইংরেজিই রাখা হয়েছে।
- **টেস্ট:** `MobileAdminTest` (নতুন: লগইনে ট্যাব নেই, POS-এ মোবাইল হেডার), `BusinessModesTest` (Quick Actions-এর নতুন নাম)।

### 2026-12-04 — রিপোর্টের হেডার মালিকের নমুনায় (v1.13.6) ✅
- **মালিকের নির্দেশ:** ছবির নমুনা ("IR Limited … FACTORY PETTY CASH LEDGER") দিয়ে বলেছেন: বাঁয়ে নাম/লোগো, ঠিকানা, ফোন আর ইমেইল; ডানে From Date, To Date, Print Time, Printed User; তার নিচে মাঝখানে রিপোর্টের নাম। লোগো থাকলে শুধু লোগো, না থাকলে শুধু নাম। আগে প্ল্যান দেখে তারপর কাজ।
- **ফাইল:** `resources/views/print/mis.blade.php` (হেডার), `MisPrintController` (Settings থেকে `general.email`)।
- **টেস্ট:** `MisReportsTest`।

### 2026-12-04 — MIS প্রিন্ট ক্লাসিক স্টাইলে (v1.13.5) ✅
- **মালিকের নির্দেশ:** "মডার্ন রিপোর্ট লাগবে না, ক্লাসিক স্টাইলেই করেন রিপোর্টগুলো।"
- **কাজ:** `resources/views/print/mis.blade.php` নতুন করে লেখা: সাদা-কালো, মাঝখানে শিরোনাম, পুরো বর্ডারের টেবিল, SL কলাম, টাকা ৳ ছাড়া দুই দশমিকে, Summary টেবিলে। কার্ড আর চার্ট বাদ।
- **যা বদলায়নি:** স্ক্রিনের MIS পেজ (v1.13.3-এর ডিজাইন)।
- **টেস্ট:** `MisReportsTest`।

### 2026-12-04 — MIS রিপোর্ট A4 PDF-এ (v1.13.4) ✅
- **মালিকের অনুরোধ:** "রিপোর্টগুলো PDF-এ প্রিন্ট করে নেয়া যাবে A4 পেজে।"
- **কাজ:**
  - "PDF / Print" বাটন নতুন ট্যাবে A4 পাতা খোলে (`/admin/mis-reports/print`)। ৬টার বেশি কলাম হলে landscape।
  - পাতায়: লোগো আর ঠিকানা, রিপোর্টের নাম, তারিখ, কে প্রিন্ট করল, কার্ড, চার্ট, টেবিল (প্রতি পাতায় কলামের নাম), সইয়ের জায়গা, পাতা নম্বর।
  - PDF ব্রাউজারই বানায় ("Save as PDF")। সার্ভারে PDF লাইব্রেরি লাগে না, বাংলা লেখাও ঠিক থাকে।
- **ফাইল:** নতুন `app/Http/Controllers/Admin/MisPrintController.php`, `resources/views/print/mis.blade.php`; `routes/web.php`; `MisReport`-এ `format()`, `isNumeric()`, `badgeTone()`, `kpis()` (পেজ আর প্রিন্ট একই ফরম্যাট); `MisReports` প্রিন্ট অ্যাকশন।
- **টেস্ট:** `MisReportsTest::test_a4_print_page_for_pdf` (লগইন, portrait/landscape, ক্যাশিয়ার শুধু নিজের, order staff 403)।

### 2026-12-04 — MIS রিপোর্টের নতুন ডিজাইন (v1.13.3) ✅
- **মালিকের অনুরোধ:** "MIS Report-এর পেজগুলোর ডিজাইন ঠিক করেন।"
- **কাজ:** ড্যাশবোর্ডের ডিজাইনে আনা হয়েছে:
  - রঙিন কার্ড, রিপোর্টের বাটন, তারিখের বাক্স আর সেগমেন্ট বাটন।
  - উপরে মোটের হিসাব, সময় ধরে রিপোর্টে বার চার্ট।
  - টেবিলে sticky হেডার আর মোটের সারি, তারিখের ফরম্যাট, রঙিন ব্যাজ।
  - মোবাইলে কার্ড।
- **ফাইল:** `mis-reports.blade.php` (নতুন করে লেখা), `admin-theme.css`-এর MIS অংশ, `MisReports::getSubheading()`, `MisReport`-এ কলামের ধরন `date`/`month`/`badge` আর Summary কার্ডে আইকন ও রং।
- **টেস্ট:** `MisReportsTest`, `MobileAdminTest`।

### 2026-12-04 — দোকানের ভেতরের কাজের ডেমো (v1.13.2) ✅
- **মালিকের অনুরোধ:** "সব ডেমো দিয়ে করেন"। দোকানের আসল তথ্য আসার আগ পর্যন্ত যা যা বাকি ছিল, সব ডেমো দিয়ে ভরানো হয়েছে।
- **কাজ:**
  - নতুন `database/seeders/GroceryOpsDemoSeeder.php`: স্টাফ, সাপ্লায়ার, পারচেজ, ব্যাচ/মেয়াদ, খরচ, কর্মচারী, হাজিরা, নষ্ট মাল, ড্রয়ারের ক্যাশ, পাল্লার সেটিং।
  - `DemoPurge` এগুলোও মোছে, হিসাবের এন্ট্রিসহ।
  - `MisReport`: সব জায়গায় প্রোডাক্টের নাম ঠিক করা।
- **ইচ্ছে করে যা ডেমো করা হয়নি:**
  - SMTP: মেইল `log`-এই থাকে, যাতে আসল কাউকে মেইল না যায়।
  - ব্যাকআপ ইমেইল: ফাঁকা।
  - ডেমো স্টাফের লগইন: বন্ধ।
- **টেস্ট:** `GroceryDemoTest`-এ নতুন টেস্ট: seed → রিপোর্টে ডাটা → আবার seed করলে কিছু হয় না → purge সব মোছে।
- **লাইভ (2026-12-04):** ব্যাকআপ নিয়ে (`db-2026-12-04_004102.sql.gz`) seeder চালানো হয়েছে। এখন আছে ৫ সাপ্লায়ার, ১৪ পারচেজ, ৫৪ ব্যাচ, ১৮টা খরচ, ৫ কর্মচারী, ১৩০টা হাজিরা।
  - ৩৪টা MIS রিপোর্টের মধ্যে শুধু "Customer dues" খালি, কারণ ডেমোর সব দোকানের বিল পুরো পরিশোধিত।

### 2026-12-04 — MIS রিপোর্ট (v1.13.1) ✅
- **মালিকের অনুরোধ:** "যত ধরনের MIS Report আছে সব রিপোর্টে যোগ করেন।" প্ল্যান (plan.md §১৪.চ) দেখে বলেছেন "শুরু করেন"।
- **কাজ:**
  - ৮টা বিভাগে ৩৪টা রিপোর্ট, মেনু "MIS Reports⌄"।
  - প্রতিটায় তারিখ, Print, CSV, Excel। মোবাইলে কার্ড।
  - ক্যাশিয়ার শুধু নিজের বিলের রিপোর্ট দেখে।
- **ফাইল:**
  - নতুন: `app/Services/Report/MisReport.php`, `app/Filament/Pages/MisReports.php`, `resources/views/filament/pages/mis-reports.blade.php`, `app/Support/SimpleXlsx.php`
  - বদলেছে: `AdminNavigation` (MIS গ্রুপ, ক্যাশিয়ারের "My sales report"), `CashierOnly`, `admin-theme.css`
- **মাইগ্রেশন:** নেই।
- **টেস্ট:** নতুন `MisReportsTest` (৪টা): আসল POS বিক্রি থেকে হিসাব মেলানো, Shareholder-এর সব রিপোর্ট খোলা, ক্যাশিয়ারের সীমা, CSV/Excel।
- **লাইভ (2026-12-04):** v1.13.0 + v1.13.1 smartpos365.click-এ তোলা হয়েছে। মাইগ্রেশন নেই, তবু ডাটাবেস ব্যাকআপ নেয়া হয়েছে। লাইভের আসল ডাটায় ৩৪টা রিপোর্টই চলেছে, Excel ফাইলও তৈরি হয়।

### 2026-12-03 — মোবাইল অ্যাডমিন, মালিকের ছবির লেআউট (v1.13.0) ✅
- **মালিকের অনুরোধ:** "মোবাইলের UI ডিজাইন এই লেআউটে করেন" (NokshiRong-এর মোবাইল ড্যাশবোর্ডের ছবি)। প্ল্যান দেখার পর বলেছেন "শুরু করেন"।
- **কাজ:**
  - টপবারে লোগো, সার্চ আইকন; নিচে ট্যাব বার; ড্যাশবোর্ডে ২×২ কার্ড, ডোনাট আর Quick Actions পাশাপাশি; ছবিসহ Recent Orders।
  - সব রং থিম থেকে আসে, নাম বা মেরুন রং কোডে নেই।
- **ফাইল:**
  - `resources/views/filament/hooks/mobile-tabs.blade.php` (নতুন)
  - `topbar-title.blade.php`, `pages/dashboard.blade.php`, `pages/pos.blade.php`
  - `resources/css/admin-theme.css`
  - `AdminPanelProvider` (BODY_END hook), `DashboardData` (`brand` রং, ছবি eager-load), `User::getFilamentAvatarUrl`
- **টেস্ট:** নতুন `MobileAdminTest` (৩টা)।
- **বাকি:** পার্ট ২, MIS রিপোর্ট।

### 2026-12-03 — আসল ছবি, প্রিন্টের "Powered by", সবুজ থিম (v1.12.2) ✅
- **মালিকের অনুরোধ:**
  - "আপাতত সব ডেমো ডাটা এবং ডেমো ছবি ব্যবহার করেন"।
  - "প্রোডাক্ট আর স্লাইডারে কোন ছবি নাই, সব টেক্সট"।
  - "যা কিছু প্রিন্ট নেয়া যায় সব জায়গায় ফুটারে মাঝখানে Powered by Sync & Solutions IT"।
  - "মুদিখানা, তাই পুরো সিস্টেমের থিম সবুজ"।
  - "ডাইরেক্ট লাইভেও করে দিবেন"।
- **ছবি:**
  - Openverse থেকে শুধু CC0 আর পাবলিক ডোমেইন ছবি নামানো হয়েছে।
  - দুইবার চোখে দেখে অমিল আর অন্য ব্র্যান্ডের ছবি বাদ দেয়া হয়েছে। ১১৪টা পণ্যে আর ৪টা ব্যানারে আসল ছবি আছে।
  - `GroceryDemoSeeder` আগে পণ্যের নিজের ছবি খোঁজে, না পেলে ক্যাটাগরির কার্ড বসায়।
- **প্রিন্ট:** partial `print/powered.blade.php`, অ্যাডমিন আর ভেন্ডর প্যানেলের BODY_END hook (শুধু প্রিন্টে দেখায়), `config/app.php`-এর `powered_by`।
- **থিম:**
  - `ThemeColors::brand()` আর `adminStyleTag()` যোগ হয়েছে। `admin-theme.css`-এর মেরুন/গোলাপি রং এখন `--nr-*` variable।
  - Filament-এর primary রং, চার্ট, প্রিন্ট আর ল্যান্ডিংয়ের ডিফল্ট রং সব সেটিং থেকে আসে।
- **টেস্ট:** ২৩৫টা পাস, এর মধ্যে GroceryTest (প্রিন্ট ফুটার), ThemeColorsTest (অ্যাডমিন রং) আর GroceryDemoTest।
- **অর্ডার নম্বর:** `OrderNumberGenerator::prefix()` (সেটিং `orders.number_prefix`, ডিফল্ট ORD)। কোড থেকে `NR-` সরানো হয়েছে।
- **লাইভ:**
  - মালিক admin থেকে ২টা POS বিক্রি করেছেন, ওগুলো আর ওদের পণ্য রেখে দেয়া হয়েছে। seeder এখন সেগুলো আবার ব্যবহার করে।
  - এখন লাইভে ১৭৩টা পণ্য আছে।
- **বাকি:** মালিকের নির্দেশে MIS রিপোর্টের প্ল্যান বানিয়ে আগে দেখাতে হবে।

### 2026-12-03 — মুদি দোকানের পুরো ডেমো (v1.12.1) ✅
- **মালিকের নির্দেশ:** "কাজ শেষ হলে full demo import করে দেন"।
- **কেন নতুন সিডার:** আগের `LiveDemoSeeder` NokshiRong-এর (শাড়ি, কাঁথা), মুদি দোকানে কাজে লাগে না। তাই একই ব্যবস্থায় `GroceryDemoSeeder` বানানো হয়েছে, যা `LiveDemoSeeder`-কে extend করে।
- **POS বিক্রি:** আসল `PosService` দিয়ে, তারিখ পরে পিছিয়ে দেয়া হয়।
- **ছবি:** PIL দিয়ে বানানো ক্যাটাগরি কার্ড।
- **`demo:purge`:** এখন POS শিফট আর কাউন্টারও মোছে।
- **টেস্ট:** `GroceryDemoTest` আর `DemoDataTest` পাস।
- **লাইভ:** smartpos365.click-এ ডেমো ইমপোর্ট করা হয়েছে।

### 2026-12-03 — মুদি দোকান: ওজনে বিক্রি, Shareholder, কর্মচারীর রোল, সর্বনিম্ন অর্ডার/ফ্রি ডেলিভারি (v1.12.0, smartpos365) ✅
- **মালিক:** প্ল্যান (§১৪.ঙ) দেখে "শুরু করেন" বলেছেন।
  - নির্দেশ: নতুন কাজ যাবে নতুন রিপো `smartpos365`-এ। কাজ শেষে মুদি দোকানের cPanel-এ deploy হবে।
- **রিপো:**
  - লোকাল কপি `smartpos365/`, `nokshirong` থেকে clone (ইতিহাসসহ)। origin = github.com/snsbd247/smartpos365।
  - লোকাল DB `smartpos365` / `smartpos365_test`।
  - GitHub-এ রিপো এখনো তৈরি হয়নি, মালিক খুলে দেবেন। এখান থেকে GitHub-এর লগইন ব্যবহারের অনুমতি পাওয়া যায়নি।
- **মাইগ্রেশন:** `2026_12_05_090000_weighed_items_decimal_qty`। ১২টা টেবিলের পরিমাণ/স্টক decimal(12,3), products-এ একক/ওজনের ঘর, order_items.unit।
- **কোড:**
  - **কেন্দ্রীয় হেল্পার:** `Support/Qty`। মডিউল `loose` (Sell by weight)।
  - **মডেলে float cast:** Product, ProductVariant, OrderItem (+`qtyLabel()`), PurchaseItem, WarehouseStock, StockMovement, StockTransferItem, StockCountItem, ProductBatch, ReturnItem, DamageRecord, VendorEarning।
  - **দামের হিসাব:** `PriceCalculator`-এ ওজনের পরিমাণ, `online:` (ওয়েবসাইটে সর্বনিম্ন/ধাপ আর সর্বনিম্ন অর্ডার), ফ্রি ডেলিভারি, পয়সা বাদ।
  - **স্টক:** `StockService` পুরোটা দশমিকে।
  - **POS:**
    - ওজনের বক্স (`weighKey`, `confirmWeight`), `1.5*CODE`।
    - `PosService::fromScaleLabel`। সেটিং POS settings-এ।
  - **বাকি জায়গা দশমিকে:** রিটার্ন, ড্যামেজ, ট্রান্সফার, গণনা, ভেন্ডর কমিশন, CSV, Reorder, Stock levels-এর Adjust, অ্যাডমিনের ম্যানুয়াল অর্ডার, পারচেজ।
  - **Shareholder:** `ROLE_SHAREHOLDER`, `ReadOnlyAccess` (তিন স্তর), `canViewBusiness()`। সেটিংস-ধরনের রিসোর্সে `managersOnly()`।
  - Users পেজে রোলের ব্যাখ্যা। Roles পেজে Cashier আর Shareholder।
  - General settings → Home delivery (সর্বনিম্ন অর্ডার, ফ্রি ডেলিভারি)।
  - **React:**
    - `lib/qty.ts`।
    - কার্ট (unit/weighed/step/min), কার্ড, প্রোডাক্ট পেজ, কার্ট আর চেকআউটে "kg" আর ধাপ।
    - কার্টে সর্বনিম্ন অর্ডার/ফ্রি ডেলিভারির বার্তা (en/bn)।
- **টেস্ট:** `GroceryTest` (৭টা):
  - POS-এ ওজনে বিক্রি আর দশমিক স্টক।
  - পিস পূর্ণসংখ্যা থাকে; মডিউল বন্ধ থাকলে পিস।
  - লেবেল-পাল্লা (ওজন আর দাম)।
  - ওয়েবসাইটে সর্বনিম্ন, ধাপ, সর্বনিম্ন অর্ডার, ফ্রি ডেলিভারি।
  - পয়সা বাদ।
  - Shareholder শুধু দেখে।
  - Cashier আর Cashier + Order staff।
  - মোট 232টা টেস্ট পাস।
- **GitHub:** মালিক রিপো খুলে দিয়েছেন, push হয়েছে।
- **Deploy (smartpos365.click, নতুন cPanel):**
  - মালিক cPanel-এ SSH key অনুমোদন করেছেন।
  - নতুন DB `smartpo_app` তৈরি হয়েছে। কোড আছে `~/smartpos365/backend`-এ, আর `public_html` এখন ওটার `public`-এর symlink। পুরনোটা রাখা আছে `public_html.old`-এ।
  - **PHP:** `ea-php82`। `ea-php83`-এ intl নেই, আর 8.2 লাগে।
  - **ইনস্টল:** `app:install --mode=online_pos`, ওজনে বিক্রির মডিউল চালু।
  - cron প্রতি মিনিটে চলে। SSL ঠিক আছে।
  - **`app:live-check`:** ১টা FAIL (ডেলিভারি জোন, মালিক চার্জ দেবেন)। ৭টা WARN (SMTP, ব্যাকআপ ইমেইল, বিকাশ, SMS, WhatsApp, কুরিয়ার, Pixel)।
  - পাসওয়ার্ড আর সার্ভারের তথ্য শুধু `deploy/hosting.local.md`-এ।
- **বাকি (মালিকের হাতে):** দোকানের তথ্য, পণ্য, কর্মচারী, ডেলিভারি জোন আর পাল্লার ধরন (§১৪.ঙ-ঙ)।

### 2026-12-03 — POS: স্থির স্ক্রিন আর ফুল স্ক্রিন (v1.11.2) ✅
- **মালিক:** "POS পেজ এ পুরো স্ক্রিন স্ক্রল করা লাগে, স্ক্রিন ফিক্সড থাকবে, প্রোডাক্ট গুলো শুধু স্ক্রল হবে আর ডান সাইডে যেগুলো প্রোডাক্ট এড করা হয়েছে অই গুলো ও স্ক্রল হবে আর যখন ফুল স্ক্রিন করা হবে তখন সাইড ন্যাভ মেন্যু হাইড হয়ে যাবে।" আগে প্ল্যান দেখানো হয়েছে, মালিক "প্রস্তাব মতো" বলেছেন।
- **কোড:** শুধু `pos.blade.php`।
  - **স্থির স্ক্রিন:**
    - CSS `html.nr-pos-fixed`।
    - Alpine `fit()` উচ্চতা মাপে। এটা চলে init, resize, fullscreenchange আর Livewire commit-এর পরে।
    - `.pos-lines` আর `.pos-foot` আলাদা করা হয়েছে।
    - শেষ আইটেমে `scrollIntoView`।
  - **ফুল স্ক্রিন:**
    - `html.nr-pos-full`, localStorage `nr-pos-full`।
    - Esc চাপলে (fullscreenchange) মুছে যায়।
    - জানালার মাপ দেখে kiosk ধরার চেষ্টা বাদ দেয়া হয়েছে, কারণ মোবাইলে ভুলভাবে চালু হতে পারত।
  - Hold/Clear/Pay এক সারিতে (`.pos-act`)।
  - শিফট চালু থাকলে পেজের হেডার লুকানো।
  - মোবাইলে নিচে কার্টের বার (`.pos-mbar`)।
- **ব্রাউজারে দেখা হয়েছে (Playwright):**
  - ১৪৪০×৮০০ আর ১২৮০×৬৮০: পেজ স্থির থাকে, গ্রিড আর কার্ট আলাদাভাবে স্ক্রল হয়, Pay বাটন স্ক্রিনের ভেতরে থাকে।
  - ফুল স্ক্রিনে সাইডবার আর টপবার লুকায়। Exit চাপলে ফিরে আসে।
  - ৩৯০ আর ৭৬৮px-এ কিছু স্ক্রিনের বাইরে যায় না।
- **টেস্ট:** ২২৫টা পাস।

### 2026-12-03 — মোবাইল রেসপন্সিভ: অ্যাডমিন আর ওয়েবসাইট (v1.11.1) ✅
- **মালিক:** "মোবাইল রেসপন্সিভ ঠিক করতে হবে এডমিন প্যানেল এবং ওয়েবসাইট ২ টাই।"
- **কীভাবে পরীক্ষা হয়েছে:**
  - Playwright স্ক্রিপ্ট (৩৯০px আর ৭৬৮px)।
  - ৫৮টা অ্যাডমিন আর ১৩টা ওয়েবসাইট পেজ খোলা হয়েছে।
  - স্ক্রিনের বাইরে যাওয়া উপাদান খোঁজা হয়েছে, সাথে স্ক্রিনশট দেখা হয়েছে।
- **ওয়েবসাইট:** কোনো সমস্যা পাওয়া যায়নি।
- **অ্যাডমিনে ঠিক করা হয়েছে:**
  - সাইডবার মোবাইলে খোলা থাকত → `sidebar-accordion.blade.php`-এ <১০২৪px হলে বন্ধ।
  - ☰ বাটন দুটো দেখাত।
  - ড্যাশবোর্ড: হিরো, স্ট্যাট, চার্ট, ডোনাট, Quick Actions।
  - তালিকার হেডারের বাটন আর পেজিনেশন।
  - Order Details: স্টেপার, কার্ড, `1fr` grid।
  - কার্ডের টেবিল।
  - POS: grid `minmax(0,1fr)`, প্রোডাক্ট তালিকা স্ক্রল।
- **ফাইল:** `admin-theme.css`-এ মোবাইল ব্লক, `pos.blade.php`, `sidebar-accordion.blade.php`।
- **টেস্ট:** ২২৫টা পাস।

### 2026-12-03 — প্রোফাইল মেনু, My profile, Change password (v1.11.0) ✅
- **মালিক:** প্রোফাইল মেনুর (ছবিতে দাগ দেয়া) ডিজাইন ঠিক করা, প্রোফাইল আর পাসওয়ার্ড বদলানোর অপশন। আগে প্ল্যান দেখানো হয়েছে, মালিক "প্রস্তাব মতো" বলেছেন।
- **মাইগ্রেশন:** `2026_12_04_100000_add_avatar_to_users`।
- **কোড:**
  - `Pages/Account/MyProfile`: ছবি, নাম, ফোন, ইমেইল। ইমেইল বদলাতে বর্তমান পাসওয়ার্ড লাগে, ইমেইল/ফোন ইউনিক, পুরনো ছবি মুছে যায়, ইমেইল বদল নিরাপত্তা লগে যায়।
  - `Pages/Account/ChangePassword`:
    - নিয়ম: `Password::min(8)->letters()->numbers()`, different, same।
    - ভুল বর্তমান পাসওয়ার্ড দিলে RateLimiter (১০ মিনিটে ৫) আর security লগ।
    - সেভের পরে `logoutOtherDevices`, নতুন remember_token, এই সেশনের hash আপডেট।
  - ভেন্ডর প্যানেলে `Vendor/Pages/Account/*` (subclass)।
  - দুই প্যানেলে `userMenuItems` আর `USER_MENU_PROFILE_BEFORE` হুক (`user-menu-header` blade)।
  - `User::getFilamentAvatarUrl`: ছবি, না থাকলে অক্ষর।
    - ফন্টে Inter দেয়া যাবে না। এই কম্পিউটারের লোকাল Inter ফন্টে "S" অক্ষর জাহাজের ছবি হয়ে আসছিল, তাই Arial রাখা হয়েছে।
  - `CashierOnly` এই দুই পেজ খুলতে দেয়।
  - CSS: `admin-theme.css`-এ মেনু, শক্তির বার, মোবাইল টপবার।
- **টেস্ট:** `AccountProfileTest` (৫টা):
  - মেনুর কার্ড আর লিংক।
  - প্রোফাইল: ছবি, ইমেইল বদলাতে পাসওয়ার্ড, ডুপ্লিকেট আটকানো।
  - পাসওয়ার্ডের নিয়ম আর সফলভাবে বদলানো।
  - rate limit।
  - Cashier আর ভেন্ডরের URL।
  - মোট ২২৫টা টেস্ট পাস।
- **ব্রাউজারে দেখা হয়েছে (Playwright):**
  - ১৪৪০px আর ৩৯০px-এ মেনু খোলে।
  - Profile আর Password পেজ ঠিকমতো দেখায়, শক্তির বার কাজ করে।
  - আগের সমস্যা ঠিক হয়েছে: ৩৯০px-এ প্রোফাইল বাটন স্ক্রিনের বাইরে ছিল, এখন ভেতরে।

### 2026-12-03 — POS: বারকোড স্ক্যান আর থার্মাল রসিদ (v1.10.0) ✅
- **মালিক:** "প্রস্তাব মতো কাজ শুরু করেন" (plan.md §১৪.ঘ)। প্রিন্টার Xprinter XP-Q807K (৮০mm)। এটা ফেজ ১১-এর POS সম্প্রসারণ।
- **মাইগ্রেশন:** `2026_12_04_090000_add_barcode_to_products`। products আর product_variants-এ `barcode` (nullable, unique)।
- **কোড:**
  - `PosService::findByCode`: খোঁজার ক্রম barcode → SKU → `P{id}[-{variant}]`।
  - `App\Rules\UniqueBarcode`: দুই টেবিল মিলিয়ে একই কোড আটকায়।
  - ProductResource-এ Barcode ঘর (প্রোডাক্ট আর ভ্যারিয়েন্টে, trim করে সেভ)। LabelController ভ্যারিয়েন্টের নিজস্ব কোড ছাপে।
  - `PointOfSale`:
    - `scan(code)` বদলেছে: `N*`, ভ্যারিয়েন্ট বাছাই, রসিদের বিল নম্বর → অর্ডার।
    - `addLine` বদলেছে: qty নেয়, লাইন উপরে আনে, স্টকের সতর্কতা দেয়।
    - নতুন `printReceipt()`, `scanSound()`। ইভেন্ট `pos-scan` আর `pos-print`।
  - `pos.blade`:
    - Alpine দিয়ে স্ক্যানার: সার্চ বক্সে Enter হলে ক্লায়েন্ট বক্স খালি করে কোড সারিতে পাঠায় (`wire:model` নয়)। বক্সের বাইরে দ্রুত-টাইপ (<৪০ms, ≥৪ অক্ষর) দেখে চেনে।
    - WebAudio বিপ শব্দ, লুকানো iframe-এ প্রিন্ট, লাইন হাইলাইট।
  - `pos-receipt` / `pos-shift` blade: ৭২/৪৮mm ছাপার জায়গা, কপি, `?auto=1`, Code128 বিলের বারকোড।
  - PosSettings-এ অটো-প্রিন্ট, কপি, লোগো আর শব্দের অপশন। ডিফল্ট কাগজ ৮০mm (আগের মতো)।
  - ViewOrder-এ "Print POS receipt"।
- **ডকুমেন্ট:** `deploy/deploy.md` §১৪-এ কাউন্টার সেটআপ (ড্রাইভার, ড্রয়ার, Chrome `--kiosk-printing`, স্ক্যানার)।
- **টেস্ট:** `PosScanPrintTest` (৫টা):
  - খোঁজার ক্রম আর লেবেলের কোড।
  - একই কোড ৫ বার → QTY ৫, `3*` আর `2 x`, ভুল কোড, লাইন উপরে আসা, স্টকের সতর্কতা।
  - ভ্যারিয়েন্ট বাছাই।
  - অটো-প্রিন্ট ইভেন্ট, ৮০/৫৮mm মাপ, ২ কপি, অটো-প্রিন্ট বন্ধ, Reprint।
  - রসিদ স্ক্যান করলে অর্ডার খোলা, একই বারকোড আটকানো।
  - মোট ২২০টা টেস্ট পাস।
- **ব্রাউজারে চালিয়ে দেখা (Playwright):**
  - দ্রুত ৫ বার স্ক্যানে QTY ৫।
  - ফোনের ঘরে কার্সর রেখে স্ক্যান করলে কোড কার্টে যায়, ফোনে কিছু থাকে না।
  - ধীরে টাইপ করা ফোন নম্বর স্ক্যান হিসেবে ধরা হয় না।
  - রসিদ iframe-এ খোলে।
- **জানা সীমা:**
  - ক্লিক ছাড়া প্রিন্ট শুধু Chrome `--kiosk-printing` শর্টকাটে হয়, সাধারণ ব্রাউজারে প্রিন্ট ডায়ালগ আসে।
  - ড্রয়ার প্রতিটা প্রিন্টে খোলে, রিপ্রিন্টেও (ড্রাইভারের সীমা)। শুধু ক্যাশে খোলাতে হলে QZ Tray লাগবে।

### 2026-12-03 — ব্যবসার ধরন: অনলাইন / POS / মার্কেটপ্লেস (v1.9.0) ✅
- **মালিক:** "প্রস্তাব মতো" (plan.md §১৪.গ-এর ৩টা সিদ্ধান্তে প্রস্তাবিত বিকল্প)। এটা ফেজ ৯-এর সম্প্রসারণ।
- **`Support/Modules`:**
  - নতুন মডিউল `storefront` (ডিফল্ট চালু)।
  - `MODES` (৫টা ধরন), `NEEDS` (নির্ভরতা), `currentMode()`, `validate()`।
  - `states()` নির্ভরতা মানে: দুটোই বন্ধ থাকলে storefront চালু হয়; যার উপর নির্ভর করে সেটা বন্ধ হলে নির্ভরশীলটাও বন্ধ হয়।
  - `save()` এখন আগের সেভ করা মানের সাথে মেশায়।
- **`Support/SalesChannels` + `BlockOfflineChannel` middleware:** অনলাইন-শুধু ১২টা রিসোর্স/পেজ আর Create order মেনুতে লুকায় আর 404 দেয়।
- **ওয়েবসাইট:**
  - API গ্রুপে `module:storefront` যোগ হয়েছে।
  - `SpaController` দেখায় `storefront/shop-info` পাতা।
  - `SeoController` বদলেছে: robots, sitemap আর ফিড।
- **অ্যাডমিন:**
  - `ModuleSettings`: Business type রেডিও, ধূসর নির্ভরশীল সুইচ, সেভের আগে যাচাই।
  - Dashboard (`DashboardData::cards`, blade): শুধু-দোকানের কার্ড, Shop counters, ধরন অনুযায়ী Quick Actions।
  - ListOrders-এর ট্যাব, Create Order বাটন আর SettingsHub-এর কার্ড বদলেছে।
  - GeneralSettings-এ `opening_hours` আর `map_url` যোগ হয়েছে।
- **ইনস্টলার:** `app:install --mode`।
- **মাইগ্রেশন নেই** (সেটিং JSON-এ নতুন key)।
- **টেস্ট:** `BusinessModesTest` (৪টা):
  - প্রিসেট আর নির্ভরতা।
  - শুধু POS: API/সাইট/SEO/অ্যাডমিন বন্ধ, পরিচয় পাতা, `javascript:` লিংক বাদ, আবার চালু করলে ডাটা অক্ষত।
  - Modules পেজ: শুধু owner, ভুল বাছাই আটকায়, POS + ভেন্ডর চলে।
  - ইনস্টলারের `--mode`।
  - মোট ২১৫টা টেস্ট পাস।
- **জানা সীমা:**
  - অনলাইন বন্ধের পরে পুরনো কুরিয়ার অর্ডার অ্যাডমিন থেকে দেখা যায় শুধু Orders তালিকায়। Shipments পেজ লুকানো থাকে, সিঙ্ক চলতে থাকে।

### 2026-12-03 — POS মডিউল (v1.8.0) ✅
- **মালিক:** "প্রস্তাব মতো" (plan.md §১৪.খ-এর ৪টা সিদ্ধান্তে প্রস্তাবিত বিকল্প)। ফেজ ১১-এর সম্প্রসারণ, নতুন ফেজ খোলা হয়নি।
- **মাইগ্রেশন:** `2026_12_03_230000_create_pos_tables`।
  - নতুন টেবিল: pos_terminals, pos_sessions, pos_cash_movements, pos_holds, order_payments।
  - orders-এ: pos_session_id, warehouse_id; source/payment_method-এ `pos`; area_type NULL হতে পারে।
  - রোল `cashier`।
- **`Services/Pos/PosService`:**
  - শিফট খোলা/বন্ধ (প্রত্যাশিত ক্যাশ, পার্থক্য), Cash in/out।
  - `quote`: PriceCalculator, ক্যাশিয়ারের ছাড়ের সীমা (`pos.max_discount_percent`), কাউন্টারের দোকানের স্টক।
  - `checkout`, এক ট্রানজ্যাকশনে: অর্ডার (pos, Delivered) → আইটেম → স্টক (দোকান আগে) → কুপন → ওয়ালেট → পেমেন্ট লাইন। ক্যাশব্যাক আর ভেন্ডরের আয় হয় commit-এর পরে।
  - `collectDue`: পুরনো বাকি আগে শোধ হয়।
  - `summary`: Z-রিপোর্টের হিসাব।
- **অন্য জায়গায় বদল:**
  - `StockService::sellOrder`: অর্ডারের `warehouse_id` আগে নেয়।
  - `PriceCalculator::quote`: `maxQty` আর `extraDiscount` যোগ হয়েছে।
  - `AutoPoster::orderPaymentReceived`, observer-এ `OrderPayment`। ChartOfAccounts-এ 1040 Nagad।
  - `PartyLedger`: POS অর্ডারে পেমেন্ট লাইন দিয়ে হিসাব হয়।
  - Orders-এ "POS" ট্যাব আর পেমেন্ট পিল। Dashboard ডোনাটে রং।
- **অ্যাডমিন:**
  - `Pages/Pos/PointOfSale` (বিক্রির স্ক্রিন), `PosReport`, `PosSettings`।
  - `PosTerminalResource` (Counters), `PosSessionResource` (Shifts)।
  - `PosPrintController` (রসিদ, Z-রিপোর্ট)।
  - `CashierOnly` middleware, আর ক্যাশিয়ারের সাইডবারে শুধু POS।
  - Settings হাবে POS কার্ড।
- **টেস্ট:** `PosTest` (৪টা): ক্যাশ বিক্রি (স্টক, হিসাব, শিফট, রসিদ), split/বাকি/আদায়/লেজার, নিয়ম (দোকানের স্টক, ছাড়ের সীমা, বেশি টাকা), স্ক্রিন ফ্লো + Cashier + মডিউল বন্ধ। মোট ২১১টা টেস্ট পাস।
- **জানা সীমা:**
  - ফেরত/বদলের আলাদা POS স্ক্রিন নেই, Orders → Returned / Returns মডিউল দিয়ে হয়।
  - অফলাইন মোড নেই (মালিকের সিদ্ধান্ত)।
  - Cash in/out হিসাবে এন্ট্রি দেয় না। খরচ হলে Expenses-এ আলাদা এন্ট্রি দিতে হবে।

### 2026-12-03 — আলাদা Purchases/Suppliers মেনু, Customer ও Supplier ledger (v1.7.3) ✅
- **মালিকের অনুরোধ:** "Purchase & Suppliers আলাদা আলাদা পেজ করেন" আর "কাস্টমার লেজার, সাপ্লায়ার লেজার এই গুলো এড করেন"।
- **সাইডবার:** `Purchases ⌄` গ্রুপে Purchases · Suppliers · Supplier ledger; `Customers ⌄` গ্রুপে Customers · Customer ledger। পারচেজ পেজের শিরোনাম "Purchases"।
- **`Services/Ledger/PartyLedger`:**
  - সাপ্লায়ার: Received পারচেজ = বিল, `supplier_payments` = পেমেন্ট। পুরনো পারচেজে আলাদা পেমেন্ট লাইন না থাকলে `paid`-এর বাকি অংশ "Paid with purchase"। ব্যালান্স = `Supplier::due()`-এর সমান।
  - কাস্টমার: অর্ডার = বিল; ওয়ালেট, বিকাশ (রিফান্ডসহ), ডেলিভারিতে আদায় (total − advance) = পেমেন্ট; বাতিল/রিটার্ন = উল্টো এন্ট্রি, বাতিলে ওয়ালেট ফেরত।
- **পেজ:** `Filament/Pages/Ledgers/` (`PartyLedgerPage` base, `SupplierLedger` — purchases মডিউল, `CustomerLedger` — Customers-এর অনুমতি), ভিউ `party-ledger.blade.php`। তারিখ প্রিসেট, প্রিন্ট। Customers/Suppliers তালিকায় Ledger বাটন।
- **টেস্ট:** `PartyLedgerTest` (২টা), `AdminV3Test` মেনুর লেখা আপডেট। মোট ২০৭টা টেস্ট পাস।
- **POS:** মালিক POS মডিউলের পরিকল্পনা চেয়েছেন। plan.md §১৪.খ-তে খসড়া, মালিকের সিদ্ধান্তের অপেক্ষায়; কোড শুরু হয়নি।

### 2026-12-03 — ডোমেইন যাচাই (v1.7.2)
- Google Search Console / Facebook domain verification / Bing-এর meta tag সেটিং থেকে (`MetaInjector::verifications`, কোড পরিষ্কার করে শুধু নিরাপদ অক্ষর)। Pixel, CAPI, GTM, GA4 আগে থেকেই ছিল (ফেজ ৭)। টেস্ট: `SiteVerificationTest`।

### 2026-12-03 — নিরাপত্তা অডিট আর সমাধান (v1.7.1) ✅
- **মালিকের নির্দেশ:** সব এজেন্ট আর স্কিল দিয়ে পুরো সিকিউরিটি আর ডাটাবেস সিকিউরিটি চেক করে ঠিক করা।
- **কীভাবে:**
  - `security-audit-static` স্কিল চালানো হয়েছে।
  - চারটা এজেন্ট আলাদা আলাদা অংশ দেখেছে: অ্যাক্সেস কন্ট্রোল, ডাটাবেস, পেমেন্ট/ইনপুট, আর কনফিগ/ডিপেন্ডেন্সি/লাইভ হেডার।
  - ঠিক করার পর আলাদা code-reviewer এজেন্ট ফিক্সগুলো দেখেছে।
- **ফলাফল:** ১টা critical, ৩টা high, ৫টা medium আর কিছু low পাওয়া গেছে। সব ঠিক করা হয়েছে।
- **পুরো রিপোর্ট:** `deploy/security_audit_2026-12-03.local.md`। রিপো এখনো পাবলিক, তাই রিপোর্ট gitignored রাখা হয়েছে।
- **কোড আর ডিপেন্ডেন্সিতে পরিষ্কার পাওয়া গেছে:** SQL injection নেই, git-এ কখনো secret যায়নি, `composer audit` আর `npm audit`-এ ০টা সমস্যা।
- **আচরণে বদল:** ওয়ালেট এখন শুধু OTP-যাচাই করা ফোনের অ্যাকাউন্টে কাজ করে। ইমেইলে খোলা অ্যাকাউন্টে ফোন যোগ বা যাচাইয়ের ব্যবস্থা পরে যোগ করতে হবে।
- **টেস্ট:** `SecurityHardeningTest` (৮টা)। মোট ২০৪টা পাস।

### 2026-12-03 — ফেজ ১৫: Multi-vendor + Commission ✅
- **মডিউল:** `multivendor` ডিফল্ট বন্ধ। বন্ধ থাকলে ভেন্ডরের প্রোডাক্ট সাইটে দেখা যায় না (`Product::scopeVisible`), অ্যাডমিনের Marketplace মেনু লুকানো, `/vendor`-এ ঢোকা যায় না।
- **ভেন্ডর:** `/vendor/register` (সেটিং-এ বন্ধ করা যায়) বা অ্যাডমিন থেকে যোগ। `users.type = vendor`, অনুমোদনের আগে শুধু ড্যাশবোর্ড আর প্রোফাইল। সাসপেন্ড বা রিজেক্ট হলে লগইন বন্ধ আর প্রোডাক্ট লুকানো।
- **ভেন্ডর প্যানেল `/vendor`:** দ্বিতীয় Filament প্যানেল (একই থিম)। পাতাগুলো: ড্যাশবোর্ড, My products, Orders, Earnings, Wallet & withdraw, Shop profile।
  - **My products:** নতুন বা বদলানো প্রোডাক্ট "Waiting" থাকে। অনুমোদনের পর স্টক দোকানের গুদামে গোনা হয়। ভেন্ডর কেনা দাম, কমিশন বা ফিচার্ড বদলাতে পারে না।
  - **Orders:** কাস্টমারের ফোন বা ঠিকানা দেখানো হয় না।
- **কমিশন:** % বা প্রতি পিসে ৳ (বিক্রির টাকার বেশি নয়)।
  - কোন হার খাটবে: প্রোডাক্ট → ক্যাটাগরি (না থাকলে মূল ক্যাটাগরি) → ভেন্ডর → ডিফল্ট।
  - ডিফল্ট হার সেটিং থেকে আসে, কোডে কোনো হার লেখা নেই।
- **আয়:**
  - ডেলিভারি হলে প্রতিটা ভেন্ডর-আইটেমের একটা `sale` লাইন হয়।
  - ডেলিভারির পর ফেরত এলে উল্টো লাইন হয়: পুরো অর্ডার ফেরতে অর্ডারের স্ট্যাটাস থেকে, আংশিক ফেরতে রিটার্ন গ্রহণের সময় (`ReturnService::receive`)। যতটা বিক্রি হয়েছিল তার বেশি ফেরত ধরা হয় না।
  - হোল্ডের দিন পার হলে আয় ভেন্ডরের ওয়ালেটে যায়। এর জন্য `marketplace:settle` প্রতিদিন চলে, আর অ্যাডমিন "Settle now" দিয়ে আগেও পাঠাতে পারেন।
  - টাকা পাঠানোর পর ফেরত এলে ভেন্ডরের ওয়ালেট মাইনাসে যেতে পারে। পরের আয় থেকে সেটা কেটে যায়।
- **টাকা তোলা:**
  - ভেন্ডর অনুরোধ দিলে টাকা সাথে সাথে ওয়ালেটে আটকে যায়। কিছু শর্ত আছে: সর্বনিম্ন পরিমাণের কম চাওয়া যায় না, ব্যালেন্সের বেশি চাওয়া যায় না, একসাথে একটার বেশি অনুরোধ রাখা যায় না।
  - অ্যাডমিন টাকা পাঠিয়ে "Mark paid" দেন (কোন হিসাব থেকে, TrxID), নইলে Reject করেন। Reject হলে টাকা ওয়ালেটে ফেরে।
- **স্টেটমেন্ট:** A4 প্রিন্ট (`/marketplace/statement/{vendor}`)। অ্যাডমিন যেকোনো ভেন্ডরেরটা দেখতে পারেন, ভেন্ডর শুধু নিজেরটা।
- **হিসাব:**
  - বিক্রি আগের মতো পুরো দামে Sales-এ যায়। ভেন্ডরের মালের কেনা দাম ০, তাই COGS-এ যায় না।
  - আয়ের লাইনে Vendors' share of sales আর Vendor payable-এ এন্ট্রি হয়, ফেরতে তার উল্টো।
  - Payout হলে Vendor payable থেকে ক্যাশ, বিকাশ বা ব্যাংকে যায়।
  - তাই লাভ-ক্ষতিতে দোকানের কমিশন = Sales − Vendors' share।
- **স্টোরফ্রন্ট:** প্রোডাক্ট পেজে "Sold by" লিংক থাকে। সেটা `/products?vendor=slug`-এ যায়, যেখানে শিরোনামে দোকানের নাম দেখায়।
- **ধরা পড়া ভুল:** টেস্টে Livewire কল করার পর একই টেস্টের পরের পেজে 500 আসছিল (টেস্টের ভেতরের অবস্থা থেকে, আসল পেজে নয়)। অ্যাডমিন পেজের চেক আলাদা টেস্টে সরানো হয়েছে। ভেন্ডর রেজিস্ট্রেশনে একই ফোন নম্বর দিলে এখন DB-error নয়, পরিষ্কার মেসেজ দেখায়।
- **টেস্ট:** `MultivendorTest` (৬টা) — মোট ১৯৬টা পাস। ব্রাউজারে ১৩টা পেজ ১৩৬৬px-এ খুলে দেখা হয়েছে: আড়াআড়ি স্ক্রল নেই, JS error নেই। রেজিস্ট্রেশন পেজ মোবাইলে (৩৯০px) দেখা হয়েছে।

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
