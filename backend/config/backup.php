<?php

return [
    // cPanel-এ সাধারণত শুধু "mysqldump" লিখলেই চলে; না চললে পুরো পাথ (যেমন /usr/bin/mysqldump)
    'mysqldump' => env('BACKUP_MYSQLDUMP_PATH', 'mysqldump'),
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),
    // সার্ভারের বাইরে কপি: এই ঠিকানায় ছোট DB ব্যাকআপ ইমেইলে যাবে (SMTP সেট থাকতে হবে)
    'mail_to' => env('BACKUP_MAIL_TO'),
    // ইমেইলের কপি AES-256 পাসওয়ার্ড-জিপে যায়; পাসওয়ার্ড না থাকলে ফাইল সংযুক্ত হয় না (শুধু খবর যায়)
    'zip_password' => env('BACKUP_ZIP_PASSWORD'),
];
