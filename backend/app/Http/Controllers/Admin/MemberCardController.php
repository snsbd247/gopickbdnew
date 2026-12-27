<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Membership\Membership;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** মেম্বার কার্ড (৮৫.৬ × ৫৪ মিমি): নাম, নম্বর, QR */
class MemberCardController extends Controller
{
    public function __invoke(Request $r, int $id, SettingsRepository $s): Response
    {
        abort_unless(Membership::on() && Permissions::allows($r->user(), 'members', 'view'), 403);

        return response()->view('print.member-card', ['m' => Member::with('tier')->findOrFail($id), 'phone' => $s->get('general.phone')]);
    }
}
