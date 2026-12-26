<?php

namespace App\Filament\Pages;

use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** সাইটের সাধারণ তথ্য: যোগাযোগ, ঠিকানা, সোশ্যাল লিংক */
class GeneralSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'General';
    protected static ?string $title = 'General settings';
    protected static ?int $navigationSort = 1;
    protected static string $view = 'filament.pages.general-settings';

    /** ফর্মের key → settings key */
    private const FIELDS = [
        'site_name', 'tagline_en', 'phone', 'whatsapp_number', 'email',
        'address_en', 'facebook_url', 'messenger_url', 'instagram_url',
        'youtube_url', 'tiktok_url', 'about_en', 'returns_window', 'cashback_percent', 'points_taka_per_point', 'points_min_convert', 'weekly_off', 'office_start', 'office_end', 'late_grace', 'early_grace', 'overtime_auto', 'overtime_min',
        'roster_on', 'commission_on', 'late_cut_every', 'payslip_sms', // v1.47.0
    ];

    /** ফর্মের key → ব্র্যান্ড ছবির settings key (ফেজ ৯ — White-label) */
    private const IMAGES = ['logo' => Brand::LOGO, 'logo_round' => Brand::LOGO_ROUND, 'favicon' => Brand::FAVICON];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return \App\Support\Permissions::canOpen(static::class);
    }

    public function mount(SettingsRepository $settings): void
    {
        $data = collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => $settings->get('general.'.$f)])->all();
        foreach (self::IMAGES as $f => $key) {
            $v = (string) $settings->get($key);
            // public/ ফোল্ডারের ফাইল (/images/...) আপলোড-বক্সে দেখানো যায় না — helper text-এ দেখায়
            $data[$f] = $v !== '' && ! str_starts_with($v, '/') ? $v : null;
        }
        $data['admin_brand'] = $settings->get(Brand::ADMIN_NAME_MODE) === 'custom' ? 'custom' : 'company';
        $data['admin_brand_text'] = $settings->get(Brand::ADMIN_NAME);
        // প্রোডাক্ট পেজের অর্ডার বাটন: '0' = বন্ধ, খালি = চালু
        $data['product_whatsapp'] = $settings->get('general.product_whatsapp') !== '0';
        $data['product_call'] = $settings->get('general.product_call') !== '0';
        $data['order_list_products'] = $settings->get(\App\Filament\Resources\OrderResource::LIST_PRODUCTS) === '1';
        $data['wholesale_discount'] = $settings->get(\App\Services\Wholesale\Wholesale::DISCOUNT);
        $data['wholesale_min_order'] = $settings->get(\App\Services\Wholesale\Wholesale::MIN_ORDER);
        $data['rider_fee'] = $settings->get(\App\Services\Rider\Riders::FEE);
        $aff = \App\Services\Affiliate\Affiliates::class;
        $data['aff_rate'] = $settings->get($aff::RATE);
        $data['aff_cookie_days'] = $settings->get($aff::COOKIE_DAYS);
        $data['aff_hold_days'] = $settings->get($aff::HOLD_DAYS);
        $data['aff_min_payout'] = $settings->get($aff::MIN_PAYOUT);
        $data['aff_auto_approve'] = $settings->get($aff::AUTO_APPROVE) === '1';
        $fb = \App\Services\Feedback\Feedback::class;
        $data['fb_hours'] = $settings->get($fb::HOURS);
        $data['fb_daily_max'] = $settings->get($fb::DAILY_MAX);
        $data['fb_shop'] = $settings->get($fb::SHOP) === '1';
        $data['po_days'] = $settings->get(\App\Services\Inventory\PurchaseOrders::DAYS);
        $data['rp_terms'] = $settings->get(\App\Services\Repair\Repairs::TERMS);
        $data['rp_ready_sms'] = (string) $settings->get(\App\Services\Repair\Repairs::READY_SMS, '1') === '1';
        $data['qt_valid_days'] = $settings->get(\App\Services\Quotation\Quotations::VALID_DAYS);
        $data['qt_terms'] = $settings->get(\App\Services\Quotation\Quotations::TERMS);
        $or = \App\Services\Report\OwnerReport::class;
        $data['or_time'] = $settings->get($or::TIME) ?: $or::DEFAULT_TIME;
        $data['or_phones'] = $settings->get($or::PHONES);
        $data['or_email'] = $settings->get($or::EMAIL);
        $data['or_wa_template'] = $settings->get($or::WA_TEMPLATE);
        $data['mushak_bin'] = $settings->get(\App\Services\Vat\Mushak::BIN);
        $data['preorder_advance'] = \App\Services\Order\PreOrders::advance();
        $data['min_order'] = $settings->get(\App\Services\Order\PriceCalculator::MIN_ORDER);
        $data['order_prefix'] = $settings->get(\App\Services\Order\OrderNumberGenerator::PREFIX);
        $data['sales_prefix'] = $settings->get(\App\Services\Sales\StoreSales::PREFIX);
        $data['sales_footer'] = $settings->get('sales.invoice_footer');
        $data['sales_terms'] = $settings->get('sales.invoice_terms');
        $data['sales_service'] = $settings->get('sales.service_center');
        $data['sales_warranty_hours'] = $settings->get('sales.warranty_hours');
        $data['free_over'] = $settings->get(\App\Services\Order\PriceCalculator::FREE_OVER);
        $this->form->fill($data);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Business')->columns(2)->schema([
                Forms\Components\TextInput::make('site_name')->required(),
                Forms\Components\TextInput::make('tagline_en')->label('Tagline'),
                Forms\Components\Textarea::make('address_en')->label('Address')->rows(2)->columnSpanFull(),
            ]),
            Forms\Components\Section::make('Logo & icon')->columns(3)
                ->description('Shown on the website, landing pages, invoices and the admin panel. PNG or SVG with a transparent background works best.')
                ->schema([
                    Forms\Components\FileUpload::make('logo')->label('Main logo (wide)')->image()->disk('public')->directory('branding')->maxSize(2048)
                        ->helperText(fn () => self::currentHint(Brand::LOGO, 'Header, landing pages, invoices. About 3:2, e.g. 300×200.')),
                    Forms\Components\FileUpload::make('logo_round')->label('Small / round logo')->image()->disk('public')->directory('branding')->maxSize(2048)
                        ->helperText(fn () => self::currentHint(Brand::LOGO_ROUND, 'Footer and admin panel. Square, e.g. 256×256.')),
                    Forms\Components\FileUpload::make('favicon')->label('Browser icon (favicon)')->image()->disk('public')->directory('branding')->maxSize(512)
                        ->helperText(fn () => self::currentHint(Brand::FAVICON, 'Square PNG, 64×64 or larger.')),
                    // লোগোর পাশের নাম কোডে লেখা থাকবে না: ডিফল্ট কোম্পানির নাম, চাইলে কাস্টম নাম (মালিক 2026-12-23)
                    Forms\Components\Radio::make('admin_brand')->label('Name at the top of the admin menu')
                        ->helperText('Shown only when no main (wide) logo is uploaded — with a logo, the menu shows just the logo.')
                        ->options(fn (Forms\Get $get) => [
                            'company' => 'Company name'.(filled($get('site_name')) ? ' ('.$get('site_name').')' : ''),
                            'custom' => 'Custom name',
                        ])
                        ->default('company')->inline()->inlineLabel(false)->live()->columnSpan(2)
                        ->helperText('Also shown on the admin login page. Always on one line: a long name gets a smaller font. Custom name: up to 24 characters.'),
                    Forms\Components\TextInput::make('admin_brand_text')->label('Custom name')->maxLength(24)
                        ->required(fn (Forms\Get $get) => $get('admin_brand') === 'custom')
                        ->visible(fn (Forms\Get $get) => $get('admin_brand') === 'custom'),
                ]),
            // হোম ডেলিভারি (plan.md §১৪.ঙ-ঘ) — টাকা অ্যাডমিন থেকে, কোডে হার্ডকোড নয়
            Forms\Components\Section::make('Home delivery')->columns(2)->visible(fn () => \App\Support\Modules::enabled('storefront'))
                ->description('Delivery areas and charges are in Settings → Delivery zones.')
                ->schema([
                    Forms\Components\TextInput::make('min_order')->label('Minimum order (website)')->numeric()->minValue(0)->prefix('৳')->placeholder('No minimum')
                        ->helperText('Website orders below this amount (before delivery) cannot be placed. Empty = no minimum.'),
                    Forms\Components\TextInput::make('free_over')->label('Free delivery from')->numeric()->minValue(0)->prefix('৳')->placeholder('Off')
                        ->helperText('Delivery charge becomes ৳0 when the products total reaches this. Empty = off.'),
                ]),
            Forms\Components\Section::make('Order numbers')->columns(2)->schema([
                Forms\Components\TextInput::make('order_prefix')->label('Order number starts with')->maxLength(6)->placeholder(\App\Services\Order\OrderNumberGenerator::DEFAULT_PREFIX)
                    ->rule('regex:/^[A-Za-z0-9]*$/')->helperText(fn ($state) => 'Letters/numbers only. Next order: '.(strtoupper((string) $state) ?: \App\Services\Order\OrderNumberGenerator::DEFAULT_PREFIX).'-'.now()->format('ymd').'-1'),
            ]),
            Forms\Components\Section::make('Sales invoices')->columns(2)->visible(fn () => \App\Services\Sales\StoreSales::on())->schema([
                Forms\Components\TextInput::make('sales_prefix')->label('Invoice number starts with')->maxLength(6)->placeholder(\App\Services\Sales\StoreSales::DEFAULT_PREFIX)
                    ->rule('regex:/^[A-Za-z0-9]*$/')->helperText(fn ($state) => 'Letters/numbers only. Like '.(strtoupper((string) $state) ?: \App\Services\Sales\StoreSales::DEFAULT_PREFIX).'-00001'),
                Forms\Components\TextInput::make('sales_footer')->label('Line at the bottom of the invoice')->maxLength(200)->placeholder("It's a system generated invoice, signature not required"),
                Forms\Components\TextInput::make('sales_service')->label('Service center address (optional)')->maxLength(200)
                    ->helperText('Shown under the shop address on the invoice.'),
                Forms\Components\TextInput::make('sales_warranty_hours')->label('Warranty complaint hours (optional)')->maxLength(60)->placeholder('11:00 AM to 6:00 PM'),
                Forms\Components\Textarea::make('sales_terms')->label('Terms on the invoice')->rows(5)->maxLength(2000)->columnSpanFull()
                    ->placeholder("Please keep the full box for warranty.\nGoods once sold will not be refunded or changed.")
                    ->helperText('One term per line. They print as a numbered list.'),
            ]),
            Forms\Components\Section::make('Orders list')->schema([
                Forms\Components\Toggle::make('order_list_products')->label('Show product names and quantity in the Orders list')
                    ->helperText('Off: the list shows only the number of items (e.g. "1 Item").'),
            ]),
            Forms\Components\Section::make('Wholesale (dealers)')->columns(2)->visible(fn () => \App\Services\Wholesale\Wholesale::on())->schema([
                Forms\Components\TextInput::make('wholesale_discount')->label('Default dealer discount (%)')->numeric()->minValue(0)->maxValue(90)->placeholder('0')
                    ->helperText('For products with no dealer price. 0 = dealers pay the normal price for those.'),
                Forms\Components\TextInput::make('wholesale_min_order')->label('Dealer minimum order (website)')->numeric()->minValue(0)->prefix('৳')->placeholder('Same as normal')
                    ->helperText('Replaces the normal minimum order for logged-in dealers.'),
            ]),
            Forms\Components\Section::make('Affiliates')->columns(2)->visible(fn () => \App\Services\Affiliate\Affiliates::on())->schema([
                Forms\Components\TextInput::make('aff_rate')->label('Default commission (%)')->numeric()->minValue(0)->maxValue(50)->placeholder('5')
                    ->helperText('Of the product price after discount (not delivery). A category or an affiliate can have its own %.'),
                Forms\Components\TextInput::make('aff_cookie_days')->label('Link remembered for (days)')->numeric()->integer()->minValue(1)->maxValue(365)->placeholder('30')
                    ->helperText('An order within this many days of clicking the link counts. The last link clicked wins.'),
                Forms\Components\TextInput::make('aff_hold_days')->label('Days after delivery before it can be withdrawn')->numeric()->integer()->minValue(0)->maxValue(90)->placeholder('7')
                    ->helperText('Returned or cancelled within this time = no commission.'),
                Forms\Components\TextInput::make('aff_min_payout')->label('Minimum withdrawal')->numeric()->minValue(0)->prefix('৳')->placeholder('500'),
                Forms\Components\Toggle::make('aff_auto_approve')->label('Approve new affiliates automatically')
                    ->helperText('Off: you approve each application under Marketing → Affiliates.'),
            ]),
            Forms\Components\Section::make('Feedback after delivery')->columns(3)->visible(fn () => \App\Services\Feedback\Feedback::on())->schema([
                Forms\Components\TextInput::make('fb_hours')->label('Send SMS after delivery (hours)')->numeric()->integer()->minValue(1)->maxValue(240)->placeholder('24')
                    ->helperText('Sent between 10 AM and 8 PM. One SMS per order, and at most one per customer in 7 days.'),
                Forms\Components\TextInput::make('fb_daily_max')->label('Most SMS in one day')->numeric()->integer()->minValue(0)->maxValue(5000)->placeholder('50')
                    ->helperText('Each SMS costs money. 0 = stop sending.'),
                Forms\Components\Toggle::make('fb_shop')->label('Also ask after shop sales')->inline(false)->helperText('Off: only orders that are delivered.'),
            ]),
            Forms\Components\Section::make('Purchase orders')->columns(2)->visible(fn () => \App\Services\Inventory\PurchaseOrders::on())->schema([
                Forms\Components\TextInput::make('po_days')->label('Days of stock to keep')->numeric()->integer()->minValue(1)->maxValue(180)->placeholder('15')
                    ->helperText('Reorder suggestions buy enough for this many days.'),
            ]),
            Forms\Components\Section::make('Repairs')->columns(2)->visible(fn () => \App\Services\Repair\Repairs::on())->schema([
                Forms\Components\Textarea::make('rp_terms')->label('Terms printed on the job card and the bill')->rows(3)->maxLength(2000)
                    ->placeholder('e.g. Please collect your item within 30 days.'),
                Forms\Components\Toggle::make('rp_ready_sms')->label('Send an SMS when a job is ready')->inline(false)->helperText('Staff can still turn it off for one job.'),
            ]),
            Forms\Components\Section::make('Quotations')->columns(3)->visible(fn () => \App\Services\Quotation\Quotations::on())->schema([
                Forms\Components\TextInput::make('qt_valid_days')->label('Valid for (days)')->numeric()->integer()->minValue(1)->maxValue(365)->placeholder('7'),
                Forms\Components\Textarea::make('qt_terms')->label('Terms printed on every quotation')->rows(3)->maxLength(2000)->columnSpan(2)
                    ->placeholder('e.g. 50% advance. Delivery within 3 days. Prices may change after the date.'),
            ]),
            Forms\Components\Section::make('Owner daily report')->columns(2)->visible(fn () => \App\Services\Report\OwnerReport::on())
                ->description('A short summary of the day. Each SMS costs money: nothing is sent until you add a phone or email.')->schema([
                    Forms\Components\TimePicker::make('or_time')->label('Send at')->seconds(false)->native(true),
                    Forms\Components\TextInput::make('or_phones')->label('Phones (up to 3, comma separated)')->maxLength(60)->placeholder('017XXXXXXXX, 018XXXXXXXX'),
                    Forms\Components\TextInput::make('or_email')->label('Email (optional)')->email()->maxLength(120),
                    Forms\Components\TextInput::make('or_wa_template')->label('WhatsApp template name (optional)')->maxLength(60)
                        ->helperText('An approved WhatsApp template with one text field. Empty: SMS only.'),
                    Forms\Components\Actions::make([
                        Forms\Components\Actions\Action::make('or_test')->label('Send test now')->icon('heroicon-o-paper-airplane')->color('gray')
                            ->requiresConfirmation()->modalDescription('Saves these settings, then sends today\'s report now to the phones and email above.')
                            ->action(function () {
                                $this->save(app(SettingsRepository::class));
                                $r = app(\App\Services\Report\OwnerReport::class)->send(test: true);
                                \Filament\Notifications\Notification::make()->title($r['phones'] || $r['email'] ? 'Report sent to '.$r['phones'].' phone(s)'.($r['email'] ? ' and email' : '') : 'Add a phone or email first')
                                    ->{$r['phones'] || $r['email'] ? 'success' : 'warning'}()->send();
                            }),
                    ])->key('or_actions')->columnSpanFull(),
                ]),
            Forms\Components\Section::make('Own delivery riders')->visible(fn () => \App\Services\Rider\Riders::on())->schema([
                Forms\Components\TextInput::make('rider_fee')->label('Rider fee per delivery')->numeric()->minValue(0)->prefix('৳')->placeholder('0')
                    ->helperText('The rider keeps this from the cash for each delivered parcel (counted as courier & delivery charges). 0 = salaried riders, they give all the cash.'),
            ]),
            Forms\Components\Section::make('VAT Mushak')->visible(fn () => \App\Services\Vat\Mushak::on())->schema([
                Forms\Components\TextInput::make('mushak_bin')->label('Your BIN (VAT registration number)')->maxLength(20)
                    ->helperText('Printed on every Mushak 6.3 tax invoice. VAT rate: Accounting → Accounting settings.'),
            ]),
            Forms\Components\Section::make('Pre-orders')->visible(fn () => \App\Services\Order\PreOrders::on())->schema([
                Forms\Components\Toggle::make('preorder_advance')->label('Pre-order: take the delivery charge in advance (bKash)')
                    ->helperText('Mark products as "Pre-order" on the product page (Status box). Works only when bKash payment is on.'),
            ]),
            Forms\Components\Section::make('Returns')->columns(3)->visible(fn () => \App\Support\Modules::enabled('returns'))->schema([
                Forms\Components\TextInput::make('returns_window')->label('Customers can ask for a return within (days after delivery)')
                    ->numeric()->minValue(0)->maxValue(90)->placeholder('7')->helperText('0 = customers cannot request returns from their account (you can still create returns).'),
            ]),
            Forms\Components\Section::make('Wallet')->columns(3)->visible(fn () => \App\Support\Modules::enabled('wallet'))->schema([
                Forms\Components\TextInput::make('cashback_percent')->label('Cashback on delivered orders')->numeric()->minValue(0)->maxValue(50)->suffix('%')
                    ->placeholder('0')->helperText('Goes into the customer wallet (account holders only). 0 = no cashback.'),
                Forms\Components\TextInput::make('points_taka_per_point')->label('Loyalty points: taka per point')->numeric()->minValue(0)->maxValue(100)->step(0.01)
                    ->prefix('৳')->placeholder('0')->helperText('Customers convert their loyalty points into wallet money from their account. 0 = conversion off.'),
                Forms\Components\TextInput::make('points_min_convert')->label('Minimum points to convert')->numeric()->integer()->minValue(1)->maxValue(100000)
                    ->placeholder('1'),
            ]),
            Forms\Components\Section::make('HR')->columns(3)->visible(fn () => \App\Support\Modules::enabled('hrm'))->schema([
                Forms\Components\Select::make('weekly_off')->label('Weekly day off')->multiple()
                    ->options(collect(\App\Services\Hrm\HrService::WEEKDAYS)->mapWithKeys(fn ($d) => [$d => ucfirst($d)])->all())
                    ->afterStateHydrated(fn ($component, $state) => $component->state(is_string($state) && $state !== '' ? explode(',', $state) : ($state ?: ['friday'])))
                    ->dehydrateStateUsing(fn ($state) => implode(',', (array) $state)),
                Forms\Components\TimePicker::make('office_start')->label('Office starts at')->seconds(false)->placeholder('10:00'),
                Forms\Components\TimePicker::make('office_end')->label('Office ends at')->seconds(false)->placeholder('18:00'),
                Forms\Components\TextInput::make('late_grace')->label('Late after (minutes)')->numeric()->integer()->minValue(0)->maxValue(240)->placeholder('15')
                    ->helperText('Checking in later than office start + these minutes = Late in.'),
                Forms\Components\TextInput::make('early_grace')->label('Early out before (minutes)')->numeric()->integer()->minValue(0)->maxValue(240)->placeholder('0')
                    ->helperText('Leaving more than these minutes before office end = Early out.'),
                Forms\Components\Toggle::make('overtime_auto')->label('Overtime from attendance')->inline(false)
                    ->helperText('Payroll counts the time staff stay after office end as overtime (rate: basic ÷ 208 × 2 per hour).'),
                Forms\Components\TextInput::make('overtime_min')->label('Count overtime after (minutes)')->numeric()->integer()->minValue(0)->maxValue(240)->placeholder('30')
                    ->helperText('Staying less than this after office end is not overtime. Hours are rounded down to the half hour.'),
                Forms\Components\Toggle::make('roster_on')->label('Shift roster')->inline(false)
                    ->helperText('Different shifts for different people. Adds HR → Shift roster and HR → Shifts. Days not in the roster keep the office hours above.'),
                Forms\Components\Toggle::make('commission_on')->label('Sales commission')->inline(false)
                    ->helperText('Percent of each person\'s sales or target bonuses, added to payroll. Adds HR → Sales commission.'),
                Forms\Components\TextInput::make('late_cut_every')->label('Cut 1 day\'s pay for every … lates')->numeric()->integer()->minValue(0)->maxValue(31)->placeholder('0')
                    ->helperText('Example: 3 = three late days in a month cost one day\'s pay. 0 = no cut.'),
                Forms\Components\Toggle::make('payslip_sms')->label('SMS to staff when salary is paid')->inline(false)
                    ->helperText('Sends the month and amount to the employee\'s phone. Each payment is one SMS from your SMS balance.'),
            ]),
            Forms\Components\Section::make('Footer text')->schema([
                Forms\Components\Textarea::make('about_en')->label('About the shop')->rows(2)->maxLength(300),
            ]),
            Forms\Components\Section::make('Contact')->columns(3)->schema([
                Forms\Components\TextInput::make('phone')->tel()->required()->helperText('Number to call'),
                Forms\Components\TextInput::make('whatsapp_number')->tel()
                    ->helperText('With country code, e.g. 8801XXXXXXXXX'),
                Forms\Components\TextInput::make('email')->email(),
                Forms\Components\Toggle::make('product_whatsapp')->label('WhatsApp order button on product pages')
                    ->helperText('Needs a WhatsApp number above'),
                Forms\Components\Toggle::make('product_call')->label('Call to order button on product pages')
                    ->helperText('Uses the phone number above'),
            ]),
            Forms\Components\Section::make('Social links')->columns(2)->schema([
                Forms\Components\TextInput::make('facebook_url')->url(),
                Forms\Components\TextInput::make('messenger_url')->url()->placeholder('https://m.me/yourpage'),
                Forms\Components\TextInput::make('instagram_url')->url(),
                Forms\Components\TextInput::make('youtube_url')->url(),
                Forms\Components\TextInput::make('tiktok_url')->url(),
            ]),
        ]);
    }

    private static function currentHint(string $key, string $hint): string
    {
        $v = (string) app(SettingsRepository::class)->get($key);

        return $hint.(str_starts_with($v, '/') ? ' Current: '.$v.' (upload a file to replace it).' : '');
    }

    public function save(SettingsRepository $settings): void
    {
        $state = $this->form->getState();

        foreach (self::FIELDS as $field) {
            $settings->set('general.'.$field, $state[$field] ?? null);
        }
        $custom = ($state['admin_brand'] ?? 'company') === 'custom';
        $settings->set(Brand::ADMIN_NAME_MODE, $custom ? 'custom' : null);
        if ($custom) { // কোম্পানির নাম বাছলেও কাস্টম লেখাটা থেকে যায়, পরে আবার বাছা যায়
            $settings->set(Brand::ADMIN_NAME, mb_substr(trim((string) ($state['admin_brand_text'] ?? '')), 0, 24));
        }
        $settings->set('general.product_whatsapp', ($state['product_whatsapp'] ?? true) ? null : '0');
        $settings->set('general.product_call', ($state['product_call'] ?? true) ? null : '0');
        $settings->set(\App\Filament\Resources\OrderResource::LIST_PRODUCTS, ! empty($state['order_list_products']) ? '1' : null);
        if (\App\Services\Wholesale\Wholesale::on()) {
            $settings->set(\App\Services\Wholesale\Wholesale::DISCOUNT, filled($state['wholesale_discount'] ?? null) ? (string) max(0, min(90, (float) $state['wholesale_discount'])) : null);
            $settings->set(\App\Services\Wholesale\Wholesale::MIN_ORDER, filled($state['wholesale_min_order'] ?? null) ? (string) max(0, (float) $state['wholesale_min_order']) : null);
        }
        if (\App\Services\Feedback\Feedback::on()) {
            $fb = \App\Services\Feedback\Feedback::class;
            $settings->set($fb::HOURS, filled($state['fb_hours'] ?? null) ? (string) max(1, min(240, (int) $state['fb_hours'])) : null);
            $settings->set($fb::DAILY_MAX, filled($state['fb_daily_max'] ?? null) ? (string) max(0, min(5000, (int) $state['fb_daily_max'])) : null);
            $settings->set($fb::SHOP, ! empty($state['fb_shop']) ? '1' : null);
        }
        if (\App\Services\Inventory\PurchaseOrders::on()) {
            $settings->set(\App\Services\Inventory\PurchaseOrders::DAYS, filled($state['po_days'] ?? null) ? (string) max(1, min(180, (int) $state['po_days'])) : null);
        }
        if (\App\Services\Repair\Repairs::on()) {
            $settings->set(\App\Services\Repair\Repairs::TERMS, filled($state['rp_terms'] ?? null) ? trim($state['rp_terms']) : null);
            $settings->set(\App\Services\Repair\Repairs::READY_SMS, ! empty($state['rp_ready_sms']) ? '1' : '0');
        }
        if (\App\Services\Quotation\Quotations::on()) {
            $settings->set(\App\Services\Quotation\Quotations::VALID_DAYS, filled($state['qt_valid_days'] ?? null) ? (string) max(1, min(365, (int) $state['qt_valid_days'])) : null);
            $settings->set(\App\Services\Quotation\Quotations::TERMS, filled($state['qt_terms'] ?? null) ? trim($state['qt_terms']) : null);
        }
        if (\App\Services\Report\OwnerReport::on()) {
            $or = \App\Services\Report\OwnerReport::class;
            $t = substr((string) ($state['or_time'] ?? ''), 0, 5);
            $settings->set($or::TIME, preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t) ? $t : null);
            $settings->set($or::PHONES, implode(', ', $or::parsePhones($state['or_phones'] ?? null)) ?: null);
            $settings->set($or::EMAIL, filter_var(trim((string) ($state['or_email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null);
            $settings->set($or::WA_TEMPLATE, filled($state['or_wa_template'] ?? null) ? trim($state['or_wa_template']) : null);
        }
        if (\App\Services\Affiliate\Affiliates::on()) {
            $aff = \App\Services\Affiliate\Affiliates::class;
            $num = fn ($v, $min, $max) => filled($v) && is_numeric($v) ? (string) max($min, min($max, (float) $v)) : null;
            $settings->set($aff::RATE, $num($state['aff_rate'] ?? null, 0, 50));
            $settings->set($aff::COOKIE_DAYS, $num($state['aff_cookie_days'] ?? null, 1, 365));
            $settings->set($aff::HOLD_DAYS, $num($state['aff_hold_days'] ?? null, 0, 90));
            $settings->set($aff::MIN_PAYOUT, $num($state['aff_min_payout'] ?? null, 0, 10000000));
            $settings->set($aff::AUTO_APPROVE, ! empty($state['aff_auto_approve']) ? '1' : null);
        }
        if (\App\Services\Sales\StoreSales::on()) {
            $settings->set(\App\Services\Sales\StoreSales::PREFIX, filled($state['sales_prefix'] ?? null) ? strtoupper(trim((string) $state['sales_prefix'])) : null);
            $settings->set('sales.invoice_footer', filled($state['sales_footer'] ?? null) ? trim((string) $state['sales_footer']) : null);
            foreach (['sales_terms' => 'sales.invoice_terms', 'sales_service' => 'sales.service_center', 'sales_warranty_hours' => 'sales.warranty_hours'] as $f => $key) {
                $settings->set($key, filled($state[$f] ?? null) ? trim((string) $state[$f]) : null);
            }
        }
        if (\App\Services\Rider\Riders::on()) {
            $settings->set(\App\Services\Rider\Riders::FEE, filled($state['rider_fee'] ?? null) ? (string) max(0, (float) $state['rider_fee']) : null);
        }
        if (\App\Services\Vat\Mushak::on()) {
            $settings->set(\App\Services\Vat\Mushak::BIN, filled($state['mushak_bin'] ?? null) ? mb_substr(trim((string) $state['mushak_bin']), 0, 20) : null);
        }
        if (\App\Services\Order\PreOrders::on()) {
            $settings->set(\App\Services\Order\PreOrders::ADVANCE, ($state['preorder_advance'] ?? true) ? null : '0');
        }
        foreach (self::IMAGES as $f => $key) {
            $new = $state[$f] ?? null;
            $old = (string) $settings->get($key);
            // খালি রাখলে public/ ফোল্ডারের আগের লোগো থেকে যায়; আপলোড করা ফাইল মুছলে মুছে যায়
            if ($new || ! str_starts_with($old, '/')) {
                $settings->set($key, $new ?: null);
            }
        }

        foreach (['min_order' => \App\Services\Order\PriceCalculator::MIN_ORDER, 'free_over' => \App\Services\Order\PriceCalculator::FREE_OVER] as $f => $key) {
            $v = $state[$f] ?? null;
            $settings->set($key, $v !== null && $v !== '' && (float) $v > 0 ? (string) round((float) $v, 2) : null);
        }

        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($state['order_prefix'] ?? '')));
        $settings->set(\App\Services\Order\OrderNumberGenerator::PREFIX, $prefix !== '' ? substr($prefix, 0, 6) : null);

        Notification::make()->title('Settings saved')->success()->send();
    }
}
