<?php

namespace App\Filament\Support;

use App\Support\Modules;

/**
 * মডিউলের পেজ/রিসোর্স: মডিউল চালু থাকলে আর ক্যাটালগ ম্যানেজার হলে দেখা যায় (ফেজ ৯)।
 * ব্যবহারকারী ক্লাসে `public const MODULE = '...'` দিতে হয় (App\Support\Modules::ALL-এর key)।
 */
trait ModuleAccess
{
    public static function canAccess(): bool
    {
        return Modules::enabled(static::MODULE) && (bool) auth()->user()?->canViewBusiness(); // Shareholder দেখে, বদলাতে পারে না
    }
}
