<?php

namespace App\Services\Security;

use App\Models\TwoFactorSecret;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * দুই ধাপের লগইন (plan.md §১৪.ঠ-১): পাসওয়ার্ডের পরে Authenticator অ্যাপের কোড। প্রত্যেকে নিজে চালু করে;
 * মালিক চাইলে রোল ধরে বাধ্যতামূলক (Roles পেজ)। ফোন হারালে উদ্ধারের কোড, অথবা Super Admin রিসেট করে।
 * শাখার অফলাইন PC-তে চাওয়া হয় না (গোপন কোড ওখানে যায় না)।
 */
class TwoFactor
{
    public const ROLES = 'security.two_factor_roles';

    public const TRUST_DAYS = 30;

    private const SESSION = 'tfa.ok';

    private const COOKIE = 'tfa_trust';

    /** @var array<int, ?TwoFactorSecret> */
    private array $rows = [];

    public function row(User $u): ?TwoFactorSecret
    {
        return $this->rows[$u->id] ??= TwoFactorSecret::where('user_id', $u->id)->first();
    }

    public function enabled(User $u): bool
    {
        return (bool) $this->row($u)?->confirmed_at;
    }

    /** @return string[] */
    public static function requiredRoles(): array
    {
        $r = json_decode((string) app(SettingsRepository::class)->get(self::ROLES, '[]'), true);

        return is_array($r) ? $r : [];
    }

    public function required(User $u): bool
    {
        $roles = self::requiredRoles();

        return $roles !== [] && $u->isAdmin() && $u->hasAnyRole($roles);
    }

    /** চালুর প্রথম ধাপ: নতুন গোপন কোড (নিশ্চিত না করা পর্যন্ত কাজ করে না) */
    public function begin(User $u): TwoFactorSecret
    {
        abort_if($this->enabled($u), 409);

        return $this->rows[$u->id] = TwoFactorSecret::updateOrCreate(['user_id' => $u->id], ['secret' => Totp::secret(), 'recovery' => null, 'last_step' => 0, 'confirmed_at' => null]);
    }

    public function uri(User $u, string $secret): string
    {
        $shop = str_replace(':', ' ', Brand::name());

        return 'otpauth://totp/'.rawurlencode($shop.':'.$u->email).'?'.http_build_query(['secret' => $secret, 'issuer' => $shop], '', '&', PHP_QUERY_RFC3986);
    }

    /** অ্যাপের প্রথম কোড মিললে চালু। @return string[]|null উদ্ধারের কোড (একবারই দেখা যায়) */
    public function confirm(User $u, string $code): ?array
    {
        $row = $this->row($u);
        if (! $row || $row->confirmed_at || ! ($step = Totp::verify($row->secret, $code))) {
            return null;
        }
        $row->fill(['last_step' => $step, 'confirmed_at' => now()])->save();
        $codes = $this->newRecovery($u);
        $this->markPassed($u);
        $this->log($u, '2-step login turned on');

        return $codes;
    }

    /** @return string[] */
    public function newRecovery(User $u): array
    {
        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $this->row($u)->update(['recovery' => array_map(fn ($c) => $this->hash($c), $codes)]);

        return $codes;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', preg_replace('/[^a-z0-9]/', '', Str::lower($code)), (string) config('app.key'));
    }

    /** লগইনের দ্বিতীয় ধাপ: অ্যাপের কোড বা উদ্ধারের কোড (একবার ব্যবহার) */
    public function check(User $u, string $code): bool
    {
        return DB::transaction(function () use ($u, $code) {
            $row = TwoFactorSecret::where('user_id', $u->id)->whereNotNull('confirmed_at')->lockForUpdate()->first();
            if (! $row) {
                return false;
            }
            if ($step = Totp::verify($row->secret, $code, $row->last_step)) {
                $row->update(['last_step' => $step]);
            } else {
                $h = $this->hash($code);
                $left = array_values(array_filter($row->recovery ?? [], fn ($x) => ! hash_equals($x, $h)));
                if (count($left) === count($row->recovery ?? [])) {
                    return false;
                }
                $row->update(['recovery' => $left]);
                $this->log($u, 'Recovery code used, '.count($left).' left');
            }
            $this->rows[$u->id] = $row;

            return true;
        });
    }

    public function disable(User $u, ?User $by = null): void
    {
        TwoFactorSecret::where('user_id', $u->id)->delete();
        unset($this->rows[$u->id]);
        $this->log($u, $by && $by->id !== $u->id ? '2-step login reset by '.$by->name : '2-step login turned off');
    }

    // ---------- এই ব্রাউজার পাস করেছে কিনা ----------

    private function print(User $u): string
    {
        $row = $this->row($u);

        return $u->id.'|'.substr(hash_hmac('sha256', $row?->secret.'|'.$u->password, (string) config('app.key')), 0, 32);
    }

    public function markPassed(User $u, bool $trust = false): void
    {
        session()->put(self::SESSION, $this->print($u));
        if ($trust) { // কুকি encrypted; পাসওয়ার্ড বদলালে বা ২-ধাপ রিসেট হলে বাতিল
            Cookie::queue(self::COOKIE, $this->print($u).'|'.now()->addDays(self::TRUST_DAYS)->getTimestamp(), self::TRUST_DAYS * 1440, null, null, null, true);
        }
    }

    public function passed(User $u, Request $request): bool
    {
        $p = $this->print($u);
        if (hash_equals($p, (string) session(self::SESSION))) {
            return true;
        }
        $c = $request->cookie(self::COOKIE);
        if (is_string($c) && preg_match('/^(.+)\|(\d+)$/', $c, $m) && hash_equals($p, $m[1]) && (int) $m[2] > now()->getTimestamp()) {
            session()->put(self::SESSION, $p);

            return true;
        }

        return false;
    }

    private function log(User $u, string $what): void
    {
        Log::channel('security')->info($what, ['user_id' => $u->id, 'ip' => request()->ip()]);
        ActivityLogger::write('security', 'Staff', $u, $u->name.': '.$what);
    }
}
