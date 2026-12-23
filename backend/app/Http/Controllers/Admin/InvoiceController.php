<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;

/**
 * প্রিন্টযোগ্য ইনভয়েস (একটা বা অনেকগুলো একসাথে)।
 * PDF-এর বদলে HTML + ব্রাউজার প্রিন্ট — বাংলা লেখা (যুক্তাক্ষর) সঠিকভাবে দেখায়, dompdf-এ যা ভাঙে।
 */
class InvoiceController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }

        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn ($v) => (int) $v)->filter()->unique()->take(100);

        // কে কোন ইনভয়েস দেখবে: অর্ডার/শিপমেন্টের পার্মিশন = সব (শাখার ফিল্টারসহ), শুধু Sales = দোকানের বিক্রি,
        // রাইডার = শুধু নিজের পার্সেল; বাকিদের নয়
        $all = Permissions::allows($user, 'orders', 'view') || Permissions::allows($user, 'shipments', 'view');
        $sales = ! $all && Permissions::allows($user, 'sales', 'view');
        $rider = ! $all && ! $sales && Permissions::allows($user, 'my_deliveries', 'view');
        abort_unless($all || $sales || $rider, 403);

        $orders = Order::with(['items', 'deliveryZone', 'orderPayments', 'posSession.terminal', 'creator'])->whereIn('id', $ids)
            ->when($sales, fn ($q) => $q->whereIn('source', Order::COUNTER_SOURCES))
            ->when($rider, fn ($q) => $q->whereHas('shipments', fn ($s) => $s->where('rider_id', $user->id)))
            ->orderBy('id')->get();
        abort_if($orders->isEmpty(), 404);

        return response()->view('invoices.print', [
            'orders' => $orders,
            'slip' => $request->boolean('slip'),
            'site' => [
                'name' => \App\Support\Brand::name(),
                'logo' => \App\Support\Brand::logo(),
                'phone' => $settings->get('general.phone'),
                'email' => $settings->get('general.email'),
                'address' => $settings->get('general.address_en'),
                'tagline' => $settings->get('general.tagline_en'),
            ],
        ]);
    }
}
