<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StockLocation;
use App\Services\Inventory\Locations;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** তাকের স্টিকার (মডিউল locations): A4-এ ৩ × ৮। /admin/shelves/print?ids=1,2,3 */
class ShelfLabelController extends Controller
{
    public function __invoke(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(Locations::on() && \App\Support\Permissions::allows($user, 'locations', 'view'), 403);
        $ids = array_filter(array_map('intval', explode(',', (string) $request->query('ids'))));
        $rows = StockLocation::with('warehouse')->whereIn('id', $ids)->orderBy('sort')->limit(600)->get();
        abort_if($rows->isEmpty(), 404);

        return response()->view('print.shelf-labels', ['rows' => $rows]);
    }
}
