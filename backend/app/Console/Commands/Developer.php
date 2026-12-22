<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Developer বানানো (v1.38.0) — শুধু সার্ভার থেকে, অ্যাডমিন প্যানেল থেকে কখনো নয়।
 * Developer সব পারে, সাথে মডিউল চালু/বন্ধ আর সাবস্ক্রিপশনের মেয়াদ; মেয়াদ শেষেও ঢুকতে পারে; অন্য কেউ তাকে দেখে না।
 *   php artisan app:developer you@example.com                         (আগের অ্যাডমিনকে Developer বানায়)
 *   php artisan app:developer you@example.com --create --name="Name"
 *   php artisan app:developer you@example.com --revoke
 */
class Developer extends Command
{
    protected $signature = 'app:developer {email} {--create : Create the account if it does not exist} {--name=Developer} {--revoke}';

    protected $description = 'Make (or remove) a developer: modules, subscription, works after expiry, hidden from staff';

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
            $user->forceFill(['is_developer' => false])->save();
            $this->info("{$email} is no longer a developer.");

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
            $this->error('That email belongs to a customer or seller account.');

            return self::FAILURE;
        }

        $user->forceFill(['is_developer' => true, 'is_active' => true])->save();
        $user->assignRole(User::ROLE_SUPER_ADMIN); // বাকি সব কাজের অনুমতি

        $this->info("{$email} is now a developer (Settings → Modules, Settings → Subscription).");
        if ($password) {
            $this->warn("Password (shown once, change it after login): {$password}");
        }

        return self::SUCCESS;
    }
}
