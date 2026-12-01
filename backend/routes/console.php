<?php

use Illuminate\Support\Facades\Schedule;

/*
| শেয়ার্ড হোস্টিং (cPanel) — একটাই cron প্রতি মিনিটে:
|   * * * * * cd /home/nokshirong/nokshirong && php artisan schedule:run >> /dev/null 2>&1
| Redis/সুপারভাইজার নেই, তাই কিউ এখানেই প্রতি মিনিটে খালি করা হয়।
*/

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()->withoutOverlapping()->runInBackground();

Schedule::command('orders:cancel-unpaid --hours=2')->hourly()->withoutOverlapping();

// কুরিয়ারের স্ট্যাটাস (Pathao-তে webhook নেই ধরে; Steadfast webhook মিস হলেও ধরা পড়ে)
Schedule::command('couriers:sync')->everyThirtyMinutes()->withoutOverlapping();

// পুরনো মেয়াদোত্তীর্ণ OTP মুছে ফেলা
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('otp_codes')->where('expires_at', '<', now()->subDay())->delete())->daily();
