<?php

namespace App\Support;

use App\Services\Settings\SettingsRepository;

/**
 * মডিউল চালু/বন্ধ (ফেজ ৯ — White-label)। শুধু Platform owner বদলাতে পারে (Settings → Modules)।
 * সেটিং `platform.modules` = JSON {key: bool}; না থাকলে ডিফল্ট।
 * বন্ধ মডিউলের মেনু, পেজ আর API দেখা যায় না (Filament canAccess + `module:` middleware)।
 */
class Modules
{
    public const KEY = 'platform.modules';

    /** key => [নাম, বিবরণ, ডিফল্ট চালু?, তৈরি হয়েছে কোন ফেজে (null = তৈরি)] */
    public const ALL = [
        'storefront' => ['Online store', 'The website shop: catalogue, cart, checkout, customer accounts, couriers (Pathao/Steadfast) & COD, bKash, delivery zones, minimum order & free delivery, banners, reviews, newsletter, abandoned carts. Off = the website opens the admin login instead and these menus hide.', true, null],
        'landing_pages' => ['Landing pages', 'Product landing pages for ads (/lp/...) with their own design and order form.', true, null],
        'purchases' => ['Purchase & suppliers', 'Purchase orders, receiving stock, supplier payments, supplier ledger.', true, null],
        'expenses' => ['Expenses', 'Expense entries and categories (also from the POS cash drawer), profit after expenses.', true, null],
        'visitors' => ['Visitor analytics', 'Visitor counts, sources and IP log of website visits.', true, null],
        'accounting' => ['Accounting', 'Double-entry books with plain-language Debit/Credit: chart of accounts, vouchers, ledgers, cash book, trial balance, P&L, balance sheet, VAT, opening balances. Sales, purchases, expenses, POS cash and shifts post automatically.', true, null],
        'inventory' => ['Inventory (multi-warehouse)', 'Warehouses, stock movements, transfers, stock count, batches & expiry. (Stock levels and barcode labels always work.)', true, null],
        'returns' => ['Returns & damage', 'Return requests (also from the customer account), courier returns, QC, refunds, damaged stock.', true, null],
        'wallet' => ['Wallet', 'Customer store credit: refunds, cashback, shop credit — spend at checkout.', true, null],
        'hrm' => ['HRM', 'Employees, attendance, leave, salary advances and monthly payroll with payslips.', true, null],
        'biometric' => ['Fingerprint attendance machine', 'Staff attendance comes in automatically from the fingerprint / face machine (ZKTeco and other ADMS "Cloud Server" machines): add the machine\'s serial number, give each employee their machine user ID, and the first punch of the day is check-in, the last is check-out (late after office start + 15 min). Or upload the machine\'s USB file. Hand-entered attendance and leave are never overwritten.', false, null],
        'pos' => ['POS (point of sale)', 'Sell in the shop: barcode scan, cash/card/bKash/split/due payments, thermal receipt or A4 invoice, shifts & Z-report, cash in/out with purpose, hold carts, counters, POS report, cashier sales report.', false, null],
        'loose' => ['Sell by weight (loose items)', 'Products sold by kg/litre with decimals (1.250 kg): weight box in POS, weight-label scale barcodes, step-wise quantity on the website, real weight at packing.', false, null],
        'multivendor' => ['Multi-vendor & commission', 'Vendors with their own panel (/vendor), product approval, commission, vendor wallet and payouts.', false, null],
        'branches' => ['Multi-branch', 'Several shops/branches: staff work in their own branch; orders, POS, cash, expenses, accounts (one company, branch-wise view), HR and reports per branch; branch code in order numbers; see stock in other branches. Online orders ship from the online (default) warehouse.', false, null],
        'auto_call' => ['Auto confirmation call', 'Calls new cash-on-delivery website orders automatically: the customer presses 1 to confirm, 2 to cancel or 3 to talk to you. Needs a call service account (test mode until then).', false, null],
        'due_book' => ['Due book', 'Shop (POS) customers who owe you: one list with total due and age, collect from the list, split a bill into instalments, SMS reminders (by hand or automatically), due collection report. Works with POS.', false, null],
        'vat_mushak' => ['VAT Mushak (NBR)', 'Mushak 6.3 tax invoice for each order, 6.2 sales and 6.1 purchase registers (CSV), monthly return figures (9.1): VAT on sales − VAT on purchases. Your BIN and buyers\' / suppliers\' BIN. Uses the VAT rate from Accounting settings.', false, null],
        'production' => ['Production (BOM)', 'Make your own products: a recipe of materials for each product, "Make products" takes materials out of stock and puts finished products in, with the real cost (materials + artisan wages + other costs). Wages are booked in Accounting.', false, null],
        'riders' => ['Own delivery riders', 'Your own delivery staff instead of (or with) a courier: give confirmed orders to a rider, the rider marks delivered / could not deliver / returned on their phone, cash with each rider, receive cash (COD) from riders, optional fee per delivery.', false, null],
        'wholesale' => ['Wholesale & dealer (B2B)', 'Dealer prices per product (or a % off), minimum quantity and minimum order for dealers. Customers apply from their account, you approve; dealers get dealer prices on the website (logged in), at the POS and on orders you create. Credit limit for shop due.', false, null],
        'helpdesk' => ['Helpdesk', 'Customer questions and complaints as tickets: customers open them from their account (or staff from a phone call), reply and internal notes, assign to staff, SMS on reply, time to first reply and to solve.', false, null],
        'preorder' => ['Pre-order & subscription', 'Pre-order: products marked "Pre-order" can be ordered when out of stock (with an expected ship date). Subscription: a customer repeats an order every week, 2 weeks or month and the order is created automatically.', false, null],
        'field_sales' => ['Field sales (SR)', 'Sales representatives (SR) visit shops on their routes: take orders on the phone (dealer prices apply), mark no order with a reason or shop closed, add new shops. Monthly targets, achievement and strike rate per SR. SR orders come into Orders (source Field sales).', false, null],
        'customer_app' => ['Customer mobile app (PWA)', 'Customers install your website like an app (home-screen icon with your logo, opens full-screen, works on slow internet, offline page). Push notifications: order confirmed / shipped / delivered / cancelled for logged-in customers, and offers you send to everyone who turned them on. No app store needed.', false, null],
        'locations' => ['Room, rack & shelf (find products)', 'Know where every product is kept: make rooms, racks and shelves, print a sticker for each shelf and scan products onto it. The place shows in the POS, Sales, Stock levels, stock count sheets and packing slips (in walking order). "Find product" shows the room, rack and shelf by name or barcode.', false, null],
        'serials' => ['Serial numbers & warranty', 'For cameras, phones, electronics: every piece has its own serial number. Scan or paste serials when receiving a purchase (or make your own numbers and print stickers), scan at the POS, assign serials to orders before the courier. Invoice shows serial and warranty date. Warranty check by serial / phone / invoice, warranty claims (repair, replace, send to supplier, repair charge), SMS to the customer, warranty check page on the website, reports.', false, null],
        'gift_cards' => ['Gift cards & vouchers', 'Sell gift cards or give free vouchers with a code. The customer adds the code to their Wallet (in their account, or at the POS) and spends it online or in the shop. Printable cards, expiry date, sold/used report.', false, null],
        'more_couriers' => ['More couriers', 'RedX, Paperfly and eCourier: one-click booking, bulk send and status tracking like Pathao and Steadfast. Each needs its own merchant account (API keys in Settings → Payment & messaging). Sundarban has no API: use "Other (manual)".', false, null],
        'more_gateways' => ['More payment gateways', 'SSLCommerz (cards, Rocket, Nagad, Upay and all mobile banking) and Nagad\'s own gateway: customers pay the full amount online at checkout and on landing pages. Needs a merchant account for each (keys in Settings → Payment & messaging).', false, null],
        'store_sales' => ['Sales (shop invoices)', 'Shop sales on their own page: Orders shows only online orders (website, landing pages, Facebook, WhatsApp, phone, SR); Sales lists sales made in the shop with their own A4 invoice (INV-00001) and POS sales. New sale: type the customer\'s phone, an existing customer\'s name, address and email fill in; a new customer is saved with the invoice. Cash, card, bKash, Nagad, bank, split or due.', false, null],
        'affiliate' => ['Affiliate / reseller', 'People share your products with their own link and earn a commission (%) on every delivered order that comes from it. Customers apply from their account, you approve; they see clicks, orders and commission, and ask to withdraw (bKash, Nagad, bank or wallet). Commission is booked in Accounting.', false, null],
        'offers' => ['Offers (flash sale, buy X get Y, combo, gift)', 'Flash sale with a countdown and a piece limit, buy X get Y free (or % off), combo price for products bought together, a free gift over an order amount. Prices are worked out automatically in the cart, checkout, orders you create and (if you choose) the POS. One offer per piece — the one that saves the customer most; coupons apply after the offer. Not on landing pages.', false, null],
        'owner_report' => ['Owner daily report', 'Every evening a short summary goes to up to 3 phones (WhatsApp if set up, otherwise SMS) and, if you like, an email: today\'s sales (online and shop), orders, cash in, new due and collected, expenses, low stock and absent staff. Set the time and numbers in Settings → General. Nothing is sent until you add a number.', false, null],
        'quotations' => ['Quotations / estimates', 'Give a customer a written price: products, discount, valid-until date and terms. Print an A4 or send an SMS link where the customer accepts or rejects. One click turns it into a sale or an order (stock and prices are checked again). A quotation does not hold stock.', false, null],
        'feedback' => ['Feedback after delivery', 'Some hours after an order is delivered the customer gets one SMS with a short link: 1–5 stars, a comment and a review of each product (reviews wait for your approval). A bad rating rings the staff bell and opens a Helpdesk ticket. Daily SMS limit in Settings → General.', false, null],
        'purchase_orders' => ['Purchase orders & reorder', 'Write an order to a supplier, print it or send the link by SMS, then receive what comes (part by part) — each receipt makes a normal purchase. Reorder suggestions work out how much to buy from the last 30 days of sales. Needs the Purchase & suppliers module.', false, null],
        'repairs' => ['Repair / service center', 'Job cards for things customers give for repair: slip, technician, status, parts taken from stock, advance, bill with service charge, due in the Due book. The customer gets an SMS when it is ready and can check the status online.', false, null],
        'garage' => ['Vehicle garage / workshop', 'For cars and motorcycles. A job card opens first with only the number plate, mobile and problem; then check-in (km, fuel, items, photos), inspection, estimate that the customer approves from an SMS link, work for each mechanic, final check, bill (parts and labour separate) and gate pass. Vehicle history, service reminders, packages, mechanic commission, outside work and profit report. Needs Repair / service center.', false, null],
        'pharmacy' => ['Pharmacy / medicine shop', 'For medicine shops. Generic name, strength, company and "needs prescription" for each medicine; buy in boxes with free pieces and discount, sell by strip or piece, stock always in pieces. Price from the MRP of the batch, never above it. Search by generic, show the same medicine of other companies, shelf and expiry at the counter. Doctor and patient for prescription medicines, batch and expiry on the receipt, medicine list from Excel, returns to the company before expiry, regular patients and reports. Needs POS and Inventory.', false, null],
        'appointments' => ['Appointment booking', 'Customers book a service, day and time on your own booking page (their mobile number is checked with an SMS code), or staff write it down. Working hours, breaks, closed days and staff leave are followed and the same time is never given twice. SMS reminder, cancel link, and in a garage one click opens the job card.', false, null],
        'contracts' => ['Service contracts & monthly bills', 'Yearly or monthly service contracts (AMC): the bill is made by itself every month, 3 months, 6 months or year and goes to the Due book. Warning 30 days before a contract ends. For a garage: all job cards of a company\'s vehicles on one monthly bill.', false, null],
        'membership' => ['Membership card', 'Tiers such as Silver, Gold and Platinum by how much a customer buys in a year. Members get the discount of their tier at the counter and in Sales by themselves. Printable card with a QR: scan it in POS and the customer is chosen. Never together with a coupon, offer price or cashback.', false, null],
        'emi' => ['EMI (sale on instalments)', 'Down payment and up to 36 monthly instalments on a shop sale, with guarantor, NID, papers and a printed agreement. Late fine and SMS before the date. The money is taken on the same bill, so the Due book and accounts always agree.', false, null],
        'sms_campaigns' => ['SMS campaigns', 'Send an offer by SMS to chosen customers: last purchase, how much they bought, area, group. Shows how many people and the cost before sending, never sends at night, customers can stop it with a link, and shows the sales that came after.', false, null],
        'crm' => ['Leads (possible customers)', 'People who asked but have not bought yet: source, what they want, notes of each call, next call date, who looks after them. A reminder on the day to call, a quotation from the lead, and the lead becomes a customer when won. Staff can see only their own leads.', false, null],
        'budgets' => ['Budget', 'A monthly limit for each kind of expense. The real expense comes from Accounting by itself; staff are warned at 80% and 100%. Copy last month\'s limits with one click.', false, null],
        'loans' => ['Loans & owners\' money', 'Bank and personal loans you took: monthly schedule with the loan part and the interest separate, reminder before the date. Money the owners put in or take out. All vouchers go to Accounting by themselves.', false, null],
        'fleet' => ['Own vehicles', 'Your own cars, vans and motorcycles: fuel, repair and other costs, driver, kilometres and cost per kilometre. Warning 30 days before the fitness, tax token, insurance or route permit ends. Costs go to Expenses.', false, null],
        'recruitment' => ['Recruitment', 'Job posts on a public page (/jobs) where people apply and send a CV. Interview date with SMS, stages, and one click puts the person in the staff list.', false, null],
        'rentals' => ['Rentals', 'Give things on rent by the day or hour: calendar of what is free, no double booking, deposit, bill, late and damage money, printed agreement.', false, null],
        'fixed_assets' => ['Fixed assets & depreciation', 'A register of what the business owns: furniture, computers, vehicles, machines — price, who has it, how many years it lasts. Depreciation goes to the books by itself every month; selling or writing off an item books the gain or loss. Asset register to print or Excel. Needs the Accounting module.', false, null],
        'bank_recon' => ['Bank reconciliation', 'Upload the bank (or bKash/Nagad) statement as CSV or Excel. Lines with the same amount within 3 days match your books automatically; match the rest by hand or book bank charges and interest with one click. See what is missing on either side. Needs the Accounting module.', false, null],
        'social_inbox' => ['Social inbox', 'Messages from your Facebook Page, Instagram and WhatsApp in one place: reply, saved replies, give a conversation to a staff member, find the customer by phone number and create the order from there. Needs a Meta (Facebook) app that Meta has approved for messages; keys in Settings → Payment & messaging.', false, null],
        'ai_assistant' => ['AI assistant', 'Uses Claude (Anthropic). Writes the product description, SEO title and SEO description from the facts you give; suggests a reply in Helpdesk and Social inbox (staff reads it and sends it); answers questions about the shop from the reports each user may see. Needs your own Anthropic API key and a monthly limit, both in Settings → Payment & messaging.', false, null],
        // ---------- আসন্ন (তৈরি হয়নি — সবসময় বন্ধ; ৪র্থ ঘর = কবে, 'soon' = পরে ঠিক হবে)
        'offline_sync' => ['Offline sync (branch computers)', 'Run the admin/POS on a computer in each branch: it keeps working without internet and syncs with this site automatically when the connection is back. One computer per branch; products, prices and settings are changed here, branch sales/expenses/stock there. Conflict-free: every record has one owner.', false, null],
    ];

    /**
     * ব্যবসার ধরন (plan.md §১৪.গ): এক ক্লিকে এই ৪টা সুইচ বসে। বাকি মডিউল (হিসাব, স্টক...) বদলায় না।
     * key => [নাম, [storefront, pos, multivendor, landing_pages], (থাকলে) সাথে আর যেগুলো চালু হয়]
     * তৃতীয় ঘরের মডিউলগুলো শুধু চালু করে; বন্ধ হয় শুধু অন্য ধরনের INDUSTRY মডিউল (v1.50.0, plan.md §১৪.ঠ)।
     */
    public const MODES = [
        'online' => ['Online store only', [true, false, false, true]],
        'pos' => ['Shop only (POS)', [false, true, false, false]],
        'online_pos' => ['Online store + shop (POS)', [true, true, false, true]],
        'marketplace' => ['Marketplace (online + vendors)', [true, false, true, true]],
        'all' => ['Everything together', [true, true, true, true]],
        'garage' => ['Vehicle garage / workshop', [false, true, false, false], ['repairs', 'garage', 'store_sales', 'inventory', 'locations', 'purchases', 'purchase_orders', 'serials', 'accounting', 'expenses', 'due_book', 'hrm', 'owner_report']],
        'pharmacy' => ['Pharmacy / medicine shop', [false, true, false, false], ['pharmacy', 'inventory', 'locations', 'purchases', 'purchase_orders', 'returns', 'due_book', 'expenses', 'accounting', 'hrm', 'owner_report']],
    ];

    public const MODE_KEYS = ['storefront', 'pos', 'multivendor', 'landing_pages'];

    /** এক ধরনের ব্যবসার নিজের মডিউল: অন্য ধরন বাছলে (বা ধরন না বলে ইনস্টল করলে) বন্ধ থাকে; ডেটা মোছে না */
    public const INDUSTRY = ['garage', 'pharmacy'];

    /** নির্ভরতা: key => [কোন মডিউল লাগে (যেকোনো একটা; তৃতীয় ঘর true হলে সবগুলো), কারণ, সব লাগবে?] */
    public const NEEDS = [
        'landing_pages' => [['storefront'], 'Needs the online store.'],
        'multivendor' => [['storefront', 'pos'], 'Needs the online store or POS (somewhere to sell).'],
        'riders' => [['storefront'], 'Needs the online store: riders deliver website orders.'],
        'customer_app' => [['storefront'], 'Needs the online store: the app is your website.'],
        'more_couriers' => [['storefront'], 'Needs the online store: couriers deliver website orders.'],
        'more_gateways' => [['storefront'], 'Needs the online store: customers pay at the website checkout.'],
        'biometric' => [['hrm'], 'Needs HRM: punches become employee attendance.'],
        'gift_cards' => [['wallet'], 'Needs Wallet: the card amount goes to the customer\'s wallet.'],
        'offline_sync' => [['branches'], 'Needs Multi-branch: each computer works for one branch.'],
        'garage' => [['repairs'], 'Needs Repair / service center: vehicle job cards use its stock, advance and bill.'],
        'pharmacy' => [['pos', 'inventory'], 'Needs POS and Inventory: medicines are sold at the counter and kept in batches.', true],
        'membership' => [['pos', 'store_sales'], 'Needs POS or Sales: the member discount is given in the shop.'],
        'emi' => [['due_book'], 'Needs Due book: instalments are kept there.'],
        'budgets' => [['accounting'], 'Needs Accounting: the real expense comes from the books.'],
        'loans' => [['accounting'], 'Needs Accounting: loan money and interest go to the books.'],
        'fleet' => [['expenses'], 'Needs Expenses: fuel and repair costs are kept there.'],
        'recruitment' => [['hrm'], 'Needs HRM: a chosen person goes to the staff list.'],
        'locations' => [['inventory'], 'Needs Inventory (multi-warehouse): shelves belong to a warehouse.'],
        'branches' => [['inventory'], 'Needs Inventory (multi-warehouse): each branch keeps stock in its own warehouses.'],
    ];

    /** নির্ভরতা মিটছে না? $on = কোন মডিউল চালু তা বলে */
    public static function blocked(string $key, callable $on): bool
    {
        if (! isset(self::NEEDS[$key])) {
            return false;
        }
        $have = collect(self::NEEDS[$key][0])->filter(fn ($n) => (bool) $on($n))->count();

        return (self::NEEDS[$key][2] ?? false) ? $have < count(self::NEEDS[$key][0]) : $have === 0;
    }

    /** ধরনের সুইচগুলো => [key => bool] */
    public static function modeStates(string $mode): array
    {
        return array_combine(self::MODE_KEYS, self::MODES[$mode][1]) + array_fill_keys(self::MODES[$mode][2] ?? [], true)
            + array_fill_keys(self::INDUSTRY, false);
    }

    /** এখনকার অবস্থা কোন ধরনের সাথে মেলে; না মিললে 'custom' */
    public static function currentMode(?array $states = null): string
    {
        $states ??= self::states();
        // বাড়তি মডিউলওয়ালা ধরন (Garage...) আগে — নইলে "Shop only"-ও মিলে যেত
        foreach (collect(self::MODES)->sortByDesc(fn ($m) => count($m[2] ?? []))->keys() as $key) {
            $want = self::modeStates($key);
            if (array_intersect_key($states, $want) == $want) {
                return $key;
            }
        }

        return 'custom';
    }

    /** বাছাই ঠিক আছে কিনা: সমস্যা থাকলে বার্তা, না থাকলে null */
    public static function validate(array $states): ?string
    {
        $on = fn (string $k) => (bool) ($states[$k] ?? self::ALL[$k][2]);
        if (! $on('storefront') && ! $on('pos')) {
            return 'Keep at least one way to sell: the online store or POS.';
        }
        foreach (self::NEEDS as $key => [, $why]) {
            if ($on($key) && self::blocked($key, $on)) {
                return self::ALL[$key][0].': '.$why;
            }
        }
        // শাখা বন্ধ করা যায় না যদি একাধিক শাখা চালু থাকে (ডেটা এক শাখায় মিশে যেত)
        if (self::enabled('branches') && ! $on('branches') && \App\Models\Branch::where('is_active', true)->count() > 1) {
            return 'Multi-branch: switch off (or merge) the other branches first — only one active branch can remain.';
        }

        return null;
    }

    public static function isBuilt(string $key): bool
    {
        return isset(self::ALL[$key]) && self::ALL[$key][3] === null;
    }

    /** @return array<string, bool> */
    public static function states(): array
    {
        $saved = json_decode((string) app(SettingsRepository::class)->get(self::KEY, '{}'), true);
        $saved = is_array($saved) ? $saved : [];
        $out = [];
        foreach (self::ALL as $key => [, , $default]) {
            // তৈরি না হওয়া মডিউল সবসময় বন্ধ
            $out[$key] = self::isBuilt($key) && (bool) ($saved[$key] ?? $default);
        }
        // বিক্রির অন্তত একটা পথ থাকবেই
        if (! $out['storefront'] && ! $out['pos']) {
            $out['storefront'] = true;
        }
        // নির্ভরতা: যার উপর নির্ভর করে সেটা বন্ধ হলে নির্ভরশীলও বন্ধ
        foreach (self::NEEDS as $key => $_) {
            if ($out[$key] && self::blocked($key, fn ($n) => $out[$n])) {
                $out[$key] = false;
            }
        }

        return $out;
    }

    public static function enabled(string $key): bool
    {
        return self::states()[$key] ?? false;
    }

    /** @param array<string, bool> $states */
    public static function save(array $states): void
    {
        $clean = json_decode((string) app(SettingsRepository::class)->get(self::KEY, '{}'), true);
        $clean = is_array($clean) ? array_intersect_key($clean, self::ALL) : [];
        foreach (self::ALL as $key => $_) {
            if (self::isBuilt($key) && array_key_exists($key, $states)) {
                $clean[$key] = (bool) $states[$key];
            }
        }
        // ফার্মেসি চালু হলে মেয়াদ পেরোনো ওষুধ বিক্রি বন্ধ থাকে (পরে Batches & expiry থেকে বদলানো যায়)
        if (($clean['pharmacy'] ?? false) && ! self::enabled('pharmacy')) {
            app(SettingsRepository::class)->set(\App\Services\Inventory\Batches::BLOCK, '1');
        }
        app(SettingsRepository::class)->set(self::KEY, json_encode($clean));
    }
}
