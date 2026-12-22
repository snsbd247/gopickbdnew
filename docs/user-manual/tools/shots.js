// ম্যানুয়ালের স্ক্রিনশট: লোকাল ডেমো (gopickbd_manual DB, "Your Shop") থেকে; নিয়ম ../README.md-তে। New sale-এ কার্টে পণ্য যোগ হয়, সেভ হয় না; POS-এ শিফট খোলে (শুধু লোকাল ডেমোতে চালাবেন)।
const { chromium } = require(process.env.PLAYWRIGHT || 'playwright');
const fs = require('fs');

const BASE = process.env.BASE || 'http://127.0.0.1:8014';
const OUT = require('path').join(__dirname, '..', 'img');
const email = 'admin@example.com';
const pass = process.env.MANUAL_PW; if (!pass) { console.log('set MANUAL_PW'); process.exit(1); }
if (!email || !pass) { console.log('no credentials'); process.exit(1); }
fs.mkdirSync(OUT, { recursive: true });

const only = process.argv.slice(2);

// দোকানের নাম/লোগো লুকানো
async function scrub(page, brand) {
  await page.evaluate((brand) => {
    const st = document.createElement('style');
    st.textContent = '.fi-logo img, .fi-sidebar-header img, .fi-topbar img.fi-logo { visibility: hidden !important; } [x-cloak]{display:none!important}';
    document.head.appendChild(st);
    if (!brand) return;
    const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    const re = new RegExp(brand.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'), 'gi');
    let n; while ((n = w.nextNode())) { if (re.test(n.nodeValue)) n.nodeValue = n.nodeValue.replace(re, 'Your Shop'); }
    document.querySelectorAll('input,textarea').forEach(i => { if (i.value && re.test(i.value)) i.value = i.value.replace(re, 'Your Shop'); });
    document.querySelectorAll('.fi-logo').forEach(l => { if (!l.textContent.trim()) { l.textContent = 'Your Shop'; l.style.fontWeight = '700'; } });
  }, brand);
}

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 800 }, deviceScaleFactor: 1, locale: 'en-US' });
  const page = await ctx.newPage();
  await page.goto(BASE + '/admin/login', { waitUntil: 'networkidle' });
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', pass);
  await Promise.all([page.waitForURL(u => !String(u).includes('/login'), { timeout: 30000 }), page.click('button[type=submit]')]);
  const title = await page.title();
  const brand = (title.split(' - ').pop() || '').trim();
  console.log('logged in; brand length', brand.length);

  async function shot(name, path, opts = {}) {
    if (only.length && !only.includes(name)) return;
    try {
      if (path) await page.goto(BASE + path, { waitUntil: 'networkidle', timeout: 45000 });
      await page.waitForTimeout(opts.wait || 1200);
      if (opts.before) await opts.before();
      await scrub(page, brand);
      await page.screenshot({ path: `${OUT}/${name}.jpg`, type: 'jpeg', quality: 82, fullPage: !!opts.full, clip: opts.clip });
      console.log('ok', name);
    } catch (e) { console.log('FAIL', name, e.message.split('\n')[0]); }
  }
  async function firstLink(listPath, re) {
    await page.goto(BASE + listPath, { waitUntil: 'networkidle' });
    const hrefs = await page.$$eval('a[href]', as => as.map(a => a.getAttribute('href')));
    return hrefs.find(h => re.test(h));
  }

  await shot('dashboard', '/admin');
  await shot('menu', null, { before: async () => { await page.goto(BASE + '/admin', { waitUntil: 'networkidle' }); }, clip: { x: 0, y: 0, width: 330, height: 800 } });
  await shot('orders-list', '/admin/orders');
  const ord = await firstLink('/admin/orders', /\/admin\/orders\/\d+$/);
  if (ord) await shot('order-view', new URL(ord, BASE).pathname, { full: true, clip: { x: 0, y: 0, width: 1366, height: 1420 } });
  await shot('order-create', '/admin/orders/create');
  await shot('products-list', '/admin/products');
  await shot('product-create', '/admin/products/create');
  await shot('product-details', '/admin/products/' + (process.env.PRODUCT_ID || '1'), { full: true, clip: { x: 0, y: 0, width: 1366, height: 1060 } });
  await shot('sales-list', '/admin/sales');
  const sale = await firstLink('/admin/sales', /\/admin\/sales\/\d+$/);
  if (sale) await shot('sale-view', new URL(sale, BASE).pathname);
  await shot('new-sale', '/admin/sales/new', {
    before: async () => {
      const box = page.locator('input[x-ref=box]').first();
      await box.click(); await box.type('cam', { delay: 60 }); await page.waitForTimeout(1500);
    },
  });
  await shot('new-sale-cart', '/admin/sales/new', {
    full: true,
    before: async () => {
      await page.fill('input[type=tel], input[id*=phone]', '01930006438').catch(() => {});
      await page.keyboard.press('Tab'); await page.waitForTimeout(1500);
      const box = page.locator('input[x-ref=box]').first();
      for (const t of ['Logitech C270', 'A4Tech PK-910H']) {
        await box.click(); await box.fill(''); await box.type(t, { delay: 40 }); await page.waitForTimeout(1500);
        await page.keyboard.press('Enter'); await page.waitForTimeout(1800);
      }
    },
  });
  await shot('pos', '/admin/pos');
  await shot('pos-sell', '/admin/pos', {
    before: async () => {
      const b = page.locator('button[wire\\:click="openShift"]');
      if (await b.count()) { await b.click(); await page.waitForTimeout(2500); }
      const tiles = page.locator('[wire\\:click^="add("]');
      for (let i = 0; i < 3 && i < await tiles.count(); i++) { await tiles.nth(i).click(); await page.waitForTimeout(1200); }
    },
  });
  await shot('pos-shifts', '/admin/pos/shifts');
  await shot('customers', '/admin/customers');
  await shot('due-book', '/admin/due-book');
  // v1.36.0: প্রোফাইল আর টাকা নেয়া (CUSTOMER_ID / SUPPLIER_ID — বাকি থাকা ডেমো কাস্টমার/সাপ্লায়ার)
  await shot('customer-profile', '/admin/customers/' + (process.env.CUSTOMER_ID || '1'), { wait: 3500 });
  await shot('receive-payment', '/admin/customers/' + (process.env.CUSTOMER_ID || '1'), { wait: 2500, before: async () => {
    await page.getByRole('button', { name: 'Receive payment' }).first().click();
    await page.waitForSelector('.nr-alloc', { timeout: 15000 });
    const amt = page.locator('.fi-modal-window input[type=number]').first();
    const due = Number(await amt.inputValue()); await amt.fill(String(Math.round(due * 0.6)));
    await amt.blur(); await page.waitForTimeout(2200);
  } });
  await shot('supplier-profile', '/admin/suppliers/' + (process.env.SUPPLIER_ID || '1'), { wait: 3500 });
  await shot('stock-levels', '/admin/stock');
  await shot('stock-movements', '/admin/inventory/movements');
  await shot('transfer-create', '/admin/inventory/transfers/create');
  await shot('serials', '/admin/inventory/serials');
  await shot('warranty-check', '/admin/warranty-check');
  await shot('warranty-claims', '/admin/warranty-claims');
  await shot('purchases', '/admin/purchases');
  await shot('purchase-create', '/admin/purchases/create');
  await shot('returns', '/admin/returns');
  await shot('shipments', '/admin/shipments');
  await shot('expenses', '/admin/expenses');
  await shot('accounting-reports', '/admin/accounting/reports');
  await shot('mis-reports', '/admin/mis-reports');
  await shot('landing-pages', '/admin/landing-pages');
  await shot('message-templates', '/admin/message-templates');
  await shot('roles', '/admin/roles');
  await shot('settings', '/admin/settings');
  await shot('general-settings', '/admin/general-settings');
  await shot('pos-settings', '/admin/pos/settings');
  // তালিকার নিচে Per page (৫০/১০০/২০০/৫০০)
  await shot('list-per-page', '/admin/products', { before: async () => { await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await page.waitForTimeout(500); } });
  // নিচের দুটো শুধু আলাদা অবস্থায় (README দেখুন): মেয়াদ শেষের ৭ দিনের মধ্যে, আর মেয়াদ শেষ হওয়ার পরে
  if (only.includes('subscription-banner')) await shot('subscription-banner', '/admin', { clip: { x: 0, y: 0, width: 1366, height: 300 } });
  if (only.includes('subscription-expired')) await shot('subscription-expired', '/subscription-expired');
  await browser.close();
})();
