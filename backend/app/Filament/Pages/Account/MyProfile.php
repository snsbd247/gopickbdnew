<?php

namespace App\Filament\Pages\Account;

use App\Models\User;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * My profile — নিজের নাম, ইমেইল, ফোন আর ছবি। সব স্টাফ (Cashier-ও) আর ভেন্ডর প্যানেলে।
 * ইমেইল বদলাতে বর্তমান পাসওয়ার্ড লাগে (খোলা কম্পিউটার থেকে অ্যাকাউন্ট দখল ঠেকাতে)।
 */
class MyProfile extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-user-circle';
    protected static ?string $title = 'My profile';
    protected static ?string $slug = 'profile';
    protected static string $view = 'filament.pages.account.my-profile';
    protected static bool $shouldRegisterNavigation = false;

    public ?array $data = [];

    /** এই প্যানেলের Change password পেজ (ভেন্ডর প্যানেলে আলাদা ক্লাস) */
    protected static string $passwordPage = ChangePassword::class;

    public function passwordUrl(): string
    {
        return static::$passwordPage::getUrl();
    }

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    private function me(): User
    {
        return auth()->user();
    }

    public function mount(): void
    {
        $u = $this->me();
        $this->form->fill(['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'avatar' => $u->avatar]);
    }

    public function form(Form $form): Form
    {
        $u = $this->me();

        return $form->statePath('data')->schema([
            Forms\Components\Section::make('Photo')->aside()->description('Shown in the top bar. Square photos look best.')->schema([
                Forms\Components\FileUpload::make('avatar')->hiddenLabel()->image()->avatar()->imageEditor()
                    ->imageCropAspectRatio('1:1')->disk('public')->directory('avatars')->maxSize(2048),
            ]),
            Forms\Components\Section::make('Details')->aside()->description('Your name, email and phone.')->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(100),
                Forms\Components\TextInput::make('phone')->tel()->maxLength(15)
                    ->rule(Rule::unique('users', 'phone')->ignore($u->id)),
                Forms\Components\TextInput::make('email')->email()->required()->maxLength(191)->live(onBlur: true)
                    ->rule(Rule::unique('users', 'email')->ignore($u->id))->columnSpanFull(),
                Forms\Components\TextInput::make('current_password')->label('Current password (needed to change email)')
                    ->password()->revealable()->columnSpanFull()
                    ->visible(fn (Get $get) => strcasecmp(trim((string) $get('email')), (string) $u->email) !== 0)
                    ->required(fn (Get $get) => strcasecmp(trim((string) $get('email')), (string) $u->email) !== 0)
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) use ($u) {
                        if (! Hash::check((string) $value, $u->password)) {
                            $fail('The current password is not correct.');
                        }
                    })
                    ->dehydrated(false),
            ]),
            Forms\Components\Section::make('Account')->aside()->schema([
                Forms\Components\Placeholder::make('role')->label('Role')
                    ->content(fn () => \Illuminate\Support\Str::of($u->getRoleNames()->first() ?? ($u->isVendor() ? 'vendor' : 'staff'))->replace('_', ' ')->title()),
                Forms\Components\Placeholder::make('since')->label('Member since')->content(fn () => $u->created_at?->format('d M Y')),
            ])->columns(2),
        ]);
    }

    private static function avatarPath(mixed $path): bool
    {
        return is_string($path) && preg_match('#^avatars/[A-Za-z0-9][A-Za-z0-9._-]*$#', $path) === 1;
    }

    public function save(): void
    {
        $d = $this->form->getState();
        $u = $this->me();
        $oldEmail = $u->email;
        $oldAvatar = $u->avatar;
        // ব্রাউজার থেকে অন্য ফাইলের path পাঠালে নেয়া হয় না (নইলে পরের বদলে সেই ফাইল মুছে যেত)
        $avatar = $d['avatar'] ?? null;
        if ($avatar !== null && $avatar !== $oldAvatar && ! self::avatarPath($avatar)) {
            $avatar = $oldAvatar;
        }

        $u->forceFill([
            'name' => trim($d['name']),
            'email' => strtolower(trim($d['email'])),
            'phone' => filled($d['phone'] ?? null) ? trim($d['phone']) : null,
            'avatar' => $avatar,
        ])->save();

        if (self::avatarPath($oldAvatar) && $oldAvatar !== $u->avatar && ! User::where('avatar', $oldAvatar)->exists()) {
            Storage::disk('public')->delete($oldAvatar);
        }
        if ($oldEmail !== $u->email) {
            Log::channel('security')->info('Email changed', ['user_id' => $u->id, 'from' => $oldEmail, 'to' => $u->email, 'ip' => request()->ip()]);
        }

        $this->form->fill(['name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'avatar' => $u->avatar]);
        Notification::make()->title('Profile saved')->success()->send();
    }
}
