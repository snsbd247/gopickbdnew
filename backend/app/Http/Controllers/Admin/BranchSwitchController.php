<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Branches;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** উপরের "শাখা বাছাই" (Multi-branch): বাছা শাখা session-এ; 0 = সব শাখা (অনুমতি থাকলে) */
class BranchSwitchController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return new RedirectResponse(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(Branches::enabled(), 404);

        $id = (int) $request->input('branch', 0);
        $options = Branches::switcherOptions($user);
        if ($id === 0 && Branches::canSeeAll($user)) {
            $request->session()->forget(Branches::SESSION);
        } elseif (isset($options[$id])) {
            $request->session()->put(Branches::SESSION, $id);
        } else {
            abort(403);
        }
        Branches::flush();

        // খোলা রেকর্ডটা অন্য শাখার হতে পারে — তালিকায় ফেরা নিরাপদ, তবে একই পাতা হলে সেখানেই
        $back = (string) $request->input('back', '');

        return new RedirectResponse(str_starts_with($back, url('/admin')) ? $back : Filament::getPanel('admin')->getUrl());
    }
}
