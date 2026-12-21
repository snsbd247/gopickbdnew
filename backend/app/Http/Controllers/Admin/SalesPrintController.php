<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Sales\StoreSales;
use App\Services\Settings\SettingsRepository;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/** Sales-এর A4 ইনভয়েস (মডিউল store_sales) — POS-এর থার্মাল রসিদ আলাদা (PosPrintController) */
class SalesPrintController extends Controller
{
    private function guard(Request $r, Order $order, array $sources = [Order::SOURCE_STORE]): \App\Models\User
    {
        $u = $r->user();
        abort_unless($u && $u->canAccessPanel(Filament::getPanel('admin')) && StoreSales::on()
            && (\App\Support\Permissions::allows($u, 'sales') || \App\Support\Permissions::allows($u, 'orders')), 403);
        abort_unless(in_array($order->source, $sources, true), 404);

        return $u;
    }

    /** একই বিক্রি থার্মাল প্রিন্টারে — POS রসিদের ডিজাইন, কাগজ/লোগো/নিচের লেখা POS settings থেকে (মালিকের অনুরোধ, v1.34.2) */
    public function receipt(Request $r, SettingsRepository $s, Order $order)
    {
        $this->guard($r, $order);
        $order->load(['items', 'orderPayments', 'creator']);

        return response()->view('print.pos-receipt', [
            'o' => $order, 'shop' => PosPrintController::shopInfo($s, $order->branch_id), 'walkIn' => false,
            'auto' => false, 'copies' => 1,
            'barcode' => \App\Support\Barcode128::svg($order->order_no, 40, 2),
        ]);
    }

    public function invoice(Request $r, SettingsRepository $s, Order $order)
    {
        // A4: দোকানের সেল আর POS-এর বিক্রি দুটোই একই ডিজাইনে (মালিকের অনুরোধ)
        $u = $this->guard($r, $order, Order::COUNTER_SOURCES);
        $order->load(['items', 'orderPayments', 'creator', 'customer']);

        $b = $order->branch_id && \App\Support\Branches::enabled() ? \App\Models\Branch::find($order->branch_id) : null;
        $b = $b && ! $b->is_head_office ? $b : null;
        $paid = round((float) $order->orderPayments->where('method', '!=', 'wallet')->sum('amount') + (float) $order->wallet_used, 2);

        return response()->view('print.sales-invoice', [
            'o' => $order,
            'site' => [
                'name' => \App\Support\Brand::name(),
                'logo' => \App\Support\Brand::logo(),
                'address' => $b ? ($b->invoice_note ?: $b->address ?: $s->get('general.address_en')) : $s->get('general.address_en'),
                'phone' => $b?->phone ?: $s->get('general.phone'),
                'email' => $s->get('general.email'),
                'bin' => $s->get(\App\Services\Vat\Mushak::BIN),
            ],
            // সিরিয়ালের পণ্য (মডিউল serials): লাইনের নিচে সিরিয়াল আর ওয়ারেন্টি
            'serials' => \App\Models\ProductSerial::where('order_id', $order->id)->get()->groupBy('order_item_id'),
            'paid' => $paid,
            'due' => max(0, round((float) $order->total - $paid, 2)),
            'words' => \App\Support\AmountInWords::taka((float) $order->total),
            'footer' => (string) $s->get('sales.invoice_footer', ''),
            'terms' => array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $s->get('sales.invoice_terms', ''))))),
            'service' => (string) $s->get('sales.service_center', ''),
            'hours' => (string) $s->get('sales.warranty_hours', ''),
            'website' => preg_replace('#^https?://#', '', rtrim((string) config('app.url'), '/')),
            'location' => $order->warehouse_id ? \App\Models\Warehouse::withoutGlobalScope('branch')->whereKey($order->warehouse_id)->value('name') : null,
            // ওয়ারেন্টি (দিন): পণ্যের warranty_months থেকে — ১২ মাস = ৩৬৫ দিন, ৬ মাস = ১৮০ দিন
            'wdays' => \App\Models\Product::withTrashed()->whereIn('id', $order->items->pluck('product_id'))->pluck('warranty_months', 'id')
                ->map(fn ($m) => (int) $m % 12 === 0 ? intdiv((int) $m, 12) * 365 : (int) $m * 30)->all(),
            'printedBy' => $u->name,
            'barcode' => \App\Support\Barcode128::svg($order->order_no, 34, 1.6),
        ]);
    }
}
