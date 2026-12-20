<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductSerial;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * সিরিয়ালের স্টিকার (মডিউল serials): A4-এ ৪ × ১০ = ৪০টা — নাম, সিরিয়ালের বারকোড, ওয়ারেন্টি।
 * /admin/serials/print?purchase=5  বা  ?ids=1,2,3
 */
class SerialLabelController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(\App\Services\Serial\Serials::on() && \App\Support\Permissions::allows($user, 'serials', 'view'), 403);

        $q = ProductSerial::query()->with(['product', 'variant'])->orderBy('id');
        if ($p = (int) $request->query('purchase')) {
            $q->where('purchase_id', $p);
        } else {
            $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
            abort_if(! $ids, 404);
            $q->whereIn('id', $ids);
        }
        $labels = $q->limit(1000)->get()->map(fn (ProductSerial $s) => [
            'name' => $s->label(), 'code' => $s->serial, 'svg' => \App\Support\Barcode128::svg($s->serial),
            'warranty' => $s->warranty_months ? $s->warranty_months.' months warranty' : null,
        ])->all();
        abort_if(! $labels, 404, 'No serial numbers.');

        return response()->view('print.serial-labels', ['labels' => $labels, 'shop' => \App\Support\Brand::name()]);
    }
}
