<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\JobApplicant;
use App\Services\Recruitment\Recruitment;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** আবেদনের CV: অচেনা মানুষের ফাইল, তাই ব্রাউজারে খোলে না, শুধু ডাউনলোড */
class ApplicantCvController extends Controller
{
    public function __invoke(Request $r, int $id): StreamedResponse
    {
        abort_unless(Recruitment::on() && Permissions::allows($r->user(), 'recruitment', 'view'), 403);
        $a = JobApplicant::findOrFail($id);
        abort_unless($a->cv && Storage::disk('local')->exists($a->cv), 404);

        return Storage::disk('local')->download($a->cv, 'CV-'.(Str::slug($a->name) ?: $a->id).'.'.pathinfo($a->cv, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Content-Type' => 'application/octet-stream']);
    }
}
