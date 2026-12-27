<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_MANAGER, User::ROLE_ORDER_STAFF, User::ROLE_CASHIER, User::ROLE_SHAREHOLDER, User::ROLE_RIDER, User::ROLE_SR, User::ROLE_MECHANIC] as $role) {
            Role::findOrCreate($role, 'web');
        }
        // রোলের পার্মিশন (ডিফল্ট টিক) — App\Support\Permissions
        \App\Support\Permissions::sync();
    }
}
