# deploy.md — nokshirong.com লাইভ করার গাইড (cPanel শেয়ার্ড হোস্টিং)

> **শেষ আপডেট:** 2026-12-03 (§১৪ POS ফুল স্ক্রিন বাটন; POS কাউন্টার: থার্মাল প্রিন্টার, ক্যাশ ড্রয়ার, Chrome kiosk printing, বারকোড স্ক্যানার; আগে: ফেজ ৮)
>
> ⚠️ এই রিপো **পাবলিক**। সার্ভারের IP, ইউজারনেম, পাসওয়ার্ড বা কোনো key এই ফাইলে লিখবেন না। সেগুলো থাকবে শুধু `deploy/hosting.local.md`-এ (gitignored) আর সার্ভারের `.env`-এ।
> নিচে `CPUSER` মানে আপনার cPanel ইউজারনেম।

---

## ০. শুরুর আগে একবার যাচাই (cPanel)

| কী | কোথায় | যা লাগবে |
|---|---|---|
| PHP ভার্শন | **MultiPHP Manager** | nokshirong.com → **PHP 8.2 বা 8.3** |
| PHP extension | **Select PHP Version → Extensions** | `intl`, `gd`, `zip`, `fileinfo`, `pdo_mysql`, `mbstring`, `openssl`, `curl`, `xml`, `tokenizer`, `ctype` |
| PHP সীমা | **MultiPHP INI Editor** | `memory_limit` 256M, `upload_max_filesize` 128M, `post_max_size` 140M (`public/.user.ini`-এও দেয়া আছে — ল্যান্ডিং পেজের ভিডিও), `max_execution_time` 60 |
| টার্মিনাল | **Terminal** বা SSH | কমান্ড চালাতে লাগবে (না থাকলে §৯ দেখুন) |
| SSL | **SSL/TLS Status** | nokshirong.com আর www-এ AutoSSL ✅ |

> **CloudLinux সার্ভার হলে** (nokshirong.com-এর সার্ভার এমনই): cPanel-এর ea-php-তে `intl` না থাকলে Terminal-এ
> ```bash
> selectorctl --set-user-current=8.3
> selectorctl --enable-user-extensions=intl --version=8.3
> ```
> তখন PHP CLI-র পাথ `/opt/alt/php83/usr/bin/php` (নিচের `$PHP` আর cron-এ এটাই দিন)।

> 🔐 আগে চ্যাটে যে cPanel পাসওয়ার্ড শেয়ার করা হয়েছিল সেটা **বদলে নিন**, আর cPanel-এ **Two-Factor Authentication** চালু করুন।

---

## ১. লোকালে release zip বানানো (Windows)

```powershell
cd "E:\Sagor\Web Application Setup\nokshirong"
powershell -ExecutionPolicy Bypass -File deploy\build-release.ps1
```
ফলাফল: `deploy\release\nokshirong-YYYYMMDD-HHmm.zip` — ভেতরে `backend/` (vendor সহ, React build `public/app`-এ)। এতে `.env`, টেস্ট, লগ বা ব্যাকআপ থাকে না।

---

## ২. ডাটাবেজ তৈরি

cPanel → **MySQL® Databases**:
1. নতুন DB: `nokshirong` → নাম হবে `CPUSER_nokshirong`
2. নতুন ইউজার: `CPUSER_nrapp`, শক্ত পাসওয়ার্ড (Password Generator)
3. ইউজারকে DB-তে যোগ করে **ALL PRIVILEGES**

---

## ৩. ফাইল আপলোড

1. cPanel → **File Manager** → হোম ফোল্ডারে (`/home/CPUSER/`) `nokshirong` নামে ফোল্ডার।
2. zip ওখানে আপলোড করে **Extract** → `/home/CPUSER/nokshirong/backend/...`
3. **কোড কখনো `public_html`-এর ভেতরে রাখবেন না** — শুধু `backend/public` ওয়েবে খোলা থাকবে।

### ডকুমেন্ট রুট ঠিক করা (যেকোনো একটা)
- **A (সবচেয়ে ভালো):** cPanel → **Domains** → nokshirong.com → Document Root = `nokshirong/backend/public`।
- **B (প্রাইমারি ডোমেইনে রুট বদলানো না গেলে, টার্মিনাল লাগবে):**
  ```bash
  cd ~ && mv public_html public_html.old && ln -s nokshirong/backend/public public_html
  ```
  (`public_html.old`-এ কিছু দরকারি থাকলে আগে দেখে নিন।)

---

## ৪. `.env` তৈরি

1. `deploy/env.production.example` দেখে `/home/CPUSER/nokshirong/backend/.env` বানান (File Manager → New File)।
2. `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `MAIL_*`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `BACKUP_MAIL_TO` বসান।
3. ফাইলের permission **600** (শুধু মালিক পড়তে পারবে)।

---

## ৫. প্রথমবার কমান্ড (Terminal)

cPanel-এর PHP CLI ভার্শন ঠিক রাখতে পুরো পাথ ব্যবহার করুন (8.3 হলে `ea-php83`):
```bash
cd ~/nokshirong/backend
PHP=/opt/cpanel/ea-php82/root/usr/bin/php

$PHP artisan key:generate --force        # শুধু প্রথমবার! পরে বদলালে encrypted সেটিংস হারাবে
$PHP artisan app:install                 # ইনস্টলার: সার্ভার যাচাই → DB → দোকানের তথ্য → অ্যাডমিন → Platform owner → মডিউল → ডেমো (ঐচ্ছিক)
$PHP artisan optimize
$PHP artisan filament:optimize
chmod -R 775 storage bootstrap/cache
```
ইনস্টলার নিজেই `storage:link` করে। প্রশ্নগুলো option দিয়েও দেয়া যায় (`php artisan help app:install`)।

**NokshiRong-এর ইনস্টলে** (প্রথম ক্লায়েন্ট) ইনস্টলারের পরে প্রোফাইল চালান:
```bash
$PHP artisan db:seed --class="Database\Seeders\Clients\NokshiRongProfile" --force
```

### নতুন ক্লায়েন্ট (White-label, ফেজ ৯)
1. ক্লায়েন্টের জন্য আলাদা cPanel অ্যাকাউন্ট/সাবডোমেইন, আলাদা ডাটাবেস (মালিকের নিজের সার্ভারে — কোড ক্লায়েন্টকে দেয়া হয় না)।
2. একই release zip আপলোড, `.env` (APP_NAME, APP_URL, DB_*), তারপর `key:generate` আর `app:install`।
3. লগইন করে Settings → General-এ লোগো/favicon, Theme colors-এ রং, Delivery charges।
4. মডিউল: শুধু Platform owner (আপনি) → Settings → Modules।
5. Platform owner পরে বদলাতে: `php artisan app:platform-owner email@example.com [--create] [--revoke]`।

> `storage:link` কাজ না করলে: `ln -s ~/nokshirong/backend/storage/app/public ~/nokshirong/backend/public/storage`

---

## ৬. Cron (একটাই)

cPanel → **Cron Jobs** → Common Settings: *Once Per Minute*:
```
* * * * * cd /home/CPUSER/nokshirong/backend && /opt/cpanel/ea-php82/root/usr/bin/php artisan schedule:run >> /dev/null 2>&1
```
এই একটা cron থেকেই চলে: queue (মেসেজ, ফ্রড চেক, CAPI), টাকা-না-দেয়া অর্ডার বাতিল (প্রতি ঘণ্টা), কুরিয়ার সিঙ্ক (৩০ মিনিট), ব্যাকআপ (রাত ৩টা; শুক্রবার ছবিসহ), পুরনো লগ পরিষ্কার।

---

## ৭. HTTPS

1. **SSL/TLS Status** → AutoSSL চালান।
2. **Domains** → nokshirong.com → **Force HTTPS Redirect** চালু।
3. www → non-www (ঐচ্ছিক): **Redirects** থেকে `www.nokshirong.com` → `https://nokshirong.com` (301)।

---

## ৮. যাচাই

```bash
$PHP artisan app:live-check
```
সব **FAIL** ঠিক না হওয়া পর্যন্ত লাইভ ঘোষণা করবেন না। **WARN** মানে কোনো ফিচার এখনো বন্ধ।

তারপর ব্রাউজারে:
- [ ] `https://nokshirong.com` আর `/bn` খোলে, প্যাডলক দেখায়
- [ ] `https://nokshirong.com/admin` → লগইন
- [ ] `https://nokshirong.com/sitemap.xml`, `/robots.txt` খোলে
- [ ] `https://nokshirong.com/.env` → **403** (খুললে সাথে সাথে থামুন!)

---

## ৯. টার্মিনাল না থাকলে

cPanel → Cron Jobs-এ একবারের জন্য কমান্ড বসিয়ে ১ মিনিট পরে মুছে দিন, যেমন:
```
* * * * * cd /home/CPUSER/nokshirong/backend && /opt/cpanel/ea-php82/root/usr/bin/php artisan migrate --force >> storage/logs/deploy.log 2>&1
```
প্রতিটা কমান্ড (§৫) এভাবে একে একে চালান, `storage/logs/deploy.log` দেখে নিশ্চিত হন, তারপর cron মুছুন। `key:generate` এভাবে **একবারই** চালাবেন।

---

## ১০. অ্যাডমিনে প্রথম সেটআপ (লাইভের পরে)

1. **Settings → General:** সাইটের নাম, ফোন 01315556633, WhatsApp নম্বর, ঠিকানা, সোশ্যাল লিংক।
2. **Delivery zones:** ঢাকার ভিতরে/বাইরে চার্জ দিয়ে **চালু** করুন (না হলে চেকআউট হবে না)।
3. **Staff:** নিজের জন্য আলাদা অ্যাকাউন্ট, স্টাফদের Order staff রোল।
4. **Settings → Payment & messaging** — প্রতিটা আগে টেস্ট মোডে:

| সার্ভিস | প্রথমে | যাচাই | তারপর |
|---|---|---|---|
| বিকাশ | Mode = Sandbox, sandbox credential | sandbox নম্বরে টেস্ট অর্ডার → Paid হয় কিনা | Live credential + Mode = Live → **নিজের নম্বর থেকে ছোট একটা আসল অর্ডার** → অ্যাডমিন থেকে refund |
| SMS | Primary = BulkSMSBD | **শুধু নিজের নম্বরে** অর্ডার করে SMS আসে কিনা | Backup = GreenWeb |
| WhatsApp | টেমপ্লেট Meta-তে approve করানো | নিজের নম্বরে অর্ডার | Enable |
| Pathao | Mode = Sandbox | একটা অর্ডার "Send to courier" → consignment আসে কিনা | Live credential + Store ID |
| Steadfast | API key, secret | একটা আসল পার্সেল (নিজের ঠিকানায়) | Webhook URL Steadfast প্যানেলে বসান |
| Facebook | Pixel ID + CAPI token + **test event code** | Events Manager → Test events-এ Purchase দুইবার (Browser + Server) একই event ID-তে | test event code মুছে দিন |

> ⚠️ আসল কাস্টমারের নম্বরে টেস্ট মেসেজ পাঠাবেন না। আসল টাকার টেস্ট শুধু নিজের নম্বর থেকে, ছোট অঙ্কে।

5. **Pathao সাকসেস API (ফ্রড চেক):** Pathao মার্চেন্ট সাপোর্টের কাছে নিশ্চিত হন `/aladdin/api/v1/user/success` অফিসিয়ালি ব্যবহার করা যাবে কিনা। না গেলে Settings → Fraud check থেকে শুধু নিজস্ব হিস্ট্রি চলবে।
6. **Facebook Commerce Manager:** ক্যাটালগে Data feed = `https://nokshirong.com/feeds/facebook.csv` (দৈনিক)।
7. **Google Search Console:** ডোমেইন যোগ করে sitemap `https://nokshirong.com/sitemap.xml` জমা দিন।

---

## ১১. পরে আপডেট দেয়া

```bash
cd ~/nokshirong/backend
$PHP artisan down --retry=60                 # মেইনটেন্যান্স মোড
```
1. নতুন zip আপলোড করে extract — **`.env` আর `storage/` ওভাররাইট করবেন না**।
2. তারপর (আগে ব্যাকআপ — §১২):
```bash
$PHP artisan backup:run --no-mail
$PHP artisan app:update          # মাইগ্রেশন + asset + ক্যাশ; শেষে নিজেই সাইট চালু করে
$PHP artisan app:live-check
```
প্রতিটা ক্লায়েন্ট-ইনস্টলে একই কাজ। কোন ভার্শনে কী বদলেছে: রিপোর রুটে `CHANGELOG.md`।

### রোলব্যাক
আপডেটের আগে `nokshirong/backend`-এর কপি রাখুন (যেমন `backend.prev`)। সমস্যা হলে ফোল্ডার আগেরটায় ফিরিয়ে দিন। মাইগ্রেশন বদলে থাকলে §১২ দিয়ে আপডেটের আগের ব্যাকআপ restore করুন।

---

## ১২. ব্যাকআপ ও restore

- **স্বয়ংক্রিয়:** `storage/app/backups/` — দৈনিক DB (`db-*.sql.gz`), সাপ্তাহিক ছবি (`uploads-*.zip`) আর private ফাইল (`private-*.zip`: কর্মীর কাগজ, প্রেসক্রিপশন, ইনবক্সের ফাইল, শাখা সিংকের পরিচয়), ১৪ দিন রাখা হয়; শেষ ৩টা DB ব্যাকআপ সবসময় থাকে।
- **সার্ভারের বাইরে:** `.env`-এ `BACKUP_MAIL_TO` দিলে দৈনিক DB ব্যাকআপ ইমেইলে যায় (১৫MB পর্যন্ত)। এছাড়া মাসে একবার cPanel → **Backup** থেকে Full Backup নামিয়ে নিজের কাছে রাখুন।
- **হাতে ব্যাকআপ:** `$PHP artisan backup:run --with-uploads`
- **Restore:** cPanel → phpMyAdmin → DB নির্বাচন → Import → `db-….sql.gz`। ছবি: `uploads-….zip` → `storage/app/public`-এ extract। `private-….zip` → `storage/app/`-এ extract (**`storage/app/public`-এ কখনো নয়**, তাহলে কর্মীর NID সবার জন্য খুলে যাবে)।

> ⚠️ `APP_KEY` হারালে encrypted সেটিংস (বিকাশ/কুরিয়ার key) পড়া যাবে না — `.env`-এর একটা কপি নিরাপদ জায়গায় (পাসওয়ার্ড ম্যানেজার) রাখুন, **git-এ কখনো না**।

---

## ১৩. সমস্যা হলে

| লক্ষণ | দেখুন |
|---|---|
| 500 এরর | `storage/logs/laravel-*.log`; permission (`storage`, `bootstrap/cache` 775) |
| সাদা পেজ / "Storefront build not found" | `backend/public/app/index.html` আছে কিনা (release zip-এ থাকে) |
| ছবি দেখায় না | `public/storage` symlink (§৫) |
| SMS/WhatsApp/কুরিয়ার যায় না | cron চলছে কিনা (`app:live-check` → Cron), অ্যাডমিন → Message log, Shipments & COD; ডাটাবেজের `courier_logs` টেবিল |
| CSS/JS পুরনো দেখায় | ব্রাউজার হার্ড রিফ্রেশ; `optimize:clear` |
| লগইন হয় না (419) | `APP_URL`, `SESSION_DOMAIN`, `SANCTUM_STATEFUL_DOMAINS` ঠিক ডোমেইনে কিনা, HTTPS চালু কিনা |

## ১৪. POS কাউন্টারের কম্পিউটার: থার্মাল প্রিন্টার, ক্যাশ ড্রয়ার, বারকোড স্ক্যানার

উদাহরণ হিসেবে Xprinter XP-Q807K (৮০mm, 203dpi, অটো কাটার, ড্রয়ার 24V) ধরা হয়েছে। অন্য ESC/POS প্রিন্টারেও ধাপগুলো একই।

**ক. প্রিন্টার ইনস্টল (Windows)**
1. প্রিন্টারের সাথে আসা CD থেকে, বা Xprinter-এর ওয়েবসাইট থেকে "Xprinter Driver (58/76/80mm)" নামিয়ে ইনস্টল করুন। USB দিয়ে লাগান।
2. Settings → Printers → XP-Q807K → **Set as default** (ডিফল্ট প্রিন্টার বানান)।
3. Printer properties → **Printing preferences** → Paper/Advanced-এ যান:
   - Paper size: **80mm × 3276mm** (রোল)। ৫৮mm কাগজ হলে 58mm × 3276mm।
   - Margins: শূন্য।
4. Printer properties → **Device Settings** (মডেল অনুযায়ী "Cash Drawer" বা "Advanced" ট্যাব):
   - **Cash Drawer #1 → Open before printing** (বা "Open drawer at start of document")। প্রতিটা রসিদের সাথে ড্রয়ার খুলবে।
   - **Paper cut → Cut at end of document / each page**। ২ কপি দিলে প্রতিটা কপি আলাদা কাটা হবে।
5. ক্যাশ ড্রয়ার: ড্রয়ারের RJ11 তার প্রিন্টারের পেছনে **"DK" / "Cash Drawer"** পোর্টে লাগান। ড্রয়ার হতে হবে 24V, প্রিন্টার-চালিত (USB ড্রয়ার এভাবে চলে না)।
6. প্রিন্টারের "Print test page" দিয়ে দেখুন: কাগজ ছাপা হয়, কাটে আর ড্রয়ার খোলে কিনা।

**খ. ডায়ালগ ছাড়া প্রিন্ট: Chrome "kiosk printing" শর্টকাট**
1. ডেস্কটপে Chrome-এর শর্টকাট কপি করুন। নাম দিন "POS"।
2. শর্টকাটে রাইট-ক্লিক → Properties → **Target**-এর শেষে একটা স্পেস দিয়ে যোগ করুন:
   `--kiosk-printing --app=https://YOUR-DOMAIN/admin/pos`
   উদাহরণ: `"C:\Program Files\Google\Chrome\Application\chrome.exe" --kiosk-printing --app=https://YOUR-DOMAIN/admin/pos`
3. সব Chrome উইন্ডো বন্ধ করে (টাস্কবারের নিচের কোণেও যেন Chrome চালু না থাকে) এই শর্টকাট দিয়ে খুলুন, তারপর লগইন করুন।
4. এবার বিক্রি শেষ করলেই রসিদ সরাসরি ডিফল্ট প্রিন্টারে যাবে, প্রিন্ট ডায়ালগ আসবে না।
   - POS পেজে একবার **⛶ Full screen** চাপুন। সাইড মেনু আর টপবার লুকিয়ে যাবে, আর এই কম্পিউটারে সেটা মনে থাকবে। ফিরিয়ে আনতে "✕ Exit full screen" চাপুন বা Esc দিন।
5. প্রথমবার একবার সাধারণভাবে Ctrl+P দিয়ে দেখে নিন: Destination = XP-Q807K, Margins = None, Scale = 100%, "Headers and footers" বন্ধ। Chrome এই সেটিং মনে রাখে।
6. অ্যাডমিনে **POS settings** দেখে নিন:
   - Printer paper: 80mm।
   - Copies: ১।
   - "Print the receipt automatically after each sale" চালু।

**গ. বারকোড স্ক্যানার**
1. USB স্ক্যানার লাগালেই কিবোর্ডের মতো কাজ করে, কোনো ড্রাইভার লাগে না।
2. স্ক্যানারের ম্যানুয়ালের সেটআপ-বারকোড দিয়ে দেখে নিন: স্ক্যানের শেষে **Enter (CR suffix)** যায় কিনা। বেশিরভাগ স্ক্যানারে এটা ডিফল্টে চালু থাকে।
3. কিবোর্ড ভাষা **English** রাখুন। বাংলা কিবোর্ড (Avro/Bijoy) চালু থাকলে স্ক্যানের অক্ষর ভুল আসবে।
4. **POS স্ক্রিনে:**
   - একই প্রোডাক্ট আবার স্ক্যান করলে QTY ১ করে বাড়ে।
   - `5*` লিখে স্ক্যান করলে একসাথে ৫টা যোগ হয়।
   - কার্সর অন্য ঘরে থাকলেও স্ক্যান কার্টে যায়।
   - রসিদের বারকোড স্ক্যান করলে (ম্যানেজার হলে) সেই অর্ডার খোলে।
5. **প্রোডাক্টে বারকোড বসানো:** Products → Edit → **Barcode** ঘরে ক্লিক করে প্যাকেটের বারকোড স্ক্যান করুন।
   - বারকোড না থাকলে Inventory থেকে লেবেল প্রিন্ট করে প্রোডাক্টে লাগান। লেবেলে Barcode, না থাকলে SKU, না থাকলে `P{id}` ছাপা হয়।

