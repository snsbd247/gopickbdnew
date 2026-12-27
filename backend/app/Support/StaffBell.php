<?php

namespace App\Support;

use App\Models\User;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;

/** যে স্টাফ একটা জায়গা দেখতে পারে তাদের ঘণ্টা (bell) — ভুল হলে মূল কাজ থামে না */
class StaffBell
{
    public static function ring(string $area, string $title, string $body, string $url, string $icon = 'heroicon-o-bell', string $color = 'warning'): void
    {
        rescue(function () use ($area, $title, $body, $url, $icon, $color) {
            $users = User::where('type', User::TYPE_ADMIN)->where('is_active', true)->get()->filter(fn (User $u) => Permissions::allows($u, $area, 'view'));
            if ($users->isNotEmpty()) {
                Notification::make()->title($title)->body(mb_substr($body, 0, 200))->icon($icon)->iconColor($color)
                    ->actions([Action::make('view')->label('Open')->url($url)->markAsRead()])->sendToDatabase($users);
            }
        }, report: true);
    }
}
