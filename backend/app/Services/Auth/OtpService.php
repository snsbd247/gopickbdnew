<?php

namespace App\Services\Auth;

use App\Services\Sms\SmsSender;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * ফোন OTP: ৬ সংখ্যা, ৫ মিনিট মেয়াদ, সর্বোচ্চ ৫ বার ভুল চেষ্টা, প্রতি নম্বরে ঘণ্টায় ৫টা।
 * কোড DB-তে hash করে রাখা হয়।
 */
class OtpService
{
    public const TTL_MINUTES = 5;
    public const MAX_ATTEMPTS = 5;
    public const MAX_PER_HOUR = 5;

    public function __construct(private SmsSender $sms) {}

    /** @return string কোড (শুধু লোকাল ডিবাগে ক্লায়েন্টে দেখানো হয়) */
    public function send(string $phone, string $purpose, ?string $ip = null): string
    {
        $recent = DB::table('otp_codes')->where('phone', $phone)->where('created_at', '>=', now()->subHour())->count();
        if ($recent >= self::MAX_PER_HOUR) {
            throw ValidationException::withMessages(['phone' => __('account.otp_too_many')]);
        }

        $code = (string) random_int(100000, 999999);
        $id = DB::table('otp_codes')->insertGetId([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'ip' => $ip,
            'created_at' => now(),
        ]);

        // SMS না গেলে "কোড পাঠানো হয়েছে" দেখানো যাবে না — কোড বাতিল, লগ, আর কাস্টমারকে জানানো
        if (! $this->sms->send($phone, $this->message($code))) {
            DB::table('otp_codes')->where('id', $id)->delete();
            \Illuminate\Support\Facades\Log::warning('otp_sms_failed', ['purpose' => $purpose]);
            throw ValidationException::withMessages(['phone' => __('account.otp_send_failed')]);
        }

        return $code;
    }

    /** SMS-এর লেখা: অ্যাডমিনের Message templates (key `otp`) থেকে; বন্ধ/ভুল হলে ডিফল্ট লেখা */
    private function message(string $code): string
    {
        $vars = ['site' => \App\Support\Brand::name(), 'code' => $code, 'minutes' => self::TTL_MINUTES];
        $body = rescue(fn () => \App\Models\MessageTemplate::where(['key' => 'otp', 'channel' => 'sms', 'locale' => app()->getLocale(), 'is_active' => true])->value('body'), null, false);
        $text = $body ? \App\Models\MessageTemplate::render($body, $vars) : '';

        // কোড না থাকলে SMS অর্থহীন — ডিফল্টে ফেরা
        return str_contains($text, $code) ? $text : __('account.otp_sms', $vars);
    }

    /** সঠিক হলে কোড ব্যবহৃত হিসেবে চিহ্নিত করে true */
    public function verify(string $phone, string $purpose, string $code): bool
    {
        // atomic: একই কোড একসাথে দুই রিকোয়েস্টে দুবার ব্যবহার হবে না, আর ভুল চেষ্টার গোনা হারাবে না
        return DB::transaction(function () use ($phone, $purpose, $code) {
            $row = DB::table('otp_codes')
                ->where('phone', $phone)->where('purpose', $purpose)
                ->whereNull('used_at')->where('expires_at', '>', now())
                ->orderByDesc('id')->lockForUpdate()->first();

            if (! $row || $row->attempts >= self::MAX_ATTEMPTS) {
                return false;
            }

            if (! Hash::check($code, $row->code_hash)) {
                DB::table('otp_codes')->where('id', $row->id)->increment('attempts');

                return false;
            }

            // শর্তসহ চিহ্ন: অন্য রিকোয়েস্ট আগেই ব্যবহার করে থাকলে ০ row → ব্যর্থ
            return DB::table('otp_codes')->where('id', $row->id)->whereNull('used_at')->update(['used_at' => now()]) === 1;
        });
    }
}
