<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Shareholder (শুধু দেখবে) — plan.md §১৪.ঙ-খ।
 * - শুধু Shareholder রোল থাকলে (Super Admin/Manager/Order staff/Cashier নয়) অ্যাকাউন্টটা "শুধু দেখার"।
 * - তিন স্তরে আটকানো:
 *   ১) Gate::before — রিসোর্সের create/edit/delete ইত্যাদি বাটন লুকায়;
 *   ২) সব Filament action (দেখা/প্রিন্ট ছাড়া) লুকায়;
 *   ৩) অ্যাডমিন রিকোয়েস্টে কোনো মডেল সেভ/ডিলিট হলে থামায় (নিজের প্রোফাইল/পাসওয়ার্ড আর নোটিফিকেশন পড়া ছাড়া)।
 */
class ReadOnlyAccess
{
    /** দেখার মতো ability — এগুলো ছাড়া সব লেখার কাজ */
    public const VIEW_ABILITIES = ['viewAny', 'view'];

    /** যে action নামগুলো শুধু দেখা/প্রিন্ট/ফিল্টার — লুকায় না */
    private const SAFE_ACTION = '/^(view|print|invoice|packing|receipt|preview|open|filter|applyFilters|resetFilters|removeTableFilter|toggleColumns|profile|logout|account|close|cancel)/i';

    public static function isReadOnly(?User $u): bool
    {
        return $u !== null && $u->hasRole(User::ROLE_SHAREHOLDER)
            && ! $u->hasAnyRole([User::ROLE_SUPER_ADMIN, User::ROLE_MANAGER, User::ROLE_ORDER_STAFF, User::ROLE_CASHIER]);
    }

    /** এই রিকোয়েস্টে শুধু-দেখার নিয়ম চালু কিনা (অ্যাডমিন প্যানেল/লাইভওয়্যার) */
    public static function active(): bool
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return false;
        }
        $u = auth()->user();

        return $u instanceof User && self::isReadOnly($u) && (request()->is('admin', 'admin/*', 'livewire/*') || app()->runningUnitTests());
    }

    public static function safeAction(?string $name): bool
    {
        return $name !== null && (bool) preg_match(self::SAFE_ACTION, $name);
    }

    /** মডেল সেভ/ডিলিটের আগে — শুধু-দেখার অ্যাকাউন্ট হলে থামায় */
    public static function guard(Model $m): void
    {
        if (! self::active()) {
            return;
        }
        $u = auth()->user();
        // নিজের প্রোফাইল/পাসওয়ার্ড/লগইন টোকেন আর নোটিফিকেশন "পড়া হয়েছে" — চলবে
        if (($m instanceof User && $m->getKey() === $u?->getKey()) || $m instanceof DatabaseNotification) {
            return;
        }
        throw new AuthorizationException('This is a view-only account (Shareholder). Nothing can be changed.');
    }
}
