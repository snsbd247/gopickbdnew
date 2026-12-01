<?php

namespace App\Services\Notification;

use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp Business Cloud API (Meta) — শুধু অনুমোদিত টেমপ্লেট মেসেজ।
 * আনঅফিশিয়াল গেটওয়ে ব্যবহার হয় না (নম্বর ব্যানের ঝুঁকি)।
 */
class WhatsAppClient
{
    public const GRAPH = 'https://graph.facebook.com/v21.0';

    /** এই error code মানে নম্বরে WhatsApp নেই / মেসেজ পৌঁছানো সম্ভব না */
    public const NOT_ON_WHATSAPP_CODES = [131026];

    public function __construct(private SettingsRepository $settings) {}

    public function enabled(): bool
    {
        return (bool) $this->settings->get('whatsapp.enabled')
            && $this->settings->get('whatsapp.phone_number_id')
            && $this->settings->get('whatsapp.access_token');
    }

    /**
     * @param  array<int, string>  $params  টেমপ্লেটের body প্যারামিটার (ক্রমানুসারে)
     * @return array{ok:bool, id:?string, error:?string, code:?int}
     */
    public function sendTemplate(string $phone, string $template, string $language, array $params): array
    {
        $res = Http::withToken((string) $this->settings->get('whatsapp.access_token'))->timeout(15)
            ->post(self::GRAPH.'/'.$this->settings->get('whatsapp.phone_number_id').'/messages', [
                'messaging_product' => 'whatsapp',
                'to' => SmsManager::intl($phone),
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => $language],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], $params),
                    ]],
                ],
            ]);

        if ($res->successful() && ($id = $res->json('messages.0.id'))) {
            return ['ok' => true, 'id' => $id, 'error' => null, 'code' => null];
        }

        return [
            'ok' => false,
            'id' => null,
            'error' => $res->json('error.message') ?? $res->body(),
            'code' => $res->json('error.code') !== null ? (int) $res->json('error.code') : null,
        ];
    }
}
