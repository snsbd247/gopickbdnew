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
        $u = auth()->user();

        // Shareholder (শুধু দেখা) সেটিংস-ধরনের রিসোর্স দেখে না (plan.md §১৪.ঙ-খ)
        // রোলের পার্মিশন (App\Support\Permissions — Staff & Roles → Roles)
        return $u !== null && \App\Support\Permissions::canOpen(static::class);
    }

    /** true = শুধু Super Admin/Manager (সেটিংস-ধরনের) */
    protected static function managersOnly(): bool
    {
        return false;
    }
}
