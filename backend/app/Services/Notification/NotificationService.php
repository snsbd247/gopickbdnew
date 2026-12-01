<?php

namespace App\Services\Notification;

use App\Jobs\CheckWhatsAppDelivery;
use App\Jobs\SendOrderNotification;
use App\Models\MessageTemplate;
use App\Models\NotificationLog;
use App\Models\Order;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;

/**
 * অর্ডারের মেসেজ: আগে WhatsApp (Cloud API টেমপ্লেট) → না গেলে SMS (প্রধান → ব্যাকআপ)।
 * নম্বরে WhatsApp আছে কিনা customers.whatsapp_status-এ মনে রাখা হয়।
 */
class NotificationService
{
    /** অ্যাডমিন সেটিংসে বন্ধ না করলে এগুলো যায় */
    public const DEFAULT_ON = ['order_placed', 'order_confirmed', 'order_shipped', 'order_delivered'];

    /** WhatsApp 'sent' হওয়ার পর এত মিনিটে 'delivered' না এলে SMS */
    public const WHATSAPP_WAIT_MINUTES = 10;

    public function __construct(
        private SettingsRepository $settings,
        private WhatsAppClient $whatsapp,
        private SmsManager $sms,
    ) {}

    public function enabledFor(string $event): bool
    {
        $v = $this->settings->get('notify.'.$event);

        return $v === null ? in_array($event, self::DEFAULT_ON, true) : (bool) $v;
    }

    /** কিউতে পাঠানো (DB commit-এর পরে) */
    public function notify(Order $order, string $event): void
    {
        if ($this->enabledFor($event) && ! $order->isDemo()) {
            SendOrderNotification::dispatch($order->id, $event)->afterCommit();
        }
    }

    /** কিউ জব থেকে ডাকা হয় */
    public function send(Order $order, string $event): void
    {
        if ($order->isDemo()) {
            return; // ডেমো কাস্টমারের নম্বর আসল কারো হতে পারে — কখনো মেসেজ নয়
        }
        $order->loadMissing('customer');
        $locale = in_array($order->locale, ['en', 'bn'], true) ? $order->locale : 'bn';
        $vars = $this->variables($order);

        $wa = MessageTemplate::where(['key' => $event, 'channel' => 'whatsapp', 'locale' => $locale, 'is_active' => true])->first();
        if ($wa && $wa->whatsapp_template_name && $this->whatsapp->enabled() && $order->customer?->whatsapp_status !== 'no') {
            $params = array_map(fn ($k) => $vars[trim($k)] ?? '', array_filter(explode(',', $wa->body)));
            $r = $this->whatsapp->sendTemplate($order->phone, $wa->whatsapp_template_name, (string) $this->settings->get('whatsapp.language.'.$locale, $locale === 'bn' ? 'bn' : 'en'), $params);

            $log = NotificationLog::create([
                'order_id' => $order->id, 'customer_id' => $order->customer_id, 'phone' => $order->phone,
                'channel' => 'whatsapp', 'provider' => 'meta', 'template_key' => $event,
                'message' => $wa->whatsapp_template_name.'('.implode(' | ', $params).')',
                'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
            ]);

            if ($r['ok']) {
                CheckWhatsAppDelivery::dispatch($log->id)->delay(now()->addMinutes(self::WHATSAPP_WAIT_MINUTES));

                return;
            }
            if (in_array($r['code'], WhatsAppClient::NOT_ON_WHATSAPP_CODES, true)) {
                $order->customer?->update(['whatsapp_status' => 'no', 'whatsapp_checked_at' => now()]);
            }
            $this->sendSms($order, $event, $locale, $vars, $log->id);

            return;
        }

        $this->sendSms($order, $event, $locale, $vars);
    }

    /** WhatsApp ব্যর্থ/না-পৌঁছালে SMS (একটা WhatsApp লগের জন্য একবারই) */
    public function smsFallback(NotificationLog $waLog): void
    {
        if (NotificationLog::where('fallback_of', $waLog->id)->exists() || ! $waLog->order) {
            return;
        }
        $order = $waLog->order;
        $locale = in_array($order->locale, ['en', 'bn'], true) ? $order->locale : 'bn';
        $this->sendSms($order, (string) $waLog->template_key, $locale, $this->variables($order), $waLog->id);
    }

    private function sendSms(Order $order, string $event, string $locale, array $vars, ?int $fallbackOf = null): void
    {
        $tpl = MessageTemplate::where(['key' => $event, 'channel' => 'sms', 'locale' => $locale, 'is_active' => true])->first();
        if (! $tpl) {
            return;
        }
        $text = MessageTemplate::render($tpl->body, $vars);
        $r = $this->sms->deliver($order->phone, $text);

        NotificationLog::create([
            'order_id' => $order->id, 'customer_id' => $order->customer_id, 'phone' => $order->phone,
            'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => $event, 'message' => $text,
            'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error'],
            'fallback_of' => $fallbackOf,
        ]);
    }

    public function variables(Order $order): array
    {
        $shipment = $order->latestShipment;

        return [
            'name' => $order->name,
            'order_no' => $order->order_no,
            'total' => number_format((float) $order->total),
            'track_url' => url('/track/'.$order->order_no.'?t='.$order->publicToken()),
            'courier' => $shipment?->courierLabel() ?? '',
            'tracking_code' => $shipment?->tracking_code ?? '',
            'site' => (string) $this->settings->get('general.site_name', 'NokshiRong'),
        ];
    }
}
