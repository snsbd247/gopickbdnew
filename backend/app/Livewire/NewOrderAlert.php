<?php

namespace App\Livewire;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\Ui;
use App\Models\Order;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Livewire\Component;

/**
 * নতুন অর্ডারের পপ-আপ (মালিকের নির্দেশ, 2026-12-02): অ্যাডমিন প্যানেলের প্রতিটা পেজে ১৫ সেকেন্ড পরপর দেখে;
 * নতুন অর্ডার এলে কোণায় পপ-আপ + "View order" (অর্ডার ডিটেইলস পেজ) + ছোট শব্দ।
 * নিজের হাতে বানানো (ম্যানুয়াল) অর্ডারে নিজেকে পপ-আপ দেখায় না।
 */
class NewOrderAlert extends Component
{
    public const MAX_POPUPS = 3;

    public int $lastId = 0;

    public function mount(): void
    {
        $this->lastId = (int) session('nr_last_order_alert', Order::max('id') ?? 0);
    }

    public function check(): void
    {
        $user = auth()->user();
        if (! $user || ! $user->isAdmin() || ! $user->is_active) {
            return; // শুধু অ্যাডমিন (কাস্টমার/ভেন্ডর সেশন থেকে অর্ডারের খবর নয়)
        }
        if (! \App\Support\Permissions::allows($user, 'orders', 'view')) {
            return; // অর্ডার দেখার অনুমতি নেই (হিসাবরক্ষক, রাইডার ...)
        }
        $new = Order::where('id', '>', $this->lastId)->orderBy('id')->limit(20)->get();
        if ($new->isEmpty()) {
            return;
        }
        $this->lastId = (int) $new->max('id');
        session(['nr_last_order_alert' => $this->lastId]);

        $show = $new->reject(fn (Order $o) => $o->created_by === $user->id);
        foreach ($show->take(self::MAX_POPUPS) as $o) {
            Notification::make()
                ->title('New order #'.$o->order_no)
                ->body($o->name.' · '.Ui::money($o->total).' · '.(Order::SOURCES[$o->source] ?? $o->source))
                ->icon('heroicon-o-shopping-cart')->iconColor('success')
                ->actions([Action::make('view')->label('View order')->button()->url(OrderResource::getUrl('view', ['record' => $o]))])
                ->persistent()
                ->send();
        }
        if ($show->count() > self::MAX_POPUPS) {
            Notification::make()->title('+'.($show->count() - self::MAX_POPUPS).' more new orders')
                ->actions([Action::make('all')->label('Open orders')->url(OrderResource::getUrl())])->persistent()->send();
        }
        if ($show->isNotEmpty()) {
            $this->dispatch('nr-new-order');
        }
    }

    /** বেলের তালিকায় ইতিহাস — অর্ডার হওয়ার পর একবার, যে স্টাফ অর্ডার দেখতে পারে তাদের (নিজে বানালে নিজেকে নয়) */
    public static function notifyStaff(Order $o): void
    {
        $users = \App\Support\StaffBell::forOrder($o)->reject(fn ($u) => $u->id === $o->created_by)->values();
        if ($users->isEmpty()) {
            return;
        }
        Notification::make()
            ->title('New order #'.$o->order_no)
            ->body($o->name.' · '.Ui::money($o->total).' · '.(Order::SOURCES[$o->source] ?? $o->source))
            ->icon('heroicon-o-shopping-cart')->iconColor('success')
            ->actions([Action::make('view')->label('View order')->url(OrderResource::getUrl('view', ['record' => $o]))->markAsRead()])
            ->sendToDatabase($users);
    }

    public function render()
    {
        return view('livewire.new-order-alert');
    }
}
