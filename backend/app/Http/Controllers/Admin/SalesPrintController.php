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
    public function invoice(Request $r, SettingsRepository $s, Order $order)
    {
        $u = $r->user();
        abort_unless($u && $u->canAccessPanel(Filament::getPanel('admin')) && StoreSales::on()
            && (\App\Support\Permissions::allows($u, 'sales') || \App\Support\Permissions::allows($u, 'orders')), 403);
        abort_unless($order->source === Order::SOURCE_STORE, 404);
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
            'barcode' => \App\Support\Barcode128::svg($order->order_no, 34, 1.6),
        ]);
    }
}
