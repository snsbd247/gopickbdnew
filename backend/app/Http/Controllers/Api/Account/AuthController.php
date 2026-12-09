<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AccountLinker;
use App\Services\Auth\OtpService;
use App\Support\Phone;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * কাস্টমার রেজিস্ট্রেশন/লগইন — ইমেইল অথবা ফোন নম্বর (OTP দিয়ে যাচাই)।
 * Sanctum SPA cookie (session) auth; গেস্ট অর্ডার শুধু যাচাই করা ফোনে অ্যাকাউন্টে যুক্ত হয়।
 */
class AuthController extends Controller
{
    public function __construct(private OtpService $otp, private AccountLinker $linker) {}

    private function phoneOrFail(?string $raw): string
    {
        $phone = Phone::normalize($raw);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => __('checkout.invalid_phone')]);
        }

        return $phone;
    }

    private function userPayload(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'phone' => $u->phone,
            'phone_verified' => $u->phone_verified_at !== null,
        ];
    }

    private function startSession(Request $request, User $user): JsonResponse
    {
        if (! $user->is_active) {
            throw ValidationException::withMessages(['login' => __('account.inactive')]);
        }
        // নিরাপত্তা: স্টোরফ্রন্ট লগইন শুধু কাস্টমারের — অ্যাডমিন/ভেন্ডর নিজের প্যানেলের লগইন পেজে ঢোকে
        if ($user->type !== User::TYPE_CUSTOMER) {
            throw ValidationException::withMessages(['login' => __('account.login_failed')]);
        }
        Auth::guard('web')->login($user, true);
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $this->linker->link($user);

        return response()->json(['user' => $this->userPayload($user)]);
    }

    /** OTP পাঠানো: register (নতুন নম্বর), login/reset (বিদ্যমান অ্যাকাউন্ট) */
    public function sendOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'purpose' => ['required', 'in:register,login,reset'],
        ]);
        $phone = $this->phoneOrFail($data['phone']);
        $exists = User::where('phone', $phone)->exists();

        if ($data['purpose'] === 'register' && $exists) {
            throw ValidationException::withMessages(['phone' => __('account.phone_taken')]);
        }

        // স্টাফ/ভেন্ডরের নম্বরে স্টোরফ্রন্টের OTP যায় না; সবসময় একই উত্তর (নম্বর কার, বোঝা যাবে না)
        // লগইন: অ্যাকাউন্ট না থাকলেও OTP যায় — কোড মিললে অ্যাকাউন্ট তৈরি হয় (গেস্ট অর্ডারের কাস্টমার, 2026-12-09)
        // রিসেট: শুধু আগের কাস্টমার অ্যাকাউন্ট থাকলে
        $staff = User::where('phone', $phone)->where('type', '!=', User::TYPE_CUSTOMER)->exists();
        $isCustomer = User::where('phone', $phone)->where('type', User::TYPE_CUSTOMER)->exists();
        $send = ! $staff && ($data['purpose'] !== 'reset' || $isCustomer);
        $code = $send ? $this->otp->send($phone, $data['purpose'], $request->ip()) : null;

        return response()->json(array_filter([
            'sent' => true,
            // শুধু লোকাল ডেভেলপমেন্টে (আসল SMS নেই) — প্রোডাকশনে কখনো না
            'debug_code' => app()->isLocal() && config('app.debug') ? $code : null,
        ], fn ($v) => $v !== null));
    }

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:191', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'otp' => ['required_with:phone', 'nullable', 'digits:6'],
            'password' => ['required', 'string', PasswordRule::min(8)],
        ]);

        if (empty($data['email']) && empty($data['phone'])) {
            throw ValidationException::withMessages(['email' => __('account.email_or_phone')]);
        }

        $phone = null;
        if (! empty($data['phone'])) {
            $phone = $this->phoneOrFail($data['phone']);
            if (User::where('phone', $phone)->exists()) {
                throw ValidationException::withMessages(['phone' => __('account.phone_taken')]);
            }
            if (! $this->otp->verify($phone, 'register', (string) $data['otp'])) {
                throw ValidationException::withMessages(['otp' => __('account.otp_invalid')]);
            }
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'] ?? null,
            'phone' => $phone,
            'phone_verified_at' => $phone ? now() : null,
            'password' => $data['password'],
            'type' => User::TYPE_CUSTOMER,
        ]);

        return $this->startSession($request, $user)->setStatusCode(201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string'],
        ]);

        $phone = Phone::normalize($data['login']);
        // একই অ্যাকাউন্টে বারবার ভুল পাসওয়ার্ড: ১৫ মিনিটে ৫ বার (IP-এর থ্রটলের বাইরে আলাদা)
        $key = 'acct-login:'.sha1($phone ?: mb_strtolower(trim($data['login']))); // ফোন যেকোনো আকারে লিখলেও একই key
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['login' => __('auth.throttle', ['seconds' => \Illuminate\Support\Facades\RateLimiter::availableIn($key)])]);
        }
        $customers = User::where('type', User::TYPE_CUSTOMER);
        $user = $phone
            ? $customers->where('phone', $phone)->first()
            : $customers->where('email', mb_strtolower(trim($data['login'])))->first();

        if (! $user || ! $user->password || ! \Hash::check($data['password'], $user->password)) {
            \Illuminate\Support\Facades\RateLimiter::hit($key, 900);
            \Illuminate\Support\Facades\Log::channel('security')->info('storefront_login_failed', ['ip' => $request->ip()]);
            throw ValidationException::withMessages(['login' => __('account.login_failed')]);
        }
        \Illuminate\Support\Facades\RateLimiter::clear($key);

        return $this->startSession($request, $user);
    }

    public function otpLogin(Request $request): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string'], 'otp' => ['required', 'digits:6']]);
        $phone = $this->phoneOrFail($data['phone']);
        $user = User::where('type', User::TYPE_CUSTOMER)->where('phone', $phone)->first();
        $taken = ! $user && User::where('phone', $phone)->exists(); // স্টাফের নম্বর — কখনো কাস্টমার অ্যাকাউন্ট নয়

        if ($taken || ! $this->otp->verify($phone, 'login', $data['otp'])) {
            throw ValidationException::withMessages(['otp' => __('account.otp_invalid')]);
        }
        // প্রথমবার: OTP-তে প্রমাণিত নম্বর দিয়ে অ্যাকাউন্ট (নাম শেষ অর্ডার থেকে; পাসওয়ার্ড পরে দেয়া যায়)
        $user ??= User::create([
            'name' => \App\Models\Order::where('phone', $phone)->latest('id')->value('name') ?: $phone,
            'phone' => $phone,
            'type' => User::TYPE_CUSTOMER,
        ]);
        $user->phone_verified_at ??= now();
        $user->save();

        return $this->startSession($request, $user);
    }

    public function logout(Request $request): JsonResponse
    {
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['ok' => true]);
    }

    /** ফোন + OTP দিয়ে পাসওয়ার্ড রিসেট */
    public function resetWithOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string'],
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'string', PasswordRule::min(8)],
        ]);
        $phone = $this->phoneOrFail($data['phone']);
        $user = User::where('type', User::TYPE_CUSTOMER)->where('phone', $phone)->first();

        if (! $user || ! $this->otp->verify($phone, 'reset', $data['otp'])) {
            throw ValidationException::withMessages(['otp' => __('account.otp_invalid')]);
        }
        $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();

        return response()->json(['message' => __('account.reset_done')]);
    }

    /** ইমেইলে রিসেট লিংক (অ্যাকাউন্ট আছে কিনা প্রকাশ করে না) */
    public function forgotEmail(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        // শুধু কাস্টমার অ্যাকাউন্টে (অ্যাডমিন/ভেন্ডরের রিসেট নিজের প্যানেল থেকে)
        Password::broker()->sendResetLink(['email' => mb_strtolower($request->string('email')), 'type' => User::TYPE_CUSTOMER]);

        return response()->json(['message' => __('account.reset_sent')]);
    }

    public function resetWithEmail(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', PasswordRule::min(8)],
        ]);

        $status = Password::broker()->reset($data, function (User $user, string $password) {
            if ($user->type !== User::TYPE_CUSTOMER) {
                throw ValidationException::withMessages(['email' => __('passwords.user')]);
            }
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        return response()->json(['message' => __('account.reset_done')]);
    }
}
