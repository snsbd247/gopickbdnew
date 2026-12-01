<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * প্রথম Super Admin তৈরি করে। ইমেইল/পাসওয়ার্ড আসে .env থেকে (ADMIN_EMAIL, ADMIN_PASSWORD)।
 * কোডে কোনো পাসওয়ার্ড লেখা নেই — রিপো পাবলিক।
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = env('ADMIN_EMAIL');
        $password = env('ADMIN_PASSWORD');

        if (! $email || ! $password) {
            if (app()->environment('production')) {
                throw new RuntimeException('ADMIN_EMAIL আর ADMIN_PASSWORD .env-এ দিতে হবে।');
            }
            $this->command?->warn('ADMIN_EMAIL/ADMIN_PASSWORD .env-এ নেই — অ্যাডমিন ইউজার তৈরি হয়নি।');

            return;
        }

        $user = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => env('ADMIN_NAME', 'Super Admin'),
                'password' => $password,
                'type' => User::TYPE_ADMIN,
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $user->syncRoles([User::ROLE_SUPER_ADMIN]);
    }
}
