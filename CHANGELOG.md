# CHANGELOG

ভার্শন নম্বর থাকে `backend/VERSION` ফাইলে (অ্যাপে `config('app.version')`)। নতুন রিলিজে এখানে **উপরে** যোগ করতে হয়, আর প্রতিটা ক্লায়েন্ট-ইনস্টলে `php artisan app:update` চালাতে হয়।

## 1.1.0 — 2026-12-03 (ফেজ ৯: White-label + মডিউল + ইনস্টলার)
- দোকানের নাম, লোগো, ছোট লোগো, favicon, ফুটারের লেখা — সব Settings → General থেকে; কোডে কোনো দোকানের নাম নেই।
- ওয়েবসাইটের রং Settings → Theme colors থেকে।
- Platform owner (`app:platform-owner`) আর Settings → Modules: মডিউল চালু/বন্ধ (Landing pages, Purchase, Expenses, Visitors; পরের মডিউলগুলো "coming")।
- নতুন ক্লায়েন্টের ইনস্টলার `php artisan app:install`, আপডেট `php artisan app:update`।
- ক্লায়েন্ট প্রোফাইল: `Database\Seeders\Clients\NokshiRongProfile`।
- মাইগ্রেশন: `users.is_platform_owner`।

## 1.0.0 — 2026-12-02 (ফেজ ১–৮)
- স্টোরফ্রন্ট, ল্যান্ডিং পেজ, অর্ডার, কাস্টমার অ্যাকাউন্ট, বিকাশ, SMS/WhatsApp, কুরিয়ার, ফ্রড চেক, রিপোর্ট, পারচেজ, খরচ, ভিজিটর, অ্যাডমিন v3।
