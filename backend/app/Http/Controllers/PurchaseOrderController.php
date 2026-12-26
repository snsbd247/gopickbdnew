<?php

namespace App\Http\Controllers;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Services\Inventory\PurchaseOrders;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Purchase order: অ্যাডমিনের A4 আর সাপ্লায়ারের পাতা /po/{token} */
class PurchaseOrderController extends Controller
{
    public function print(Request $r, SettingsRepository $s, int $id): Response
    {
        abort_unless(PurchaseOrders::on() && Permissions::allows($r->user(), 'purchase_orders', 'view'), 403);

        return response()->view('print.doc', $this->doc(PurchaseOrder::findOrFail($id), $s));
    }

    public function show(SettingsRepository $s, string $token): Response
    {
        abort_unless(PurchaseOrders::on(), 404);
        $po = PurchaseOrder::where('token', $token)->whereNotNull('sent_at')->firstOrFail();
        abort_if($po->status === PurchaseOrder::CANCELLED, 404);

        return response()->view('print.doc', ['autoprint' => false] + $this->doc($po, $s))
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    private function doc(PurchaseOrder $po, SettingsRepository $s): array
    {
        $po->load('items.product', 'supplier', 'creator', 'warehouse');
        $m = fn (float $v) => '৳'.number_format($v, 2);

        return [
            'title' => 'PURCHASE ORDER', 'no' => $po->order_no, 'date' => $po->order_date->format('d M Y'),
            'party' => ['Supplier', $po->supplier?->name, collect([$po->supplier?->phone, $po->supplier?->address])->filter()->implode(' · ')],
            'meta' => array_filter(['Needed by' => $po->expected_on?->format('d M Y'), 'Deliver to' => $po->warehouse?->name, 'Prepared by' => $po->creator?->name]),
            'head' => ['#', 'Product', 'Qty', 'Unit price', 'Amount'],
            'rows' => $po->items->values()->map(fn (PurchaseOrderItem $i, $k) => [$k + 1, $i->description, Qty::label($i->qty, $i->product?->unit), $m($i->unit_cost), $m($i->qty * $i->unit_cost)])->all(),
            'totals' => ['Total' => $m($po->total)], 'note' => $po->note, 'sign' => ['Supplier', 'Authorised signature'],
            'site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $s->get('general.phone'), 'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')],
        ];
    }
}
