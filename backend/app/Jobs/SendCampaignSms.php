<?php

namespace App\Jobs;

use App\Models\Customer;
use App\Models\NotificationLog;
use App\Models\SmsCampaign;
use App\Models\SmsCampaignPerson;
use App\Models\SmsOptOut;
use App\Services\Campaigns\Campaigns;
use App\Services\Sms\SmsManager;
use App\Support\StaffBell;
use App\Sync\Node;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** ক্যাম্পেইনের একজনকে একটা SMS (`low` queue) */
class SendCampaignSms implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // দুবার পাঠানোর চেয়ে একবার বাদ যাওয়া ভালো

    public function __construct(public int $personId) {}

    public function handle(SmsManager $sms, Campaigns $campaigns): void
    {
        $p = SmsCampaignPerson::with('campaign', 'customer')->find($this->personId);
        if (! $p || $p->status !== 'queued' || Node::isLocal()) {
            return;
        }
        $c = $p->campaign;
        if ($c->status !== SmsCampaign::SENDING || $p->customer?->is_blocked || SmsOptOut::where('phone', $p->phone)->exists()) {
            $p->update(['status' => 'skipped']);

            return;
        }
        if (! $campaigns->inHours()) {
            $p->update(['status' => 'pending', 'sent_at' => null]); // কাল সকালে

            return;
        }
        $text = $campaigns->render($c->message, $p->customer?->name, $p->code);
        $r = $sms->deliver($p->phone, $text);
        $p->update(['status' => $r['ok'] ? 'sent' : 'failed', 'sent_at' => now()]);
        NotificationLog::create(['customer_id' => $p->customer_id, 'phone' => $p->phone, 'channel' => 'sms', 'provider' => $r['provider'], 'template_key' => 'campaign',
            'message' => $text, 'status' => $r['ok'] ? 'sent' : 'failed', 'provider_message_id' => $r['id'], 'error' => $r['error']]);
        if (! $r['ok']) {
            $last = $c->list()->whereIn('status', ['sent', 'failed'])->orderByDesc('sent_at')->orderByDesc('id')->limit(Campaigns::FAIL_STOP)->pluck('status');
            if ($last->count() === Campaigns::FAIL_STOP && ! $last->contains('sent')) {
                $campaigns->stop($c);
                StaffBell::ring('sms_campaigns', 'SMS campaign stopped', $c->name.': the last '.Campaigns::FAIL_STOP.' SMS did not go. Check the SMS balance and settings. '.($r['error'] ?? ''),
                    \App\Filament\Resources\SmsCampaignResource::getUrl('view', ['record' => $c]), 'heroicon-o-exclamation-triangle', 'danger');
            }
        }
    }
}
