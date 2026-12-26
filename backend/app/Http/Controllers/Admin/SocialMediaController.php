<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SocialMessage;
use App\Services\Social\SocialInbox;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Social inbox: কাস্টমারের পাঠানো ছবি/ভয়েস/PDF (প্রাইভেট — শুধু অনুমতি আছে এমন স্টাফ) */
class SocialMediaController extends Controller
{
    public function __invoke(Request $r, int $message, int $i)
    {
        abort_unless($r->user() && SocialInbox::on() && Permissions::allows($r->user(), 'social_inbox', 'view'), 403);
        $f = SocialMessage::findOrFail($message)->attachments[$i] ?? null;
        abort_unless($f && isset($f['path'], $f['mime']) && isset(SocialInbox::MIMES[$f['mime']]) && Storage::disk(SocialInbox::DISK)->exists($f['path']), 404);

        return Storage::disk(SocialInbox::DISK)->response($f['path'], null, ['Content-Type' => $f['mime'], 'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; media-src 'self'; style-src 'unsafe-inline'", 'Cache-Control' => 'private, max-age=86400']);
    }
}
