<?php

namespace App\Support;

/**
 * Meta Graph API-র ঠিকানা এক জায়গায় (WhatsApp, Conversions API, Social inbox)।
 * v21.0-এর মেয়াদ 2027-01-21; v25.0-এর 2028-07-29 (developers.facebook.com/docs/graph-api/changelog/versions)।
 */
final class Meta
{
    public const GRAPH = 'https://graph.facebook.com/v25.0';

    /** ছবি/ফাইল শুধু Meta-র নিজের ঠিকানা থেকে নামানো হয় */
    public static function isMediaHost(?string $url): bool
    {
        $p = parse_url((string) $url);
        $host = strtolower((string) ($p['host'] ?? ''));

        return ($p['scheme'] ?? '') === 'https' && ! isset($p['port'], $p['user'])
            && (bool) preg_match('/(^|\.)(fbcdn\.net|fbsbx\.com|cdninstagram\.com|whatsapp\.net)$/', $host);
    }

    /** X-Hub-Signature-256 যাচাই; secret না থাকলে কখনো সত্য নয় */
    public static function signed(\Illuminate\Http\Request $r, string $secret): bool
    {
        return $secret !== '' && hash_equals('sha256='.hash_hmac('sha256', $r->getContent(), $secret), (string) $r->header('X-Hub-Signature-256'));
    }
}
