<?php

namespace App\Filament\Support;

use App\Services\Pos\PosService;

/** POS-এর সেটিং/কাউন্টার/রিপোর্ট: মডিউল চালু + ম্যানেজার বা সুপার অ্যাডমিন */
trait PosAccess
{
    public static function canAccess(): bool
    {
        return PosService::on() && (bool) auth()->user()?->canManageCatalog();
    }
}
