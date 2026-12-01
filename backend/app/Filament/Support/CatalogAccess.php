<?php

namespace App\Filament\Support;

/**
 * ক্যাটালগ/কনটেন্ট রিসোর্স শুধু Super Admin আর Manager দেখতে পারবে।
 * Order Staff এগুলো দেখবে না (অর্ডার রিসোর্স ফেজ ২-এ)।
 */
trait CatalogAccess
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canManageCatalog();
    }
}
