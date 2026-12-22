# ইউজার ম্যানুয়াল

দোকানের মালিক, ম্যানেজার আর স্টাফদের জন্য পুরো সফটওয়্যারের বাংলা নির্দেশিকা। কোনো দোকানের নাম নেই, তাই যেকোনো ক্লায়েন্টকে দেয়া যায়।

| ফাইল | কী |
|---|---|
| `user-manual.pdf` | প্রিন্ট বা পাঠানোর জন্য (A4) |
| `user-manual.docx` | Word-এ এডিট করার জন্য |
| `user-manual.html` | ব্রাউজারে খোলার জন্য (নিচের ভাগগুলো জোড়া) |
| `parts/*.html` | মূল লেখা: এখানেই বদলাতে হবে |

## নতুন ফিচার এলে আবার বানানো
1. `parts/`-এর সংশ্লিষ্ট ফাইলে লেখা বদলান (বোতাম/মেনুর নাম কোড থেকে মিলিয়ে)।
2. জোড়া লাগানো: `cat parts/01-start.html parts/02-sales.html parts/03-stock.html parts/04-accounts.html parts/05-reference.html > user-manual.html`
3. PDF: `msedge --headless=new --no-pdf-header-footer --print-to-pdf=<পথ>\user-manual.pdf file:///<পথ>/user-manual.html`
4. Word: `class="steps"` আর `class="toc"` সরানো একটা কপি MS Word দিয়ে খুলে `.docx` হিসেবে সেভ (PowerShell `Word.Application` COM, `SaveAs2(..., 16)`)।

## স্ক্রিনশট আবার তোলা (`img/`)
ছবি নেয়া হয় **লোকাল ডেমো** থেকে, যাতে আসল কাস্টমারের তথ্য বা কোনো দোকানের নাম না আসে:
1. আলাদা ডেটাবেস (`gopickbd_manual`) বানিয়ে `DB_DATABASE=gopickbd_manual php artisan app:install --shop="Your Shop" --mode=all --admin-email=admin@example.com --admin-password=<যেকোনো> ...`, তারপর `db:seed --class='Database\Seeders\ComputerDemoSeeder'`।
2. সার্ভার (`public` ফোল্ডার থেকে): `DB_DATABASE=gopickbd_manual php -S 127.0.0.1:8014 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`
3. `MANUAL_PW=<পাসওয়ার্ড> PRODUCT_ID=<সিরিয়ালওয়ালা পণ্যের id> node tools/shots.js [ছবির নাম…]` (Playwright লাগবে; `PLAYWRIGHT` env-এ তার পথ দেয়া যায়)।
   - `subscription-banner` আর `subscription-expired` ছবি শুধু নাম ধরে চাইলে তোলা হয়, আর তার আগে ডেমোকে ওই অবস্থায় নিতে হয়: admin-এর `is_developer` বন্ধ, প্ল্যান Monthly, মেয়াদ ৫ দিন পরে (সতর্কবার্তা) বা ১০ দিন আগে (মেয়াদ শেষ), পেমেন্টের তথ্যে উদাহরণ নম্বর `01XXXXXXXXX`। ছবি তোলার পরে প্ল্যান Lifetime আর `is_developer` আবার চালু করুন। ড্যাশবোর্ডের ছবি নিন Developer বন্ধ রেখে, যাতে ওপরে "Developer" লেখা না আসে।
4. তারপর ওপরের মতো PDF আর Word আবার বানান। Word-এর জন্য `<img>`-এ `width="620"` দিতে হয়, আর খোলার পরে ছবির লিংক ভেঙে ফাইলের ভেতরে রাখতে হয় (`InlineShapes[*].LinkFormat.BreakLink()`)।
