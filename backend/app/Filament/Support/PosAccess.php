<?php

namespace App\Filament\Support;

use App\Services\Pos\PosService;

/** POS-এর সেটিং/কাউন্টার/রিপোর্ট: মডিউল চালু + ম্যানেজার বা সুপার অ্যাডমিন */
trait PosAccess
{
    public static function canAccess(): bool
    {
        $u = auth()->user();

        return PosService::on() && (bool) (static::managersOnly() ? $u?->canManageCatalog() : $u?->canViewBusiness());
    }

    /** true = শুধু Super Admin/Manager (সেটিংস) */
    protected static function managersOnly(): bool
    {
        return false;
    }
}
