<?php

namespace App\Filament\Pages\Account;

use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Change password — বর্তমান পাসওয়ার্ড দিয়ে নতুন পাসওয়ার্ড।
 * বদলানোর পরে অন্য সব ডিভাইস লগআউট (AuthenticateSession), এই ডিভাইস লগইন থাকে। নিরাপত্তা লগে লেখা হয়।
 * ভুল বর্তমান পাসওয়ার্ড ১০ মিনিটে ৫ বারের বেশি দিলে আটকায়।
 */
class ChangePassword extends Page implements HasForms
{
    use InteractsWithForms;

    public const MAX_TRIES = 5;

    protected static ?string $navigationIcon = 'heroicon-o-key';
    protected static ?string $title = 'Change password';
    protected static ?string $slug = 'profile/password';
    protected static string $view = 'filament.pages.account.change-password';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form->statePath('data')->schema([
            Forms\Components\Section::make()->schema([
                Forms\Components\TextInput::make('current')->label('Current password')->password()->revealable()->required()
                    ->autocomplete('current-password'),
                Forms\Components\TextInput::make('password')->label('New password')->password()->revealable()->required()
                    ->autocomplete('new-password')->extraInputAttributes(['data-strength' => '1'])
                    ->rule(Password::min(8)->letters()->numbers())->different('current')
                    ->helperText('At least 8 characters, with letters and numbers.'),
                Forms\Components\TextInput::make('password_confirmation')->label('Confirm new password')->password()->revealable()->required()
                    ->autocomplete('new-password')->same('password'),
            ])->maxWidth('xl'),
        ]);
    }

    private function key(): string
    {
        return 'change-password:'.auth()->id();
    }

    public function save(): void
    {
        if (RateLimiter::tooManyAttempts($this->key(), self::MAX_TRIES)) {
            $mins = (int) ceil(RateLimiter::availableIn($this->key()) / 60);
            throw ValidationException::withMessages(['data.current' => "Too many wrong tries. Try again in {$mins} minute(s)."]);
        }
        $d = $this->form->getState();
        $u = auth()->user();
        if (! Hash::check($d['current'], $u->password)) {
            RateLimiter::hit($this->key(), 600);
            Log::channel('security')->warning('Wrong current password on change-password', ['user_id' => $u->id, 'ip' => request()->ip()]);
            throw ValidationException::withMessages(['data.current' => 'The current password is not correct.']);
        }
        if (Hash::check($d['password'], $u->password)) {
            throw ValidationException::withMessages(['data.password' => 'The new password must be different from the old one.']);
        }
        RateLimiter::clear($this->key());

        // নতুন পাসওয়ার্ড সেভ + অন্য সব ডিভাইসের সেশন বাতিল (AuthenticateSession পাসওয়ার্ডের hash মেলায়)
        $u->forceFill(['password' => $d['password'], 'remember_token' => \Illuminate\Support\Str::random(60)])->save();
        Auth::guard(filament()->getAuthGuard())->logoutOtherDevices($d['password']);
        session()->put('password_hash_'.filament()->getAuthGuard(), $u->fresh()->getAuthPassword());
        if (app(\App\Services\Security\TwoFactor::class)->enabled($u)) {
            app(\App\Services\Security\TwoFactor::class)->markPassed($u); // এই ডিভাইসে কোড আবার চাইবে না
        }
        Log::channel('security')->info('Password changed', ['user_id' => $u->id, 'ip' => request()->ip()]);

        $this->form->fill();
        Notification::make()->title('Password changed')->body('You were signed out on other devices.')->success()->send();
    }
}
