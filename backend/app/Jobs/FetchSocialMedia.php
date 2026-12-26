<?php

namespace App\Jobs;

use App\Models\SocialMessage;
use App\Services\Social\MetaInboxClient;
use App\Services\Social\SocialInbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/** কাস্টমারের পাঠানো ছবি/ভয়েস/PDF নিজেদের সার্ভারে রাখা (Meta-র ঠিকানা কদিন পরে মরে যায়); প্রাইভেট disk */
class FetchSocialMedia implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public int $messageId) {}

    public function handle(MetaInboxClient $client, SocialInbox $inbox): void
    {
        $m = SocialMessage::find($this->messageId);
        if (! $m || ! $m->attachments) {
            return;
        }
        $files = $m->attachments;
        foreach ($files as $i => $f) {
            if (isset($f['path']) || ! $inbox->downloadable($f)) {
                continue;
            }
            $wa = ! empty($f['media_id']);
            $url = $wa ? $client->whatsappMediaUrl($f['media_id']) : $f['url'];
            $data = $url ? $client->download($url, $wa, SocialInbox::MAX_MEDIA_BYTES) : null;
            // ধরন ফাইলের ভেতর দেখে ঠিক হয়, পাঠানো নাম/হেডার দেখে নয়
            $mime = $data ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($data) : null;
            if (! $data || ! isset(SocialInbox::MIMES[$mime])) {
                continue;
            }
            $path = 'social/'.$m->conversation_id.'/'.$m->id.'-'.$i.'.'.SocialInbox::MIMES[$mime];
            Storage::disk(SocialInbox::DISK)->put($path, $data);
            $files[$i] = ['path' => $path, 'mime' => $mime] + $f;
        }
        $m->update(['attachments' => $files]);
    }
}
