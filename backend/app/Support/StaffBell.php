<?php

namespace App\Support;

use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

/** যে স্টাফ একটা জায়গা দেখতে পারে তাদের ঘণ্টা (bell) — ভুল হলে মূল কাজ থামে না */
class StaffBell
{
    /** এই অর্ডারের খবর যাদের পাওয়ার কথা: Orders দেখার অনুমতি আছে, আর অর্ডারটা নিজের শাখার (বা সব শাখা দেখে) */
    public static function forOrder(\App\Models\Order $o, string $area = 'orders'): Collection
    {
        return User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()->filter(function (User $u) use ($o, $area) {
            if (! Permissions::allows($u, $area, 'view')) {
                return false;
            }
            $ids = Branches::enabled() && $o->branch_id ? Branches::allowedIds($u) : null;

            return $ids === null || in_array((int) $o->branch_id, $ids, true);
        })->values();
    }

    public static function ring(string $area, string $title, string $body, string $url, string $icon = 'heroicon-o-bell', string $color = 'warning'): void
    {
        rescue(fn () => self::tell(User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()->filter(fn (User $u) => Permissions::allows($u, $area, 'view')), $title, $body, $url, $icon, $color), report: true);
    }

    /** শুধু এই কয়জনকে @param Collection<int, User> $users */
    public static function tell(Collection $users, string $title, string $body, string $url, string $icon = 'heroicon-o-bell', string $color = 'warning'): void
    {
        rescue(function () use ($users, $title, $body, $url, $icon, $color) {
            if ($users->isNotEmpty()) {
                Notification::make()->title($title)->body(mb_substr($body, 0, 200))->icon($icon)->iconColor($color)
                    ->actions([Action::make('view')->label('Open')->url($url)->markAsRead()])->sendToDatabase($users);
            }
        }, report: true);
    }
}
