<?php

namespace App\Filament\Vendor\Pages\Account;

/** ভেন্ডর প্যানেলের My profile — অ্যাডমিনের পেজটাই */
class MyProfile extends \App\Filament\Pages\Account\MyProfile
{
    protected static string $passwordPage = ChangePassword::class;
}
