<?php

namespace App\Services\Push;

use App\Models\PushSubscription;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Web Push পাঠানো — বাইরের প্যাকেজ ছাড়া (শেয়ার্ড হোস্টিং: শুধু openssl লাগে, gmp নয়)।
 * - payload ছাড়া push (এনক্রিপশন লাগে না): ফোন জেগে service worker আমাদের API থেকে বার্তা আনে।
 * - VAPID (RFC 8292): ES256 JWT, আমাদের নিজের key — প্রথমবার দরকার হলে তৈরি হয়, প্রাইভেট key encrypted সেটিং-এ (কোডে নয়)।
 */
class WebPush
{
    public const PUBLIC_KEY = 'push.vapid_public';

    public const PRIVATE_KEY = 'push.vapid_private';

    /** শুধু ব্রাউজারের আসল push সার্ভিসে পাঠানো হয় (অন্য ঠিকানায় সার্ভার থেকে রিকোয়েস্ট নয় — SSRF ঠেকাতে) */
    public const HOSTS = ['fcm.googleapis.com', 'updates.push.services.mozilla.com', 'web.push.apple.com', '.notify.windows.com', '.push.apple.com', '.push.services.mozilla.com'];

    public function __construct(private SettingsRepository $settings) {}

    public static function allowedEndpoint(string $endpoint): bool
    {
        $u = parse_url($endpoint);
        if (($u['scheme'] ?? '') !== 'https' || empty($u['host'])) {
            return false;
        }
        $host = strtolower($u['host']);
        foreach (self::HOSTS as $h) {
            if ($h[0] === '.' ? str_ends_with($host, $h) : $host === $h) {
                return true;
            }
        }

        return false;
    }

    /** ব্রাউজারে দেয়ার পাবলিক key (base64url, 65 byte uncompressed P-256) */
    public function publicKey(): string
    {
        $this->ensureKeys();

        return (string) $this->settings->get(self::PUBLIC_KEY);
    }

    private function ensureKeys(): void
    {
        if ($this->settings->get(self::PUBLIC_KEY) && $this->settings->get(self::PRIVATE_KEY)) {
            return;
        }
        $key = null;
        $config = [];
        // Windows (XAMPP)-এ openssl.cnf না পেলে EC key তৈরি হয় না — PHP-র সাথের ফাইলটা দেখা
        foreach ([null, getenv('OPENSSL_CONF') ?: null, dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', dirname(PHP_BINARY).'/extras/openssl/openssl.cnf'] as $cnf) {
            if ($cnf !== null && ! is_file($cnf)) {
                continue;
            }
            $config = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC] + ($cnf ? ['config' => $cnf] : []);
            if ($key = @openssl_pkey_new($config)) {
                break;
            }
        }
        if (! $key) {
            throw new RuntimeException('Could not create push keys (openssl).');
        }
        openssl_pkey_export($key, $pem, null, $config);
        $ec = openssl_pkey_get_details($key)['ec'];
        $public = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $this->settings->set(self::PRIVATE_KEY, $pem, encrypted: true);
        $this->settings->set(self::PUBLIC_KEY, self::b64($public));
    }

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    /** VAPID JWT (ES256) — push সার্ভিসের origin-এর জন্য */
    public function jwt(string $endpoint): string
    {
        $this->ensureKeys();
        $u = parse_url($endpoint);
        $site = rtrim((string) config('app.url'), '/');
        $claims = ['aud' => $u['scheme'].'://'.$u['host'], 'exp' => time() + 12 * 3600,
            'sub' => str_starts_with($site, 'https://') ? $site : 'mailto:'.($this->settings->get('general.email') ?: 'push@example.com')];
        $data = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256'])).'.'.self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($data, $der, (string) $this->settings->get(self::PRIVATE_KEY), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the push request.');
        }

        return $data.'.'.self::b64(self::derToRaw($der));
    }

    /** openssl-এর DER (SEQUENCE{INTEGER r, INTEGER s}) → JWT-র r‖s (৬৪ byte) */
    public static function derToRaw(string $der): string
    {
        $pos = 2;
        if (ord($der[1]) & 0x80) {
            $pos += ord($der[1]) & 0x7F;
        }
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$pos + 1]);
            $int = substr($der, $pos + 2, $len);
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }

        return $out;
    }

    /** @return int HTTP status (201 = গেছে, 404/410 = অনুমতি আর নেই) */
    public function send(PushSubscription $s, int $ttl = 86400): int
    {
        if (! self::allowedEndpoint($s->endpoint)) {
            return 410;
        }
        $res = Http::timeout(15)->withHeaders([
            'TTL' => (string) $ttl,
            'Urgency' => 'normal',
            'Authorization' => 'vapid t='.$this->jwt($s->endpoint).', k='.$this->publicKey(),
        ])->withBody('', 'application/octet-stream')->post($s->endpoint);

        return $res->status();
    }
}
