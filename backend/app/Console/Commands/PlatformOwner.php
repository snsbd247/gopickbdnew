<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Platform owner বানানো (ফেজ ৯) — শুধু সার্ভার থেকে, অ্যাডমিন প্যানেল থেকে নয়।
 *   php artisan app:platform-owner you@example.com            (আগের অ্যাডমিনকে owner বানায়)
 *   php artisan app:platform-owner you@example.com --create --name="Your Name"
 *   php artisan app:platform-owner you@example.com --revoke
 */
class PlatformOwner extends Command
{
    protected $signature = 'app:platform-owner {email} {--create : Create the account if it does not exist} {--name=Platform Owner} {--revoke}';

    protected $description = 'Make (or remove) the platform owner who controls modules for this shop';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Not a valid email.');

            return self::FAILURE;
        }
        $user = User::where('email', $email)->first();

        if ($this->option('revoke')) {
            if (! $user) {
                $this->error('No user with that email.');

                return self::FAILURE;
            }
            $user->forceFill(['is_platform_owner' => false])->save();
            $this->info("{$email} is no longer platform owner.");

            return self::SUCCESS;
        }

        $password = null;
        if (! $user) {
            if (! $this->option('create')) {
                $this->error('No user with that email. Add --create to make one.');

                return self::FAILURE;
            }
            $password = Str::password(16, symbols: false);
            $user = User::create([
                'name' => (string) $this->option('name'), 'email' => $email, 'password' => $password,
                'type' => User::TYPE_ADMIN, 'is_active' => true,
            ]);
        }
        if ($user->type !== User::TYPE_ADMIN) {
            $this->error('That email belongs to a customer account.');

            return self::FAILURE;
        }

        $user->forceFill(['is_platform_owner' => true, 'is_active' => true])->save();
        $user->assignRole(User::ROLE_SUPER_ADMIN);

        $this->info("{$email} is now platform owner (hidden from the staff list; modules and subscription are developer-only — see app:developer).");
        if ($password) {
            $this->warn("Password (shown once, change it after login): {$password}");
        }

        return self::SUCCESS;
    }
}
