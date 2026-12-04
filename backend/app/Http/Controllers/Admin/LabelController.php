<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductVariant;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * বারকোড/SKU লেবেল প্রিন্ট (ফেজ ১১): A4-এ ৩ × ৮ = ২৪টা লেবেল।
 * /admin/labels?items=12:2,15-7:3  → প্রোডাক্ট 12-এর ২টা, প্রোডাক্ট 15 ভ্যারিয়েন্ট 7-এর ৩টা
 */
class LabelController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(\App\Support\Permissions::allows($user, 'products', 'edit'), 403);

        $labels = [];
        foreach (array_filter(explode(',', (string) $request->query('items'))) as $part) {
            [$ref, $copies] = array_pad(explode(':', $part, 2), 2, 1);
            [$pid, $vid] = array_pad(explode('-', $ref, 2), 2, null);
            $p = Product::find((int) $pid);
            if (! $p) {
                continue;
            }
            $v = $vid ? ProductVariant::where('product_id', $p->id)->find((int) $vid) : null;
            // POS-এ স্ক্যান করলে ঠিক এই ভ্যারিয়েন্টটা আসে: নিজের barcode → নিজের SKU → P{id}-{variant}
            $code = $v
                ? ($v->barcode ?: $v->sku ?: 'P'.$p->id.'-'.$v->id)
                : ($p->barcode ?: $p->sku ?: 'P'.$p->id);
            $price = $v ? ((float) ($v->sale_price ?: $v->price) ?: $p->effectivePrice()) : $p->effectivePrice();
            for ($i = 0; $i < max(1, min(200, (int) $copies)); $i++) {
                $labels[] = [
                    'name' => $p->name, 'variant' => $v ? collect($v->options)->filter()->implode(' / ') : null,
                    'code' => $code, 'price' => $price, 'svg' => \App\Support\Barcode128::svg($code),
                ];
            }
        }
        abort_if(! $labels, 404, 'No products chosen.');

        return response()->view('print.labels', ['labels' => array_slice($labels, 0, 600), 'shop' => \App\Support\Brand::name()]);
    }
}
