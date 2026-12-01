<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesSeeder::class,
            AdminUserSeeder::class,
            SettingsSeeder::class,
            DeliveryZoneSeeder::class,
            MessageTemplateSeeder::class,
        ]);

        // ডেমো ক্যাটালগ শুধু লোকালে স্বয়ংক্রিয়ভাবে চলে
        if (app()->environment('local')) {
            $this->call(DemoCatalogSeeder::class);
        }
    }
}
