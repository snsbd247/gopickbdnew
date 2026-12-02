<?php

namespace App\Filament\Vendor\Pages;

use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\VendorEarning;
use App\Services\Marketplace\VendorService;
use Filament\Pages\Dashboard as BaseDashboard;

/** ভেন্ডরের ড্যাশবোর্ড: অবস্থা, ওয়ালেট, এই মাসের বিক্রি, প্রোডাক্ট, সাম্প্রতিক অর্ডার */
class Dashboard extends BaseDashboard
{
    protected static string $view = 'filament.vendor.dashboard';

    public function getTitle(): string
    {
        return 'Dashboard';
    }

    public function getViewData(): array
    {
        $v = CurrentVendor::get();
        $svc = app(VendorService::class);
        $m0 = now()->startOfMonth();
        $earn = VendorEarning::where('vendor_id', $v?->id ?? 0)->where('created_at', '>=', $m0);
        $products = Product::where('vendor_id', $v?->id ?? 0);

        return [
            'vendor' => $v,
            'cards' => $v ? [
                ['Wallet balance', Ui::money($svc->available($v)), 'Ready to withdraw'],
                ['Waiting', Ui::money($svc->pendingEarnings($v)), 'Holding '.$svc->settleDays().' day(s) after delivery'],
                ['Sales (month)', Ui::money((float) (clone $earn)->sum('sale_amount')), 'Delivered items'],
                ['You earned (month)', Ui::money((float) (clone $earn)->sum('earning')), 'After commission'],
                ['Products live', (clone $products)->where('approval_status', 'approved')->where('status', Product::STATUS_ACTIVE)->count(), 'On the website'],
                ['Waiting approval', (clone $products)->where('approval_status', 'pending')->count(), 'Checked by the shop'],
            ] : [],
            'recent' => OrderItem::with('order')->where('vendor_id', $v?->id ?? 0)->latest('id')->limit(8)->get(),
            'statuses' => Order::STATUSES,
        ];
    }
}
