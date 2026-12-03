<?php

namespace App\Filament\Support;

use App\Models\Order;
use Filament\Support\Colors\Color;

/** অর্ডারের সোর্স আর স্ট্যাটাসের ব্যাজের রং ও লেখা (UI.md অনুযায়ী) */
class OrderBadges
{
    public static function sourceLabel(?string $source): string
    {
        return Order::SOURCES[$source] ?? (string) $source;
    }

    public static function sourceColor(?string $source): array
    {
        return match ($source) {
            Order::SOURCE_WEBSITE => Color::hex('#1E4C8F'),
            Order::SOURCE_LANDING => Color::hex('#B45309'),
            Order::SOURCE_WHATSAPP => Color::hex('#14663A'),
            Order::SOURCE_FACEBOOK => Color::hex('#3B3FA8'),
            Order::SOURCE_ADMIN => Color::hex('#6D28D9'),
            Order::SOURCE_POS => Color::hex('#0F766E'),
            default => Color::Stone,
        };
    }

    public static function statusLabel(?string $status): string
    {
        return Order::STATUSES[$status] ?? (string) $status;
    }

    public static function statusColor(?string $status): string|array
    {
        return match ($status) {
            Order::PENDING => 'warning',
            Order::ON_HOLD => 'gray',
            Order::CONFIRMED, Order::PROCESSING => 'info',
            Order::SHIPPED => 'primary',
            Order::DELIVERED, Order::PARTIAL_DELIVERED => 'success',
            Order::RETURNED, Order::CANCELLED => 'danger',
            default => 'gray',
        };
    }
}
