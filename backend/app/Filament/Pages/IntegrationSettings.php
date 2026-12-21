<?php

namespace App\Filament\Pages;

use App\Models\MessageTemplate;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\HtmlString;

/**
 * বিকাশ, SMS, WhatsApp-এর credential (মালিকের সিদ্ধান্ত: অ্যাডমিন থেকে ইনপুট)।
 * গোপন মান encrypted সেভ হয়; ফর্মে আবার দেখানো হয় না (খালি রাখলে আগেরটাই থাকে)।
 */
class IntegrationSettings extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-key';
    protected static ?string $navigationGroup = 'Settings';
    protected static ?string $navigationLabel = 'Payment & messaging';
    protected static ?string $title = 'Payment & messaging';
    protected static ?int $navigationSort = 2;
    protected static string $view = 'filament.pages.general-settings';

    /** গোপন key — encrypted, ফর্মে আগের মান দেখায় না */
    private const SECRETS = [
        'payment.bkash.app_key', 'payment.bkash.app_secret', 'payment.bkash.username', 'payment.bkash.password',
        'sms.bulksmsbd.api_key', 'sms.greenweb.token',
        'whatsapp.access_token', 'whatsapp.verify_token', 'whatsapp.app_secret',
        'courier.pathao.client_id', 'courier.pathao.client_secret', 'courier.pathao.username', 'courier.pathao.password',
        'courier.steadfast.api_key', 'courier.steadfast.secret_key', 'courier.steadfast.webhook_token', 'courier.pathao.webhook_secret',
        'marketing.capi_token',
        'autocall.webhook_token', 'autocall.epbx.token',
        // মডিউল more_gateways / more_couriers (v1.34.0)
        'payment.sslcommerz.store_password', 'payment.nagad.public_key', 'payment.nagad.private_key',
        'courier.redx.token', 'courier.paperfly.username', 'courier.paperfly.password', 'courier.paperfly.key',
        'courier.ecourier.user_id', 'courier.ecourier.api_key', 'courier.ecourier.api_secret',
    ];

    private const PLAIN = [
        'payment.bkash.enabled', 'payment.bkash.mode',
        'sms.primary', 'sms.backup', 'sms.bulksmsbd.sender_id',
        'whatsapp.enabled', 'whatsapp.phone_number_id', 'whatsapp.language.bn', 'whatsapp.language.en',
        'courier.default', 'courier.pathao.mode', 'courier.pathao.store_id', 'courier.pathao.integration_secret',
        'fraud.enabled', 'fraud.threshold', 'fraud.min_parcels', 'fraud.action_hold', 'fraud.action_advance',
        'marketing.pixel_id', 'marketing.capi_test_code', 'marketing.purchase_on', 'marketing.exclude_risky', 'marketing.gtm_id', 'marketing.ga4_id',
        'seo.google_verification', 'seo.facebook_domain_verification', 'seo.bing_verification', 'seo.indexnow',
        'seo.home_title_en', 'seo.home_title_bn', 'seo.home_description_en', 'seo.home_description_bn',
        'autocall.enabled', 'autocall.provider', 'autocall.delay', 'autocall.quiet_from', 'autocall.quiet_to', 'autocall.retries', 'autocall.retry_gap', 'autocall.daily_limit', 'autocall.message', 'autocall.epbx.url', 'autocall.epbx.caller_id',
        'payment.sslcommerz.enabled', 'payment.sslcommerz.mode', 'payment.sslcommerz.store_id',
        'payment.nagad.enabled', 'payment.nagad.mode', 'payment.nagad.merchant_id', 'payment.nagad.merchant_number',
        'courier.redx.mode', 'courier.redx.pickup_store_id', 'courier.ecourier.mode', 'courier.ecourier.package_code',
        'courier.paperfly.pickup_address', 'courier.paperfly.pickup_thana', 'courier.paperfly.pickup_district', 'courier.paperfly.pickup_phone',
        'notify.order_placed', 'notify.order_confirmed', 'notify.order_shipped', 'notify.order_delivered', 'notify.order_cancelled',
    ];

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    private static function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    public function mount(SettingsRepository $s): void
    {
        $fill = [];
        foreach (self::PLAIN as $k) {
            $fill[self::field($k)] = $s->get($k);
        }
        foreach (array_keys(MessageTemplate::EVENTS) as $e) {
            $fill[self::field('notify.'.$e)] = $s->get('notify.'.$e) ?? in_array($e, \App\Services\Notification\NotificationService::DEFAULT_ON, true);
        }
        $fill[self::field('seo.indexnow')] = $s->get('seo.indexnow', '1') !== '0';
        $fill[self::field('payment.bkash.mode')] ??= 'sandbox';
        $fill[self::field('courier.default')] ??= 'pathao';
        $fill[self::field('courier.pathao.mode')] ??= 'sandbox';
        foreach (['payment.sslcommerz.mode', 'payment.nagad.mode', 'courier.redx.mode', 'courier.ecourier.mode'] as $k) {
            $fill[self::field($k)] ??= 'sandbox';
        }
        $fill[self::field('fraud.threshold')] ??= 50;
        $fill[self::field('fraud.min_parcels')] ??= 3;
        $fill[self::field('marketing.purchase_on')] ??= 'placed';
        foreach (['fraud.enabled', 'fraud.action_hold', 'fraud.action_advance', 'marketing.exclude_risky'] as $k) {
            $fill[self::field($k)] = $s->get($k) === null ? true : (bool) $s->get($k);
        }
        $fill[self::field('autocall.enabled')] = $s->get('autocall.enabled') === '1';
        $fill[self::field('autocall.provider')] ??= 'test';
        $fill[self::field('autocall.message')] ??= \App\Services\AutoCall\AutoCallService::DEFAULT_MESSAGE;
        $this->form->fill($fill);
    }

    private function secret(string $key, string $label): Forms\Components\TextInput
    {
        $value = (string) app(SettingsRepository::class)->get($key);
        $isSet = $value !== '';
        // সেভ করা key ব্রাউজারে পাঠানো হয় না (ঘর খালি থাকে, চোখ শুধু নতুন টাইপ করা লেখা দেখায়) —
        // চেনার জন্য শেষ ৪ অক্ষর দেখায়; পাসওয়ার্ড/ছোট মানে কিছুই না (মালিকের অভিযোগ 2026-12-12)
        $hint = $isSet && ! str_contains($key, 'password') && mb_strlen($value) >= 12 ? ' · ends with …'.e(mb_substr($value, -4)) : '';

        return Forms\Components\TextInput::make(self::field($key))->label($label)->password()->revealable()
            ->placeholder($isSet ? '•••••••• saved — type a new value to replace' : 'Not set')
            ->helperText($isSet ? new HtmlString('<span style="color:#14663A">✓ Saved'.$hint.'</span> <span style="color:#8A8088">(hidden for safety — not shown here)</span>') : null);
    }

    public function form(Form $form): Form
    {
        $f = fn (string $k) => self::field($k);
        $webhook = url('/api/webhooks/whatsapp');

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('bKash payment gateway (Tokenized Checkout)')
                ->description('বিকাশ মার্চেন্ট অ্যাকাউন্টের PGW credential। আগে Sandbox-এ টেস্ট করে তারপর Live।')
                ->columns(2)->schema([
                    Forms\Components\Toggle::make($f('payment.bkash.enabled'))->label('Enable bKash at checkout'),
                    Forms\Components\Select::make($f('payment.bkash.mode'))->label('Mode')->options(['sandbox' => 'Sandbox (test)', 'live' => 'Live']),
                    $this->secret('payment.bkash.app_key', 'App key'),
                    $this->secret('payment.bkash.app_secret', 'App secret'),
                    $this->secret('payment.bkash.username', 'Username'),
                    $this->secret('payment.bkash.password', 'Password'),
                    Forms\Components\Placeholder::make('callback')->label('Callback URL (auto)')->content(route('payments.bkash.callback')),
                ]),
            ...$this->gatewaySections($f),
            Forms\Components\Section::make('SMS gateway')
                ->description('প্রধান গেটওয়ে ব্যর্থ হলে ব্যাকআপ দিয়ে পাঠানো হয়। কোনোটা সেট না থাকলে SMS শুধু লগে লেখা হয় (আসল SMS যায় না)।')
                ->columns(2)->schema([
                    Forms\Components\Select::make($f('sms.primary'))->label('Primary')->options(SmsManager::PROVIDERS)->placeholder('None (log only)'),
                    Forms\Components\Select::make($f('sms.backup'))->label('Backup')->options(SmsManager::PROVIDERS)->placeholder('None'),
                    $this->secret('sms.bulksmsbd.api_key', 'BulkSMSBD API key'),
                    Forms\Components\TextInput::make($f('sms.bulksmsbd.sender_id'))->label('BulkSMSBD sender ID'),
                    $this->secret('sms.greenweb.token', 'GreenWeb token'),
                ]),
            Forms\Components\Section::make('WhatsApp (Meta Cloud API)')
                ->description(new HtmlString('অনুমোদিত টেমপ্লেট দিয়ে মেসেজ যায়; না গেলে SMS। Webhook URL: <code>'.e($webhook).'</code>'))
                ->columns(2)->schema([
                    Forms\Components\Toggle::make($f('whatsapp.enabled'))->label('Send order messages on WhatsApp')->columnSpanFull(),
                    Forms\Components\TextInput::make($f('whatsapp.phone_number_id'))->label('Phone number ID'),
                    $this->secret('whatsapp.access_token', 'Permanent access token'),
                    $this->secret('whatsapp.verify_token', 'Webhook verify token'),
                    $this->secret('whatsapp.app_secret', 'App secret (signature check)'),
                    Forms\Components\TextInput::make($f('whatsapp.language.bn'))->label('Template language for বাংলা orders')->placeholder('bn'),
                    Forms\Components\TextInput::make($f('whatsapp.language.en'))->label('Template language for English orders')->placeholder('en'),
                ]),
            Forms\Components\Section::make('Couriers')
                ->description(new HtmlString('মালিকের সিদ্ধান্ত: ডিফল্ট Pathao, শুধু বাটনে চাপলে পোস্ট। Steadfast webhook URL: <code>'.e(url('/api/webhooks/steadfast')).'</code> (Authorization: Bearer &lt;webhook token&gt;)<br>Pathao webhook URL: <code>'.e(url('/api/webhooks/pathao')).'</code> (Pathao প্যানেলে একই webhook secret দিন)'))
                ->columns(2)->schema([
                    Forms\Components\Select::make($f('courier.default'))->label('Default courier')->options(array_diff_key(\App\Models\Shipment::couriers(), ['manual' => 1])),
                    Forms\Components\Select::make($f('courier.pathao.mode'))->label('Pathao mode')->options(['sandbox' => 'Sandbox (test)', 'live' => 'Live']),
                    $this->secret('courier.pathao.client_id', 'Pathao client ID'),
                    $this->secret('courier.pathao.client_secret', 'Pathao client secret'),
                    $this->secret('courier.pathao.username', 'Pathao username (email)'),
                    $this->secret('courier.pathao.password', 'Pathao password'),
                    Forms\Components\TextInput::make($f('courier.pathao.store_id'))->label('Pathao store ID'),
                    $this->secret('courier.pathao.webhook_secret', 'Pathao webhook secret'),
                    Forms\Components\TextInput::make($f('courier.pathao.integration_secret'))->label('Pathao integration secret (only if Pathao asks)')
                        ->helperText('সাধারণত ফাঁকা রাখুন — Pathao নিজেই পাঠায়।'),
                    $this->secret('courier.steadfast.api_key', 'Steadfast API key'),
                    $this->secret('courier.steadfast.secret_key', 'Steadfast secret key'),
                    $this->secret('courier.steadfast.webhook_token', 'Steadfast webhook token'),
                ]),
            ...$this->courierSections($f),
            Forms\Components\Section::make('Auto confirmation call')
                ->visible(fn () => \App\Support\Modules::enabled(\App\Services\AutoCall\AutoCallService::MODULE))
                ->description(fn () => new HtmlString('New cash-on-delivery website orders get a call: the customer presses 1 to confirm, 2 to cancel, 3 to talk. '
                    .'Calls this month: <b>'.app(\App\Services\AutoCall\AutoCallService::class)->monthCount().'</b>. ePBX gets the result address with every call, nothing to set there. '
                    .'For other services: <code>'.e(url('/api/webhooks/auto-call')).'</code> (header <code>X-Webhook-Token</code>).'))
                ->columns(3)->schema([
                    Forms\Components\Toggle::make($f('autocall.enabled'))->label('Call new orders automatically')->columnSpanFull(),
                    Forms\Components\Select::make($f('autocall.provider'))->label('Call service')->options(\App\Services\AutoCall\AutoCallService::PROVIDERS)->selectablePlaceholder(false)->live()
                        ->helperText('Test mode makes no real calls: try the result buttons on the order page.'),
                    Forms\Components\TextInput::make($f('autocall.delay'))->label('Call after (minutes)')->numeric()->minValue(0)->maxValue(240)->placeholder('5'),
                    Forms\Components\TextInput::make($f('autocall.daily_limit'))->label('Most calls per day')->numeric()->minValue(1)->placeholder('200'),
                    Forms\Components\TextInput::make($f('autocall.quiet_from'))->label('No calls from')->placeholder('21:00')->rule('nullable')->regex('/^([01]?\d|2[0-3]):[0-5]\d$/'),
                    Forms\Components\TextInput::make($f('autocall.quiet_to'))->label('No calls until')->placeholder('09:00')->regex('/^([01]?\d|2[0-3]):[0-5]\d$/'),
                    Forms\Components\TextInput::make($f('autocall.retries'))->label('Call again if no answer (times)')->numeric()->minValue(0)->maxValue(5)->placeholder('2'),
                    Forms\Components\TextInput::make($f('autocall.retry_gap'))->label('Wait before calling again (minutes)')->numeric()->minValue(5)->maxValue(600)->placeholder('30'),
                    $this->secret('autocall.webhook_token', 'Result token (made for you if empty)'),
                    $this->secret('autocall.epbx.token', 'ePBX API token')->visible(fn (Forms\Get $get) => $get($f('autocall.provider')) === 'epbx'),
                    Forms\Components\TextInput::make($f('autocall.epbx.caller_id'))->label('ePBX caller ID (optional)')->maxLength(30)
                        ->visible(fn (Forms\Get $get) => $get($f('autocall.provider')) === 'epbx'),
                    Forms\Components\TextInput::make($f('autocall.epbx.url'))->label('ePBX call address')->maxLength(200)
                        ->placeholder(\App\Services\AutoCall\EpbxVoiceCaller::DEFAULT_URL)->rule('nullable')->regex('#^https://[^\s]+$#')
                        ->visible(fn (Forms\Get $get) => $get($f('autocall.provider')) === 'epbx')
                        ->helperText('Leave empty unless ePBX gives you a different address.'),
                    Forms\Components\Textarea::make($f('autocall.message'))->label('What the customer hears')->rows(3)->columnSpanFull()
                        ->helperText('You can use {shop}, {name}, {order_no}, {products}, {total}.'),
                ]),
            Forms\Components\Section::make('Fraud check')
                ->description('Pathao আর Steadfast দুটোর অফিসিয়াল কাস্টমার রেকর্ড (যেটার key দেয়া আছে) + এই সাইটের আগের অর্ডার। ফলাফল ২৪ ঘণ্টা ক্যাশ থাকে।')
                ->columns(3)->schema([
                    Forms\Components\Toggle::make($f('fraud.enabled'))->label('Check every new order'),
                    Forms\Components\TextInput::make($f('fraud.threshold'))->label('Risky below (%)')->numeric()->minValue(1)->maxValue(100),
                    Forms\Components\TextInput::make($f('fraud.min_parcels'))->label('Minimum past parcels to judge')->numeric()->minValue(1),
                    Forms\Components\Toggle::make($f('fraud.action_hold'))->label('Risky → put order On hold'),
                    Forms\Components\Toggle::make($f('fraud.action_advance'))->label('Risky → delivery charge advance (bKash)'),
                ]),
            Forms\Components\Section::make('Marketing & tracking')
                ->description('Facebook Pixel (ব্রাউজার) + Conversions API (সার্ভার), একই event_id দিয়ে ডুপ্লিকেট বাদ। GTM বা GA4 ID দিলে সাইটে লোড হবে। ল্যান্ডিং পেজে নিজের Pixel ID না দিলে এটাই চলবে।')
                ->columns(2)->schema([
                    Forms\Components\TextInput::make($f('marketing.pixel_id'))->label('Facebook Pixel ID')->regex('/^\d{5,20}$/'),
                    $this->secret('marketing.capi_token', 'Conversions API access token'),
                    Forms\Components\Select::make($f('marketing.purchase_on'))->label('Send "Purchase" when')
                        ->options(['placed' => 'Order is placed (standard)', 'confirmed' => 'Staff confirms the order (only real orders)']),
                    Forms\Components\Toggle::make($f('marketing.exclude_risky'))->label('Skip Purchase for risky (fraud) orders')->inline(false),
                    Forms\Components\TextInput::make($f('marketing.capi_test_code'))->label('CAPI test event code (testing only)')->placeholder('TEST12345'),
                    Forms\Components\Placeholder::make('feed')->label('Facebook catalog feed URL')->content(url('/feeds/facebook.csv')),
                    Forms\Components\TextInput::make($f('marketing.gtm_id'))->label('Google Tag Manager ID')->placeholder('GTM-XXXXXXX')->regex('/^GTM-[A-Z0-9]{4,12}$/'),
                    Forms\Components\TextInput::make($f('marketing.ga4_id'))->label('Google Analytics 4 ID')->placeholder('G-XXXXXXXXXX')->regex('/^G-[A-Z0-9]{4,14}$/')
                        ->helperText('GTM থাকলে GA4 সাধারণত GTM-এর ভেতরেই সেট করুন; তখন এটা ফাঁকা রাখুন।'),
                ]),
            // হোমপেজের Google টাইটেল/বিবরণ (SEO অডিট 2026-12-09) — ফাঁকা থাকলে দোকানের নাম + tagline আর About
            Forms\Components\Section::make('Homepage in Google search')
                ->description('Title (best under 60 characters) and description (120–155 characters) shown in Google for the homepage. Leave empty to use the shop name, tagline and About text.')
                ->columns(2)->schema([
                    Forms\Components\TextInput::make($f('seo.home_title_en'))->label('Title (English)')->maxLength(70),
                    Forms\Components\TextInput::make($f('seo.home_title_bn'))->label('Title (বাংলা)')->maxLength(70),
                    Forms\Components\Textarea::make($f('seo.home_description_en'))->label('Description (English)')->rows(2)->maxLength(170),
                    Forms\Components\Textarea::make($f('seo.home_description_bn'))->label('Description (বাংলা)')->rows(2)->maxLength(170),
                ]),
            Forms\Components\Section::make('Domain verification')
                ->description('Google Search Console / Facebook (Meta Business) / Bing যে meta tag দেয়, সেটা পুরোটা বা শুধু content-এর কোড পেস্ট করুন। সাইটের সব পেজের <head>-এ বসে যাবে।')
                ->columns(3)->schema([
                    Forms\Components\TextInput::make($f('seo.google_verification'))->label('Google Search Console')->placeholder('<meta name="google-site-verification" content="...">')
                        ->dehydrateStateUsing(fn ($state) => \App\Services\Seo\MetaInjector::cleanCode($state))
                        ->rule(fn () => fn ($a, $v, $fail) => filled($v) && ! \App\Services\Seo\MetaInjector::cleanCode($v) ? $fail('Paste the meta tag or its code.') : null),
                    Forms\Components\TextInput::make($f('seo.facebook_domain_verification'))->label('Facebook domain verification')->placeholder('<meta name="facebook-domain-verification" content="...">')
                        ->dehydrateStateUsing(fn ($state) => \App\Services\Seo\MetaInjector::cleanCode($state))
                        ->rule(fn () => fn ($a, $v, $fail) => filled($v) && ! \App\Services\Seo\MetaInjector::cleanCode($v) ? $fail('Paste the meta tag or its code.') : null),
                    Forms\Components\TextInput::make($f('seo.bing_verification'))->label('Bing Webmaster (optional)')->placeholder('<meta name="msvalidate.01" content="...">')
                        ->dehydrateStateUsing(fn ($state) => \App\Services\Seo\MetaInjector::cleanCode($state))
                        ->rule(fn () => fn ($a, $v, $fail) => filled($v) && ! \App\Services\Seo\MetaInjector::cleanCode($v) ? $fail('Paste the meta tag or its code.') : null),
                    Forms\Components\Placeholder::make('sitemap')->label('Sitemap (Search Console-এ জমা দিন)')->content(url('/sitemap.xml')),
                    Forms\Components\Toggle::make($f('seo.indexnow'))->label('IndexNow — notify Bing instantly')
                        ->helperText('When a product, category or page is added or changed, Bing (and other IndexNow search engines) is told right away. Live site only.'),
                ]),
            Forms\Components\Section::make('Send customer messages when…')->columns(3)->schema(
                collect(MessageTemplate::EVENTS)->map(fn ($label, $e) => Forms\Components\Toggle::make($f('notify.'.$e))->label($label))->values()->all()
            ),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            \Filament\Actions\Action::make('refreshPathaoLocations')->label('Refresh Pathao locations')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => app(\App\Services\Courier\PathaoDriver::class)->configured())
                ->requiresConfirmation()->modalDescription('Pathao-র জেলা আর থানার তালিকা নতুন করে আনা হবে (কয়েক মিনিট লাগতে পারে)। Create Shipment-এ তালিকা ভুল বা পুরনো মনে হলে ব্যবহার করুন।')
                ->action(function () {
                    \App\Jobs\RefreshPathaoLocations::dispatch();
                    Notification::make()->title('Pathao locations will refresh in the background')->success()->send();
                }),
        ];
    }

    /** মডিউল more_gateways: SSLCommerz, Nagad */
    private function gatewaySections(\Closure $f): array
    {
        if (! \App\Support\Modules::enabled('more_gateways')) {
            return [];
        }
        $mode = ['sandbox' => 'Sandbox (test)', 'live' => 'Live'];

        return [
            Forms\Components\Section::make('SSLCommerz (cards, Rocket, Nagad, Upay & all mobile banking)')->columns(2)->collapsible()
                ->description('Customers choose "Card / mobile banking" at checkout and pay the full amount. Keep Sandbox until SSLCommerz gives you a live store.')
                ->schema([
                    Forms\Components\Toggle::make($f('payment.sslcommerz.enabled'))->label('Enable SSLCommerz at checkout'),
                    Forms\Components\Select::make($f('payment.sslcommerz.mode'))->label('Mode')->options($mode),
                    Forms\Components\TextInput::make($f('payment.sslcommerz.store_id'))->label('Store ID'),
                    $this->secret('payment.sslcommerz.store_password', 'Store password'),
                    Forms\Components\Placeholder::make('ssl_ipn')->label('IPN URL (give this to SSLCommerz)')->columnSpanFull()
                        ->content(route('payments.sslcommerz.ipn')),
                ]),
            Forms\Components\Section::make('Nagad payment gateway')->columns(2)->collapsible()
                ->description('From your Nagad merchant account: merchant ID, Nagad\'s public key and your merchant private key (paste them as given — one line is fine).')
                ->schema([
                    Forms\Components\Toggle::make($f('payment.nagad.enabled'))->label('Enable Nagad at checkout'),
                    Forms\Components\Select::make($f('payment.nagad.mode'))->label('Mode')->options($mode),
                    Forms\Components\TextInput::make($f('payment.nagad.merchant_id'))->label('Merchant ID'),
                    Forms\Components\TextInput::make($f('payment.nagad.merchant_number'))->label('Merchant number (optional)'),
                    $this->secret('payment.nagad.public_key', 'Nagad public key'),
                    $this->secret('payment.nagad.private_key', 'Merchant private key'),
                    Forms\Components\Placeholder::make('nagad_cb')->label('Callback URL (auto)')->columnSpanFull()
                        ->content(route('payments.nagad.callback')),
                ]),
        ];
    }

    /** মডিউল more_couriers: RedX, Paperfly, eCourier */
    private function courierSections(\Closure $f): array
    {
        if (! \App\Support\Modules::enabled('more_couriers')) {
            return [];
        }
        $mode = ['sandbox' => 'Sandbox (test)', 'live' => 'Live'];
        $token = (string) app(SettingsRepository::class)->get('courier.redx.webhook_token');

        return [
            Forms\Components\Section::make('RedX')->columns(2)->collapsible()
                ->description(new HtmlString('API token from the RedX merchant panel (Developer API). Webhook URL for RedX: <code>'
                    .e($token ? url('/api/webhooks/courier/redx?token='.$token) : 'save once to create it').'</code>'))
                ->schema([
                    Forms\Components\Select::make($f('courier.redx.mode'))->label('Mode')->options($mode),
                    $this->secret('courier.redx.token', 'API access token'),
                    Forms\Components\TextInput::make($f('courier.redx.pickup_store_id'))->label('Pickup store ID (optional)'),
                ]),
            Forms\Components\Section::make('Paperfly')->columns(2)->collapsible()
                ->description('Paperfly has no test server: parcels are real once the account is set. Pickup = where Paperfly collects the parcels.')
                ->schema([
                    $this->secret('courier.paperfly.username', 'Username'),
                    $this->secret('courier.paperfly.password', 'Password'),
                    $this->secret('courier.paperfly.key', 'Paperfly key'),
                    Forms\Components\TextInput::make($f('courier.paperfly.pickup_phone'))->label('Pickup phone (empty = shop phone)'),
                    Forms\Components\TextInput::make($f('courier.paperfly.pickup_address'))->label('Pickup address')->columnSpanFull(),
                    Forms\Components\Select::make($f('courier.paperfly.pickup_district'))->label('Pickup district')->searchable()->live()
                        ->options(\App\Support\BdLocations::districts()),
                    Forms\Components\Select::make($f('courier.paperfly.pickup_thana'))->label('Pickup thana')->searchable()
                        ->options(fn (Forms\Get $get) => \App\Support\BdLocations::upazilas($get($f('courier.paperfly.pickup_district')))),
                ]),
            Forms\Components\Section::make('eCourier')->columns(2)->collapsible()
                ->schema([
                    Forms\Components\Select::make($f('courier.ecourier.mode'))->label('Mode')->options($mode),
                    Forms\Components\TextInput::make($f('courier.ecourier.package_code'))->label('Package code (from eCourier)'),
                    $this->secret('courier.ecourier.user_id', 'User ID'),
                    $this->secret('courier.ecourier.api_key', 'API key'),
                    $this->secret('courier.ecourier.api_secret', 'API secret'),
                ]),
        ];
    }

    public function save(SettingsRepository $s): void
    {
        $state = $this->form->getState();

        foreach (self::PLAIN as $k) {
            $v = $state[self::field($k)] ?? null;
            $s->set($k, is_bool($v) ? ($v ? '1' : '0') : $v);
        }
        foreach (self::SECRETS as $k) {
            $v = $state[self::field($k)] ?? null;
            if (filled($v)) { // খালি = আগের মান রাখো
                $s->set($k, $v, encrypted: true);
            }
        }
        // অটো কল চালু করলে ফলের token না থাকলে নিজে বানানো
        if (($state[self::field('autocall.enabled')] ?? false) && ! $s->get('autocall.webhook_token')) {
            $s->set('autocall.webhook_token', \Illuminate\Support\Str::random(40), encrypted: true);
        }
        // RedX webhook-এর token নিজে বানানো (মডিউল চালু থাকলে)
        if (\App\Support\Modules::enabled('more_couriers') && ! $s->get('courier.redx.webhook_token')) {
            $s->set('courier.redx.webhook_token', \Illuminate\Support\Str::random(40), encrypted: true);
        }
        // বিকাশ টোকেনের ক্যাশ key app_key + mode অনুযায়ী, তাই credential বদলালে নতুন টোকেন নিজে থেকে নেয়া হয়

        Notification::make()->title('Settings saved')->success()->send();
        $this->mount($s);
    }
}
