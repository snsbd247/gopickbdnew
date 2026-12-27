<?php

use Illuminate\Support\Facades\Schedule;

/*
| শেয়ার্ড হোস্টিং (cPanel) — একটাই cron প্রতি মিনিটে:
|   * * * * * cd /home/USER/APP_FOLDER && php artisan schedule:run >> /dev/null 2>&1
| Redis/সুপারভাইজার নেই, তাই কিউ এখানেই প্রতি মিনিটে খালি করা হয়।
*/

// অফলাইন সিংক (plan.md §১৪.ছ): শাখার কম্পিউটারে বাইরের সার্ভিসের কাজ চলে না (শুধু মূল সাইটে)
$cloudOnly = fn () => ! \App\Sync\Node::isLocal();
Schedule::command('sync:run')->everyMinute()->withoutOverlapping(10)->when(fn () => \App\Sync\Node::isLocal());
Schedule::command('sync:backup')->dailyAt('13:30')->when(fn () => \App\Sync\Node::isLocal());
// ক্লাউডে পুরনো সিংক নোট পরিষ্কার (সব PC নিয়ে নেওয়ার পর, ৬০ দিন)
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('sync_changes')->where('created_at', '<', now()->subDays(60))->delete())
    ->daily()->name('sync-prune')->when(fn () => \App\Sync\Node::isCloud());

Schedule::command('queue:work --queue=default,low --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()->withoutOverlapping()->runInBackground();

Schedule::command('orders:cancel-unpaid --hours=2')->hourly()->withoutOverlapping()->when($cloudOnly);

// কুরিয়ারের স্ট্যাটাস (Pathao-তে webhook নেই ধরে; Steadfast webhook মিস হলেও ধরা পড়ে)
// অর্ডার কনফার্মেশনের অটো কল (plan.md §৯.ক): সময় হওয়া কল queue-তে
Schedule::command('subscriptions:run')->dailyAt('07:00')->withoutOverlapping()->when($cloudOnly); // Subscription: নিয়মিত অর্ডার (v1.25.0)
Schedule::command('owner-report:send')->everyFiveMinutes()->withoutOverlapping()->when($cloudOnly); // মালিকের দৈনিক রিপোর্ট (v1.44.0)
Schedule::command('feedback:send')->everyFifteenMinutes()->withoutOverlapping()->when($cloudOnly); // ডেলিভারির পর ফিডব্যাক (v1.45.0)
Schedule::command('assets:depreciate')->dailyAt('01:40')->withoutOverlapping()->when($cloudOnly); // Fixed assets: শেষ হওয়া মাসের অবচয়; রোজ চলে, তাই ১ তারিখ বাদ পড়লেও পরে বসে (v1.46.0)
Schedule::command('due:remind')->dailyAt('10:30')->withoutOverlapping()->when($cloudOnly); // Due book: বাকির SMS (v1.23.0)
Schedule::command('garage:remind')->dailyAt('11:00')->withoutOverlapping()->when($cloudOnly); // গাড়ির সার্ভিস আর কাগজের রিমাইন্ডার (v1.50.0)
Schedule::command('pharmacy:refill-remind')->dailyAt('10:45')->withoutOverlapping()->when($cloudOnly); // নিয়মিত রোগীর রিমাইন্ডার (v1.51.0)
Schedule::command('emi:run')->dailyAt('10:15')->withoutOverlapping()->when($cloudOnly); // কিস্তির জরিমানা আর আগের দিনের SMS (v1.51.0)
Schedule::command('crm:remind')->dailyAt('09:10')->withoutOverlapping()->when($cloudOnly); // আজ যে লিডদের ফোন করার কথা (v1.52.0)
Schedule::command('budgets:check')->dailyAt('09:20')->withoutOverlapping()->when($cloudOnly); // বাজেটের ৮০% আর ১০০% (v1.52.0)
Schedule::command('loans:remind')->dailyAt('09:30')->withoutOverlapping()->when($cloudOnly); // ঋণের কিস্তি (v1.52.0)
Schedule::command('fleet:remind')->dailyAt('09:40')->withoutOverlapping()->when($cloudOnly); // নিজেদের গাড়ির কাগজ (v1.52.0)
Schedule::command('rentals:remind')->hourly()->withoutOverlapping()->when($cloudOnly); // ভাড়ার জিনিস সময়ে ফেরেনি (v1.52.0)
Schedule::command('membership:tiers')->dailyAt('01:20')->withoutOverlapping()->when($cloudOnly); // মেম্বারের ধাপ (v1.51.0)
Schedule::command('sms:campaigns')->everyMinute()->withoutOverlapping(5)->when($cloudOnly); // SMS ক্যাম্পেইন, দিনের বেলায় অল্প অল্প করে (v1.51.0)
Schedule::command('appointments:remind')->everyFifteenMinutes()->withoutOverlapping()->when($cloudOnly); // অ্যাপয়েন্টমেন্টের রিমাইন্ডার (v1.50.0)
Schedule::command('contracts:bill')->dailyAt('06:30')->withoutOverlapping()->when($cloudOnly); // চুক্তির নিয়মিত বিল; রোজ চলে, বাদ পড়লে পরদিন বসে (v1.50.0)
Schedule::command('autocall:run')->everyMinute()->withoutOverlapping(5)->when($cloudOnly);
Schedule::command('affiliate:release')->dailyAt('02:15')->withoutOverlapping()->when($cloudOnly); // Affiliate: ফেরতের সময় পার হওয়া কমিশন → তোলা যায়
Schedule::command('biometric:pull')->everyFiveMinutes()->withoutOverlapping()->when($cloudOnly); // হাজিরা মেশিন (pull) — queue job
Schedule::command('couriers:sync')->everyThirtyMinutes()->withoutOverlapping()->when($cloudOnly);
Schedule::command('pathao:locations')->weeklyOn(5, '04:30')->when($cloudOnly); // Pathao জেলা/থানা তালিকা (v1.17.0) — queue job

// পুরনো মেয়াদোত্তীর্ণ OTP মুছে ফেলা
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('otp_codes')->where('expires_at', '<', now()->subDay())->delete())->daily();

// cron চলছে কিনা বোঝার জন্য (app:live-check দেখে)
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::put('scheduler.heartbeat', now()->timestamp, 3600))
    ->everyMinute()->name('scheduler-heartbeat');

// ব্যাকআপ: প্রতিদিন রাত ৩টায় DB, প্রতি সপ্তাহে ছবিসহ
Schedule::command('backup:run')->dailyAt('03:00')->withoutOverlapping()->when($cloudOnly);
Schedule::command('backup:run --with-uploads --no-mail')->weeklyOn(5, '03:30')->withoutOverlapping()->when($cloudOnly);

// বাদ পড়া রাতের ব্যাকআপ পরের ঘণ্টায়, Drive-এ না গেলে আবার, ২ দিন না হলে সতর্কতা (v1.49.0)
Schedule::command('backup:check')->hourlyAt(20)->withoutOverlapping()->when($cloudOnly);

// পুরনো লগ পরিষ্কার (DB ছোট রাখতে)
Schedule::call(function () {
    \Illuminate\Support\Facades\DB::table('courier_logs')->where('created_at', '<', now()->subDays(90))->delete();
    \Illuminate\Support\Facades\DB::table('page_views')->where('created_at', '<', now()->subDays(180))->delete();
    \Illuminate\Support\Facades\DB::table('fraud_checks')->where('expires_at', '<', now()->subDays(90))
        ->whereNotIn('id', \Illuminate\Support\Facades\DB::table('orders')->whereNotNull('fraud_check_id')->select('fraud_check_id'))->delete();
})->daily()->name('prune-logs');
Schedule::command('queue:prune-failed --hours=720')->daily();
// কাজের হিসাব: ১ বছর রাখা হয় (v1.49.0)
Schedule::call(fn () => \App\Models\ActivityLog::where('created_at', '<', now()->subDays(\App\Services\Security\ActivityLogger::KEEP_DAYS))->delete())->daily()->name('activity-prune');
// Social inbox: ১৮০ দিনের পুরনো ছবি/ফাইল (হোস্টিংয়ের জায়গা)
Schedule::call(fn () => app(\App\Services\Social\SocialInbox::class)->pruneMedia())->dailyAt('04:10')->name('social-prune')->when($cloudOnly);

// মাল্টি-ভেন্ডর (ফেজ ১৫): হোল্ডের দিন পার হওয়া আয় ভেন্ডরের ওয়ালেটে
Schedule::command('marketplace:settle')->dailyAt('02:30')->withoutOverlapping()->when($cloudOnly);
