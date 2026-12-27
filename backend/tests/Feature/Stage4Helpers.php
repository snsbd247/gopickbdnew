<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesSeeder;

/** v1.52.0-এর মডিউলগুলোর টেস্টের সাধারণ অংশ */
trait Stage4Helpers
{
    protected User $mgr;

    protected function start(array $modules, string $at = '2027-01-10 09:00'): void
    {
        $this->travelTo(CarbonImmutable::parse($at));
        $this->seed(RolesSeeder::class);
        Modules::save(array_fill_keys($modules, true));
        $this->mgr = $this->staff(User::ROLE_MANAGER);
        $this->actingAs($this->mgr, 'web');
    }

    protected function staff(string $role): User
    {
        $u = User::factory()->create(['type' => User::TYPE_ADMIN]);
        $u->assignRole($role);

        return $u;
    }

    protected function acc(string $key): int
    {
        app(ChartOfAccounts::class)->ensure();

        return (int) Account::where('system_key', $key)->value('id');
    }

    /** ডেবিট − ক্রেডিট */
    protected function balance(string $key): float
    {
        $id = $this->acc($key);

        return round((float) JournalLine::where('account_id', $id)->sum('debit') - (float) JournalLine::where('account_id', $id)->sum('credit'), 2);
    }
}
