<?php

namespace Database\Seeders;

use App\Models\DeliveryZone;
use Illuminate\Database\Seeder;

/**
 * মালিকের সিদ্ধান্ত: ডেলিভারি চার্জ অ্যাডমিন থেকে দেয়া হবে, কোডে কোনো পরিমাণ নেই।
 * তাই জোন দুটো বন্ধ অবস্থায় তৈরি হয়। চার্জ বসিয়ে চালু না করা পর্যন্ত চেকআউট হবে না
 * (ভুল করে ফ্রি ডেলিভারি ঠেকাতে)।
 */
class DeliveryZoneSeeder extends Seeder
{
    public function run(): void
    {
        if (DeliveryZone::exists()) {
            return;
        }

        DeliveryZone::create([
            'name' => ['en' => 'Inside Dhaka', 'bn' => 'ঢাকার ভিতরে'],
            'area_type' => DeliveryZone::INSIDE_DHAKA, 'charge' => 0, 'sort' => 0, 'is_active' => false,
        ]);
        DeliveryZone::create([
            'name' => ['en' => 'Outside Dhaka', 'bn' => 'ঢাকার বাইরে'],
            'area_type' => DeliveryZone::OUTSIDE_DHAKA, 'charge' => 0, 'sort' => 1, 'is_active' => false,
        ]);
    }
}
