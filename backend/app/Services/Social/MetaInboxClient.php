<?php

namespace App\Services\Social;

use App\Models\SocialConversation;
use App\Services\Settings\SettingsRepository;
use App\Support\Meta;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Meta Graph API: Messenger, Instagram DM, WhatsApp Cloud — শুধু queue job থেকে ডাকা হয় */
class MetaInboxClient
{
    /** টোকেন কখনো URL-এ নয় (লগে চলে যেতে পারে) — সবসময় Authorization header */
    public function __construct(private SettingsRepository $settings) {}

    public function pageReady(): bool
    {
        return filled($this->settings->get('social.page_token')) && filled($this->settings->get('social.page_id'));
    }

    public function whatsappReady(): bool
    {
        return filled($this->settings->get('whatsapp.access_token')) && filled($this->settings->get('whatsapp.phone_number_id'));
    }

    public function ready(string $channel): bool
    {
        return match ($channel) {
            SocialConversation::WHATSAPP => $this->whatsappReady(),
            SocialConversation::INSTAGRAM => $this->pageReady() && filled($this->settings->get('social.instagram_id')),
            default => $this->pageReady(),
        };
    }

    /** @return array{ok:bool, id:?string, error:?string} */
    public function send(SocialConversation $c, string $text, bool $humanAgent = false): array
    {
        if ($c->channel === SocialConversation::WHATSAPP) {
            // নম্বর না থাকলে (WhatsApp username) Meta-র দেয়া user id দিয়ে — "to"-র বদলে "recipient"
            $to = ctype_digit($c->contact_id) ? ['to' => $c->contact_id] : ['recipient' => $c->contact_id];
            $res = $this->http('whatsapp.access_token')->post(Meta::GRAPH.'/'.$this->settings->get('whatsapp.phone_number_id').'/messages',
                ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + $to + ['type' => 'text', 'text' => ['preview_url' => true, 'body' => $text]]);

            return $this->result($res, 'messages.0.id');
        }

        $res = $this->http('social.page_token')->post(Meta::GRAPH.'/'.$this->settings->get('social.page_id').'/messages',
            ['recipient' => ['id' => $c->contact_id], 'message' => ['text' => $text]]
            + ($humanAgent ? ['messaging_type' => 'MESSAGE_TAG', 'tag' => 'HUMAN_AGENT'] : ['messaging_type' => 'RESPONSE']));

        return $this->result($res, 'message_id');
    }

    /** কাস্টমারের নাম (Messenger/Instagram) — না পেলে null */
    public function profileName(SocialConversation $c): ?string
    {
        if ($c->channel === SocialConversation::WHATSAPP || ! $this->pageReady()) {
            return null;
        }
        $res = $this->http('social.page_token')->get(Meta::GRAPH.'/'.rawurlencode($c->contact_id),
            ['fields' => $c->channel === SocialConversation::INSTAGRAM ? 'name,username' : 'first_name,last_name']);
        if (! $res->successful()) {
            return null;
        }
        $name = $c->channel === SocialConversation::INSTAGRAM
            ? ($res->json('name') ?: $res->json('username'))
            : trim($res->json('first_name').' '.$res->json('last_name'));

        return $name ? mb_substr((string) $name, 0, 120) : null;
    }

    /** WhatsApp-এর media id → অল্প সময়ের ঠিকানা */
    public function whatsappMediaUrl(string $mediaId): ?string
    {
        $res = $this->http('whatsapp.access_token')->get(Meta::GRAPH.'/'.rawurlencode($mediaId));

        return $res->successful() ? $res->json('url') : null;
    }

    /**
     * ফাইল নামানো: শুধু Meta-র ঠিকানা, সর্বোচ্চ $max বাইট। WhatsApp-এ টোকেন লাগে।
     */
    public function download(string $url, bool $whatsapp, int $max): ?string
    {
        if (! Meta::isMediaHost($url)) {
            return null;
        }
        $req = Http::timeout(30)->withOptions(['stream' => true, 'allow_redirects' => ['max' => 3, 'protocols' => ['https'],
            'on_redirect' => function ($request, $response, $uri) {
                if (! Meta::isMediaHost((string) $uri)) {
                    throw new RuntimeException('Media redirect to another site refused.');
                }
            }]]);
        if ($whatsapp) {
            $req->withToken((string) $this->settings->get('whatsapp.access_token'));
        }
        $res = $req->get($url);
        if (! $res->successful()) {
            return null;
        }
        $body = $res->toPsrResponse()->getBody();
        $out = '';
        while (! $body->eof()) {
            $out .= $body->read(65536);
            if (strlen($out) > $max) {
                return null;
            }
        }

        return $out === '' ? null : $out;
    }

    /**
     * Page token যাচাই, Page আর Instagram-এর id বের করা, Page-এ আমাদের app-কে মেসেজ পাঠাতে বলা।
     *
     * @return array{page_id:string, page_name:string, instagram_id:?string, instagram_name:?string}
     */
    public function connect(): array
    {
        $me = $this->http('social.page_token')->get(Meta::GRAPH.'/me', ['fields' => 'id,name,instagram_business_account{id,username}']);
        if (! $me->successful() || ! $me->json('id')) {
            throw new RuntimeException($this->error($me));
        }
        $sub = $this->http('social.page_token')->post(Meta::GRAPH.'/'.$me->json('id').'/subscribed_apps',
            ['subscribed_fields' => 'messages,messaging_postbacks,message_echoes,message_deliveries,message_reads']);
        if (! $sub->successful()) {
            throw new RuntimeException($this->error($sub));
        }

        return ['page_id' => (string) $me->json('id'), 'page_name' => (string) $me->json('name'),
            'instagram_id' => $me->json('instagram_business_account.id'), 'instagram_name' => $me->json('instagram_business_account.username')];
    }

    private function http(string $tokenKey): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withToken((string) $this->settings->get($tokenKey))->acceptJson()->asJson()->timeout(20);
    }

    private function result(Response $res, string $idPath): array
    {
        $id = $res->successful() ? $res->json($idPath) : null;

        return $id ? ['ok' => true, 'id' => (string) $id, 'error' => null] : ['ok' => false, 'id' => null, 'error' => $this->error($res)];
    }

    private function error(Response $res): string
    {
        $code = (int) $res->json('error.code');
        $sub = (int) $res->json('error.error_subcode');

        return match (true) {
            $sub === 2534022, $code === 131047 => 'Too late to reply: Meta allows replies only within 24 hours of the customer\'s last message.',
            $code === 190 => 'The Meta access token is wrong or has expired. Set a new one in Settings → Payment & messaging.',
            $code === 200, $code === 10, $code === 3 => 'Meta has not given this app permission to send messages yet.',
            $code === 551 => 'This person is not available on Messenger right now.',
            default => mb_substr((string) ($res->json('error.message') ?: 'Meta answered with error '.$res->status().'.'), 0, 250),
        };
    }
}
