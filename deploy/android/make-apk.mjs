// Android অ্যাপ (TWA) বানানো — v1.41.0 (plan.md §১৪.জ-৯, Customer app)
// দোকানের নাম, রং, আইকন সাইটের /manifest.webmanifest থেকে আসে — এখানে কোনো দোকানের কিছু লেখা নেই।
//
// ব্যবহার (README.md দেখুন):
//   BUBBLEWRAP_KEYSTORE_PASSWORD=… BUBBLEWRAP_KEY_PASSWORD=… node make-apk.mjs \
//     --site https://shop.example --type customer --package com.example.shop \
//     --keystore C:/keys/shop.jks --alias shop --version-code 1 --version-name 1.0.0 --out C:/apps/shop-customer
//   --type staff  → অ্যাডমিন প্যানেল (/admin) খোলে, নাম "<দোকান> Staff"
// লাগে: Node 18+, `npm i -g @bubblewrap/cli`, ~/.bubblewrap/config.json-এ JDK 17 আর Android SDK-র পথ।

import { createRequire } from 'node:module';
import { execSync, spawnSync } from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';

const args = Object.fromEntries(process.argv.slice(2).reduce((acc, a, i, all) => {
    if (a.startsWith('--')) acc.push([a.slice(2), all[i + 1] && !all[i + 1].startsWith('--') ? all[i + 1] : 'true']);
    return acc;
}, []));
const need = (k) => { if (!args[k]) { console.error(`--${k} লাগবে`); process.exit(1); } return args[k]; };

const site = need('site').replace(/\/+$/, '');
const type = args.type || 'customer';
if (!['customer', 'staff'].includes(type)) { console.error('--type customer অথবা staff'); process.exit(1); }
const packageId = need('package');
const keystore = path.resolve(need('keystore'));
const alias = need('alias');
const out = path.resolve(need('out'));
const versionCode = parseInt(args['version-code'] || '1', 10);
const versionName = args['version-name'] || '1.0.0';
if (!process.env.BUBBLEWRAP_KEYSTORE_PASSWORD || !process.env.BUBBLEWRAP_KEY_PASSWORD) {
    console.error('BUBBLEWRAP_KEYSTORE_PASSWORD আর BUBBLEWRAP_KEY_PASSWORD env-এ দিন'); process.exit(1);
}
if (!fs.existsSync(keystore)) { console.error(`keystore নেই: ${keystore}`); process.exit(1); }

// global @bubblewrap/cli-এর সাথে আসা core
const globalRoot = execSync('npm root -g').toString().trim();
const req = createRequire(path.join(globalRoot, '@bubblewrap', 'cli', 'package.json'));
const { TwaManifest, TwaGenerator, ConsoleLog } = req('@bubblewrap/core');

const manifestUrl = new URL(`${site}/manifest.webmanifest`);
const res = await fetch(manifestUrl);
if (!res.ok) { console.error(`${manifestUrl} → HTTP ${res.status} (Customer app মডিউল চালু আছে?)`); process.exit(1); }
const web = await res.json();

const tm = TwaManifest.fromWebManifestJson(manifestUrl, web);
tm.packageId = packageId;
tm.signingKey = { path: keystore, alias };
tm.appVersionCode = versionCode;
tm.appVersionName = versionName;
tm.fallbackType = 'customtabs';
tm.generatorApp = 'shop-make-apk';
if (type === 'staff') {
    const base = web.short_name || web.name;
    tm.name = `${web.name} Staff`;
    tm.launcherName = args['launcher-name'] || `${base.length > 7 ? base.slice(0, 7).trim() : base} Staff`;
    tm.startUrl = '/admin';
    tm.shortcuts = [];
    tm.enableNotifications = false;
} else {
    tm.launcherName = args['launcher-name'] || tm.launcherName;
    tm.enableNotifications = true; // সাইটের push (VAPID) অ্যাপেও আসে
}

fs.mkdirSync(out, { recursive: true });
const manifestFile = path.join(out, 'twa-manifest.json');
fs.writeFileSync(manifestFile, JSON.stringify(tm.toJson(), null, 2));
console.log(`প্রজেক্ট বানানো হচ্ছে: ${tm.name} (${packageId}) → ${tm.host}${tm.startUrl}`);
await new TwaGenerator().createTwaProject(out, tm, new ConsoleLog('make-apk'));
// build যেন "প্রজেক্ট আপডেট করবেন?" প্রশ্ন না করে
fs.writeFileSync(path.join(out, 'manifest-checksum.txt'), crypto.createHash('sha1').update(fs.readFileSync(manifestFile)).digest('hex'));

// বাবলর‍্যাপ "gradlew.bat" নাম ধরে চালায়; কিছু Windows-এ বর্তমান ফোল্ডার থেকে exe খোঁজা বন্ধ থাকে — তাই প্রজেক্ট ফোল্ডার PATH-এ
const pathKey = Object.keys(process.env).find((k) => k.toLowerCase() === 'path') || 'PATH';
// AAB সই করতে jarsigner লাগে — বাবলর‍্যাপের কনফিগের JDK-র bin-ও PATH-এ
let jdkBin = '';
try {
    const cfg = JSON.parse(fs.readFileSync(path.join(process.env.USERPROFILE || process.env.HOME || '', '.bubblewrap', 'config.json'), 'utf8'));
    if (cfg.jdkPath) jdkBin = path.join(cfg.jdkPath, 'bin') + path.delimiter;
} catch { /* না থাকলে PATH-এর java */ }
const env = { ...process.env, [pathKey]: out + path.delimiter + jdkBin + process.env[pathKey] };
const r = spawnSync('bubblewrap build --skipPwaValidation', { cwd: out, stdio: 'inherit', shell: true, env });
if (r.status !== 0) { console.error('build ব্যর্থ'); process.exit(r.status || 1); }

const apk = path.join(path.dirname(out), `${packageId}-${versionName}.apk`);
fs.copyFileSync(path.join(out, 'app-release-signed.apk'), apk);
const aab = path.join(out, 'app-release-bundle.aab');
if (fs.existsSync(aab)) fs.copyFileSync(aab, path.join(path.dirname(out), `${packageId}-${versionName}.aab`));
console.log(`\nতৈরি: ${apk}`);
