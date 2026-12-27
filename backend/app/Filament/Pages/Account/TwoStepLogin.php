<?php

namespace App\Filament\Pages\Account;

use App\Services\Security\TwoFactor;
use App\Support\Qr;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** প্রোফাইল → 2-step login: Authenticator অ্যাপ যোগ, উদ্ধারের কোড, বন্ধ করা */
class TwoStepLogin extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';
    protected static ?string $title = '2-step login';
    protected static ?string $slug = 'profile/two-step'; // EnsureTwoFactor::SETUP
    protected static string $view = 'filament.pages.account.two-step-login';
    protected static bool $shouldRegisterNavigation = false;

    public string $password = '';
    public string $code = '';
    public bool $setup = false;

    /** @var string[] শুধু তৈরির পরে একবার দেখানো হয় */
    public array $codes = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin() && ! \App\Sync\Node::isLocal();
    }

    private function tfa(): TwoFactor
    {
        return app(TwoFactor::class);
    }

    public function on(): bool
    {
        return $this->tfa()->enabled(auth()->user());
    }

    public function required(): bool
    {
        return $this->tfa()->required(auth()->user());
    }

    /** চালু, বন্ধ বা নতুন উদ্ধারের কোড — আগে পাসওয়ার্ড */
    private function confirmPassword(): void
    {
        $this->resetErrorBag();
        $key = 'tfa-password:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['password' => 'Too many wrong tries. Try again in a few minutes.']);
        }
        if (! Hash::check($this->password, auth()->user()->password)) {
            RateLimiter::hit($key, 600);
            throw ValidationException::withMessages(['password' => 'The password is not correct.']);
        }
        RateLimiter::clear($key);
        $this->password = '';
    }

    public function start(): void
    {
        $this->confirmPassword();
        $this->tfa()->begin(auth()->user());
        $this->setup = true;
    }

    /** @return array{qr: string, key: string}|null */
    public function secret(): ?array
    {
        $u = auth()->user();
        $row = $this->tfa()->row($u);
        if (! $this->setup || ! $row || $row->confirmed_at) {
            return null;
        }

        return ['qr' => Qr::svg($this->tfa()->uri($u, $row->secret), 220), 'key' => trim(chunk_split($row->secret, 4, ' '))];
    }

    public function confirm(): void
    {
        $this->resetErrorBag();
        $codes = $this->setup ? $this->tfa()->confirm(auth()->user(), $this->code) : null;
        $this->code = '';
        if (! $codes) {
            throw ValidationException::withMessages(['code' => 'This code is not correct. Check that the phone time is set automatically, then type the newest code.']);
        }
        $this->setup = false;
        $this->codes = $codes;
        Notification::make()->title('2-step login is on')->success()->send();
    }

    public function renew(): void
    {
        abort_unless($this->on(), 409);
        $this->confirmPassword();
        $this->codes = $this->tfa()->newRecovery(auth()->user());
    }

    public function disable(): void
    {
        abort_if($this->required(), 403);
        $this->confirmPassword();
        $this->tfa()->disable(auth()->user());
        $this->codes = [];
        Notification::make()->title('2-step login is off')->success()->send();
    }
}
