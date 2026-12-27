<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Security\TwoFactor;
use Illuminate\Console\Command;

/** ফোন আর উদ্ধারের কোড দুটোই হারালে (যেমন একমাত্র Super Admin): সার্ভার থেকে রিসেট */
class TwoFactorReset extends Command
{
    protected $signature = 'app:2fa-reset {email}';
    protected $description = 'Turn off 2-step login for one admin user (lost phone)';

    public function handle(TwoFactor $tfa): int
    {
        $u = User::where('email', $this->argument('email'))->where('type', User::TYPE_ADMIN)->first();
        if (! $u || ! $tfa->enabled($u)) {
            $this->error($u ? '2-step login is already off for this user.' : 'No admin user with this email.');

            return self::FAILURE;
        }
        $tfa->disable($u);
        $this->info('2-step login is off. The user can sign in with the password and set it up again.');

        return self::SUCCESS;
    }
}
