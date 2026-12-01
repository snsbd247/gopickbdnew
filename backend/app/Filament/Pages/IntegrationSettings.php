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
        'courier.steadfast.api_key', 'courier.steadfast.secret_key', 'courier.steadfast.webhook_token',
    ];

    private const PLAIN = [
        'payment.bkash.enabled', 'payment.bkash.mode',
        'sms.primary', 'sms.backup', 'sms.bulksmsbd.sender_id',
        'whatsapp.enabled', 'whatsapp.phone_number_id', 'whatsapp.language.bn', 'whatsapp.language.en',
        'courier.default', 'courier.pathao.mode', 'courier.pathao.store_id',
        'fraud.enabled', 'fraud.threshold', 'fraud.min_parcels', 'fraud.action_hold', 'fraud.action_advance',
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
        $fill[self::field('payment.bkash.mode')] ??= 'sandbox';
        $fill[self::field('courier.default')] ??= 'pathao';
        $fill[self::field('courier.pathao.mode')] ??= 'sandbox';
        $fill[self::field('fraud.threshold')] ??= 50;
        $fill[self::field('fraud.min_parcels')] ??= 3;
        foreach (['fraud.enabled', 'fraud.action_hold', 'fraud.action_advance'] as $k) {
            $fill[self::field($k)] = $s->get($k) === null ? true : (bool) $s->get($k);
        }
        $this->form->fill($fill);
    }

    private function secret(string $key, string $label): Forms\Components\TextInput
    {
        $isSet = (bool) app(SettingsRepository::class)->get($key);

        return Forms\Components\TextInput::make(self::field($key))->label($label)->password()->revealable()
            ->placeholder($isSet ? '•••••••• (saved — leave empty to keep)' : 'Not set')
            ->helperText($isSet ? new HtmlString('<span style="color:#14663A">✓ Saved</span>') : null);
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
                ->description(new HtmlString('মালিকের সিদ্ধান্ত: ডিফল্ট Pathao, শুধু বাটনে চাপলে পোস্ট। Steadfast webhook URL: <code>'.e(url('/api/webhooks/steadfast')).'</code> (Authorization: Bearer &lt;webhook token&gt;)'))
                ->columns(2)->schema([
                    Forms\Components\Select::make($f('courier.default'))->label('Default courier')->options(['pathao' => 'Pathao', 'steadfast' => 'Steadfast']),
                    Forms\Components\Select::make($f('courier.pathao.mode'))->label('Pathao mode')->options(['sandbox' => 'Sandbox (test)', 'live' => 'Live']),
                    $this->secret('courier.pathao.client_id', 'Pathao client ID'),
                    $this->secret('courier.pathao.client_secret', 'Pathao client secret'),
                    $this->secret('courier.pathao.username', 'Pathao username (email)'),
                    $this->secret('courier.pathao.password', 'Pathao password'),
                    Forms\Components\TextInput::make($f('courier.pathao.store_id'))->label('Pathao store ID'),
                    Forms\Components\Placeholder::make('sp')->hiddenLabel()->content(''),
                    $this->secret('courier.steadfast.api_key', 'Steadfast API key'),
                    $this->secret('courier.steadfast.secret_key', 'Steadfast secret key'),
                    $this->secret('courier.steadfast.webhook_token', 'Steadfast webhook token'),
                ]),
            Forms\Components\Section::make('Fraud check')
                ->description('Pathao-র অফিসিয়াল সাকসেস রেট + এই সাইটের আগের অর্ডার। Steadfast-এর অফিসিয়াল ফ্রড API পাওয়া যায়নি।')
                ->columns(3)->schema([
                    Forms\Components\Toggle::make($f('fraud.enabled'))->label('Check every new order'),
                    Forms\Components\TextInput::make($f('fraud.threshold'))->label('Risky below (%)')->numeric()->minValue(1)->maxValue(100),
                    Forms\Components\TextInput::make($f('fraud.min_parcels'))->label('Minimum past parcels to judge')->numeric()->minValue(1),
                    Forms\Components\Toggle::make($f('fraud.action_hold'))->label('Risky → put order On hold'),
                    Forms\Components\Toggle::make($f('fraud.action_advance'))->label('Risky → delivery charge advance (bKash)'),
                ]),
            Forms\Components\Section::make('Send customer messages when…')->columns(3)->schema(
                collect(MessageTemplate::EVENTS)->map(fn ($label, $e) => Forms\Components\Toggle::make($f('notify.'.$e))->label($label))->values()->all()
            ),
        ]);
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
        // বিকাশ টোকেনের ক্যাশ key app_key + mode অনুযায়ী, তাই credential বদলালে নতুন টোকেন নিজে থেকে নেয়া হয়

        Notification::make()->title('Settings saved')->success()->send();
        $this->mount($s);
    }
}
