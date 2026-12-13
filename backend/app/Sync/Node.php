<?php

namespace App\Sync;

/**
 * এই সার্ভারটা কে — অফলাইন সিংক (plan.md §১৪.ছ, ধাপ ২)।
 *
 * - কোনো ফাইল নেই = সিংক বন্ধ (সাধারণ সাইট; আগের মতো সব চলে)।
 * - role=cloud: cPanel-এর মূল সাইট। প্রথম শাখা-PC যোগ করার সময় ফাইলটা তৈরি হয়; তখন থেকে পরিবর্তন লেখা শুরু।
 * - role=local: শাখার কম্পিউটার। `sync:pair` ফাইলটা লেখে (cloud URL, device id, slot, token, শাখা)।
 *
 * ফাইল: storage/app/sync/node.json (gitignored storage-এ; টোকেন আছে, তাই কখনো commit/শেয়ার নয়)।
 *
 * ID ভাগ (কখনো মেলে না): সব নোডে auto_increment_increment = STEP, offset = slot
 * (ক্লাউড ১, শাখা-PC ২..৯৯) — DB কানেকশন খোলার সময় সেট হয় (AppServiceProvider)।
 */
class Node
{
    public const STEP = 100;

    public const CLOUD_SLOT = 1;

    private static ?array $cfg = null;

    private static int $applying = 0;

    public static function path(): string
    {
        return storage_path('app/sync/node.json');
    }

    public static function config(): array
    {
        if (self::$cfg === null) {
            $raw = is_file(self::path()) ? json_decode((string) file_get_contents(self::path()), true) : null;
            self::$cfg = is_array($raw) ? $raw : [];
        }

        return self::$cfg;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::config()[$key] ?? $default;
    }

    /** ফাইলে লেখা (pair / প্রথম ডিভাইস) */
    public static function save(array $cfg): void
    {
        @mkdir(dirname(self::path()), 0775, true);
        file_put_contents(self::path(), json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        @chmod(self::path(), 0600);
        self::$cfg = $cfg;
    }

    /** টেস্টে: ফাইল ছাড়াই ভূমিকা বসানো (null = বন্ধ) */
    public static function fake(?array $cfg): void
    {
        self::$cfg = $cfg ?? [];
    }

    public static function forget(): void
    {
        self::$cfg = null;
    }

    public static function role(): ?string
    {
        $r = self::get('role');

        return in_array($r, ['cloud', 'local'], true) ? $r : null;
    }

    public static function active(): bool
    {
        return self::role() !== null;
    }

    public static function isCloud(): bool
    {
        return self::role() === 'cloud';
    }

    public static function isLocal(): bool
    {
        return self::role() === 'local';
    }

    public static function slot(): ?int
    {
        if (! self::active()) {
            return null;
        }
        $s = (int) self::get('slot', self::isCloud() ? self::CLOUD_SLOT : 0);

        return $s >= 1 && $s < self::STEP ? $s : null;
    }

    /** শাখার PC-র শাখা */
    public static function branchId(): ?int
    {
        return self::isLocal() ? ((int) self::get('branch_id') ?: null) : null;
    }

    /** নম্বরে ট্যাগ (PO-MRP-2612-0001): শুধু শাখার PC-তে, যাতে ক্লাউড/অন্য শাখার নম্বরের সাথে কখনো না মেলে */
    public static function tag(): string
    {
        $code = self::isLocal() ? preg_replace('/[^A-Z0-9]/', '', strtoupper((string) self::get('branch_code'))) : '';

        return $code !== '' ? $code.'-' : '';
    }

    /** সিংক থেকে আসা ডেটা লেখার সময় — তখন পরিবর্তন লেখা আর পাহারা বন্ধ */
    public static function applying(): bool
    {
        return self::$applying > 0;
    }

    public static function whileApplying(callable $fn): mixed
    {
        self::$applying++;
        try {
            return $fn();
        } finally {
            self::$applying--;
        }
    }

    /** কোডের DB সংস্করণ (সর্বশেষ মাইগ্রেশন) — ক্লাউড আর PC-র মিলতে হবে, নইলে আগে আপডেট */
    public static function schema(): string
    {
        $files = glob(database_path('migrations/*.php')) ?: [];
        sort($files);

        return $files ? basename(end($files), '.php') : '';
    }

    public static function version(): string
    {
        return trim((string) @file_get_contents(base_path('VERSION')));
    }

    /** DB কানেকশনের শুরুতে চালানো SQL (ID ভাগ) */
    public static function initSql(): ?string
    {
        $slot = self::slot();

        return $slot ? 'SET SESSION auto_increment_increment='.self::STEP.', auto_increment_offset='.$slot : null;
    }

    /**
     * মূল সাইটে কলের অপশন: Windows/XAMPP-এর PHP-তে প্রায়ই CA তালিকা থাকে না (cURL error 60) —
     * তখন সাথের Mozilla তালিকা। SSL যাচাই কখনো বন্ধ হয় না।
     */
    public static function httpOptions(): array
    {
        $ca = resource_path('certs/cacert.pem');

        return PHP_OS_FAMILY === 'Windows' && ! ini_get('curl.cainfo') && ! ini_get('openssl.cafile') && is_file($ca) ? ['verify' => $ca] : [];
    }
}
