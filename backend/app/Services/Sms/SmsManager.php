<?php

namespace App\Services\Sms;

use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * SMS: প্রধান গেটওয়ে → ব্যর্থ হলে ব্যাকআপ (মালিকের সিদ্ধান্ত: BulkSMSBD + GreenWeb)।
 * কোনো গেটওয়ে সেট না থাকলে শুধু লগে লেখে (লোকাল/টেস্ট — আসল SMS যায় না)।
 *
 * ⚠️ প্রোভাইডারের এন্ডপয়েন্ট/রেসপন্স ফরম্যাট লাইভে যাওয়ার আগে তাদের লেটেস্ট ডকুমেন্টেশন দেখে যাচাই করতে হবে।
 */
class SmsManager implements SmsSender
{
    public const PROVIDERS = ['bulksmsbd' => 'BulkSMSBD', 'greenweb' => 'GreenWeb'];

    public function __construct(private SettingsRepository $settings) {}

    public function send(string $phone, string $message): bool
    {
        return $this->deliver($phone, $message)['ok'];
    }

    /** @return array{ok:bool, provider:string, id:?string, error:?string} */
    public function deliver(string $phone, string $message): array
    {
        $chain = array_values(array_unique(array_filter([
            $this->settings->get('sms.primary'),
            $this->settings->get('sms.backup'),
        ], fn ($p) => $p && $this->configured($p))));

        if (! $chain) {
            // প্রোডাকশনে SMS প্রোভাইডার না থাকলে মেসেজ (OTP সহ) লগে লেখা হয় না, "পাঠানো হয়েছে"ও ধরা হয় না
            if (app()->isProduction()) {
                return ['ok' => false, 'provider' => 'none', 'id' => null, 'error' => 'No SMS provider configured'];
            }
            app(LogSmsSender::class)->send($phone, $message);

            return ['ok' => true, 'provider' => 'log', 'id' => null, 'error' => null];
        }

        $errors = [];
        foreach ($chain as $provider) {
            try {
                $r = $provider === 'bulksmsbd' ? $this->bulkSmsBd($phone, $message) : $this->greenWeb($phone, $message);
                if ($r['ok']) {
                    return $r + ['provider' => $provider];
                }
                $errors[] = $provider.': '.$r['error'];
            } catch (Throwable $e) {
                $errors[] = $provider.': '.$e->getMessage();
            }
        }

        return ['ok' => false, 'provider' => end($chain), 'id' => null, 'error' => implode(' | ', $errors)];
    }

    /** পাঠানো যাবে কি না — প্রোডাকশনে অন্তত একটা গেটওয়ে লাগে (লোকাল/টেস্টে লগে লেখে) */
    public function ready(): bool
    {
        if (! app()->isProduction()) {
            return true;
        }
        foreach ([$this->settings->get('sms.primary'), $this->settings->get('sms.backup')] as $p) {
            if ($p && $this->configured($p)) {
                return true;
            }
        }

        return false;
    }

    /** বাঁকা কমা, লম্বা ড্যাশ, ×, ৳ ইত্যাদি সাধারণ অক্ষরে — যাতে ইংরেজি SMS ইউনিকোড না হয় */
    public static function plain(string $text): string
    {
        $map = ['–' => '-', '—' => '-', '‘' => "'", '’' => "'", '“' => '"', '”' => '"', '…' => '...', '×' => 'x', '৳' => 'Tk ', "\u{00A0}" => ' '];

        return trim(preg_replace('/\s+/u', ' ', strtr($text, $map)));
    }

    /** শুধু সাধারণ ইংরেজি অক্ষর (GSM) — তাহলে ১৬০ অক্ষরে ১টা SMS */
    public static function isPlain(string $text): bool
    {
        return ! preg_match('/[^\x20-\x7E\n]/', $text);
    }

    /** কয়টা SMS লাগবে: ইংরেজি ১৬০ অক্ষর (লম্বা হলে প্রতি অংশ ১৫৩), বাংলা/ইউনিকোড ৭০ (অংশ ৬৭) */
    public static function parts(string $message): int
    {
        $len = mb_strlen($message);
        if ($len === 0) {
            return 0;
        }
        $unicode = (bool) preg_match('/[^\x00-\x7F]/', $message);
        [$single, $multi] = $unicode ? [70, 67] : [160, 153];

        return $len <= $single ? 1 : (int) ceil($len / $multi);
    }

    public function configured(string $provider): bool
    {
        return match ($provider) {
            'bulksmsbd' => (bool) $this->settings->get('sms.bulksmsbd.api_key'),
            'greenweb' => (bool) $this->settings->get('sms.greenweb.token'),
            default => false,
        };
    }

    /** 01XXXXXXXXX → 8801XXXXXXXXX */
    public static function intl(string $phone): string
    {
        return '88'.ltrim($phone, '+');
    }

    private function bulkSmsBd(string $phone, string $message): array
    {
        $res = Http::asForm()->timeout(15)->post('https://bulksmsbd.net/api/smsapi', [
            'api_key' => $this->settings->get('sms.bulksmsbd.api_key'),
            'type' => 'text',
            'number' => self::intl($phone),
            'senderid' => $this->settings->get('sms.bulksmsbd.sender_id'),
            'message' => $message,
        ]);
        $json = $res->json() ?? [];
        $ok = $res->successful() && (int) ($json['response_code'] ?? 0) === 202;

        return ['ok' => $ok, 'id' => isset($json['message_id']) ? (string) $json['message_id'] : null, 'error' => $ok ? null : ($json['error_message'] ?? $res->body())];
    }

    private function greenWeb(string $phone, string $message): array
    {
        // GreenWeb-এর এখনকার API (bdbulksms.com/bd-bulk-sms-api.php): নম্বর +8801… বা 01… আকারে
        $res = Http::asForm()->timeout(15)->post('https://api.bdbulksms.net/api.php?json', [
            'token' => $this->settings->get('sms.greenweb.token'),
            'to' => '+'.self::intl($phone),
            'message' => $message,
        ]);
        $first = ($res->json() ?? [])[0] ?? [];
        $ok = $res->successful() && strtoupper((string) ($first['status'] ?? '')) === 'SENT';

        return ['ok' => $ok, 'id' => null, 'error' => $ok ? null : ($first['statusmsg'] ?? $res->body())];
    }
}
