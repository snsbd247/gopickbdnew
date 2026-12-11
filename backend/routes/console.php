<?php

use Illuminate\Support\Facades\Schedule;

/*
| শেয়ার্ড হোস্টিং (cPanel) — একটাই cron প্রতি মিনিটে:
|   * * * * * cd /home/USER/APP_FOLDER && php artisan schedule:run >> /dev/null 2>&1
| Redis/সুপারভাইজার নেই, তাই কিউ এখানেই প্রতি মিনিটে খালি করা হয়।
*/

Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()->withoutOverlapping()->runInBackground();

Schedule::command('orders:cancel-unpaid --hours=2')->hourly()->withoutOverlapping();

// কুরিয়ারের স্ট্যাটাস (Pathao-তে webhook নেই ধরে; Steadfast webhook মিস হলেও ধরা পড়ে)
Schedule::command('couriers:sync')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('pathao:locations')->weeklyOn(5, '04:30'); // Pathao জেলা/থানা তালিকা (v1.17.0) — queue job

// পুরনো মেয়াদোত্তীর্ণ OTP মুছে ফেলা
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('otp_codes')->where('expires_at', '<', now()->subDay())->delete())->daily();

// cron চলছে কিনা বোঝার জন্য (app:live-check দেখে)
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('scheduler.heartbeat', now()->timestamp, 3600))
    ->everyMinute()->name('scheduler-heartbeat');

// ব্যাকআপ: প্রতিদিন রাত ৩টায় DB, প্রতি সপ্তাহে ছবিসহ
Schedule::command('backup:run')->dailyAt('03:00')->withoutOverlapping();
Schedule::command('backup:run --with-uploads --no-mail')->weeklyOn(5, '03:30')->withoutOverlapping();

// পুরনো লগ পরিষ্কার (DB ছোট রাখতে)
Schedule::call(function () {
    \Illuminate\Support\Facades\DB::table('courier_logs')->where('created_at', '<', now()->subDays(90))->delete();
    \Illuminate\Support\Facades\DB::table('page_views')->where('created_at', '<', now()->subDays(180))->delete();
    \Illuminate\Support\Facades\DB::table('fraud_checks')->where('expires_at', '<', now()->subDays(90))
        ->whereNotIn('id', \Illuminate\Support\Facades\DB::table('orders')->whereNotNull('fraud_check_id')->select('fraud_check_id'))->delete();
})->daily()->name('prune-logs');
Schedule::command('queue:prune-failed --hours=720')->daily();

// মাল্টি-ভেন্ডর (ফেজ ১৫): হোল্ডের দিন পার হওয়া আয় ভেন্ডরের ওয়ালেটে
Schedule::command('marketplace:settle')->dailyAt('02:30')->withoutOverlapping();
