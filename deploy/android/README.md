# Android অ্যাপ (TWA) — v1.41.0

এই অ্যাপ দোকানের ওয়েবসাইটটাকেই পুরো স্ক্রিনে খোলে (Trusted Web Activity)। দুটো অ্যাপ বানানো যায়:

| অ্যাপ | খোলে | নাম |
|---|---|---|
| `--type customer` | দোকান (`/`) | সাইটের নাম |
| `--type staff` | অ্যাডমিন প্যানেল (`/admin`) | "<নাম> Staff" |

নাম, রং আর আইকন সাইটের `/manifest.webmanifest` থেকে আসে। তাই **Customer app মডিউল চালু** থাকতে হবে।
কোডে কোনো দোকানের কিছু লেখা নেই।

## একবারের সেটআপ (Windows)

1. JDK 17 আর Android SDK command-line tools নামান (যেমন `C:\Users\<you>\android-tools\`)।
   - SDK-র ভেতরে `tools` নামে একটা junction লাগে, যেটা `cmdline-tools\latest`-এর দিকে যায়।
   - `sdkmanager --licenses` চালান, তারপর `"build-tools;36.1.0" "platforms;android-36"` ইনস্টল করুন।
2. `npm i -g @bubblewrap/cli` চালান।
3. `~/.bubblewrap/config.json` ফাইলে লিখুন: `{"jdkPath":"…\\jdk-17…","androidSdkPath":"…\\sdk"}`

## প্রতিটা দোকানের জন্য

1. **সাইনিং key** বানান, একবারই। রিপোর বাইরে রাখুন:
   ```
   keytool -genkeypair -keystore shop.jks -alias shop -keyalg RSA -keysize 2048 -validity 10000
   ```
   key হারালে আগের অ্যাপ আর আপডেট করা যাবে না, তাই ব্যাকআপ রাখুন।
2. **APK বানান:**
   ```
   BUBBLEWRAP_KEYSTORE_PASSWORD=… BUBBLEWRAP_KEY_PASSWORD=… node make-apk.mjs \
     --site https://shop.example --type customer --package com.example.shop \
     --keystore C:/keys/shop.jks --alias shop --version-code 1 --version-name 1.0.0 \
     --out C:/apps/shop/customer
   ```
   - ফলাফল: `C:/apps/shop/com.example.shop-1.0.0.apk`। Play Store-এর জন্য `.aab` ফাইলও তৈরি হয়।
   - আপডেট দেয়ার সময় `--version-code` এক বাড়ান।
3. **অ্যাডমিনে সেটিং দিন:** Settings → Payment & messaging → **Android app**।
   - দুই প্যাকেজের নাম দিন।
   - SHA-256 ফিঙ্গারপ্রিন্ট দিন। দেখতে: `keytool -list -v -keystore shop.jks -alias shop`।
   - Play Store-এ দিলে Play Console → App signing-এর ফিঙ্গারপ্রিন্টও যোগ করুন।
   - যাচাই করতে `https://shop.example/.well-known/assetlinks.json` খুলুন।
   - এটা ঠিক না থাকলে অ্যাপের উপরে ব্রাউজারের ঠিকানার বার দেখাবে।
4. ফোনে APK ইনস্টল করুন। ফোনে "Install unknown apps"-এর অনুমতি লাগবে।
   - ফোনে Chrome থাকা ভালো। না থাকলে অ্যাপ অন্য ব্রাউজারের ট্যাবে খোলে।
