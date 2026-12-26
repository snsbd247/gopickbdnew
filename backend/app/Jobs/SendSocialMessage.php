<?php

namespace App\Jobs;

use App\Models\SocialMessage;
use App\Services\Social\MetaInboxClient;
use App\Services\Social\SocialInbox;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Social inbox-এর উত্তর Meta-তে পাঠানো। একটা মেসেজ একবারই যায়: queued → sending আগে লেখা হয়। */
class SendSocialMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param int[] $ids একই উত্তরের ভাগগুলো, ক্রমে */
    public function __construct(public array $ids) {}

    public function handle(MetaInboxClient $client, SocialInbox $inbox): void
    {
        $stop = null;
        foreach ($this->ids as $id) {
            if (! SocialMessage::whereKey($id)->where('status', 'queued')->update(['status' => 'sending'])) {
                continue;
            }
            $m = SocialMessage::with('conversation')->find($id);
            if (! $m?->conversation) {
                continue;
            }
            if (! SocialInbox::on()) {
                $stop = 'The Social inbox module is off.';
            }
            if ($stop) { // আগের ভাগ না গেলে পরেরটা পাঠিয়ে লাভ নেই
                $m->update(['status' => 'failed', 'error' => $stop]);

                continue;
            }
            try {
                $r = $client->send($m->conversation, (string) $m->body, $inbox->window($m->conversation) === 'human');
            } catch (Throwable $e) {
                report($e);
                $r = ['ok' => false, 'id' => null, 'error' => 'No answer from Meta. Check on the phone if it was sent before sending again.'];
            }
            if ($r['ok']) {
                // echo আগেই এসে আলাদা লাইন হয়ে গেলে সেটা বাদ
                SocialMessage::where('external_id', $r['id'])->whereKeyNot($m->id)->delete();
                SocialMessage::whereKey($m->id)->update(['external_id' => $r['id'], 'sent_at' => now()]);
                SocialMessage::whereKey($m->id)->where('status', 'sending')->update(['status' => 'sent']);
            } else {
                $stop = $r['error'];
                $m->update(['status' => 'failed', 'error' => mb_substr((string) $r['error'], 0, 250)]);
            }
        }
    }

    /** প্রক্রিয়া মাঝপথে থামলে "Sending…" হয়ে ঝুলে না থাকে */
    public function failed(?Throwable $e): void
    {
        SocialMessage::whereKey($this->ids)->whereIn('status', ['queued', 'sending'])->update(['status' => 'failed', 'error' => 'Sending stopped. Check on the phone if it was sent before sending again.']);
    }
}
