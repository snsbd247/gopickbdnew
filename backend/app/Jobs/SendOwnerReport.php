<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\Notification\WhatsAppClient;
use App\Services\Settings\SettingsRepository;
use App\Services\Sms\SmsManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** মালিকের দৈনিক রিপোর্ট পাঠানো (queue — বাইরের API): WhatsApp টেমপ্লেট (থাকলে) → না গেলে SMS; ইমেইল আলাদা */
class SendOwnerReport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @param  array<int, string>  $phones */
    public function __construct(public string $text, public array $phones, public ?string $email = null, public ?string $waTemplate = null) {}

    public function handle(SmsManager $sms, WhatsAppClient $wa, SettingsRepository $settings): void
    {
        foreach ($this->phones as $phone) {
            if ($this->waTemplate && $wa->enabled()) {
                // WhatsApp টেমপ্লেটের প্যারামিটারে নতুন লাইন চলে না
                $r = $wa->sendTemplate($phone, $this->waTemplate, (string) $settings->get('whatsapp.language.en', 'en'), [str_replace("\n", ' | ', $this->text)]);
                $this->log($phone, 'whatsapp', 'meta', $r['ok'], $r['id'], $r['error']);
                if ($r['ok']) {
                    continue;
                }
            }
            $r = $sms->deliver($phone, $this->text);
            $this->log($phone, 'sms', $r['provider'], $r['ok'], $r['id'], $r['error']);
        }
        if ($this->email) {
            try {
                Mail::raw($this->text, fn ($m) => $m->to($this->email)->subject(strtok($this->text, "\n")));
                $this->log($this->email, 'email', 'mail', true, null, null);
            } catch (Throwable $e) {
                $this->log($this->email, 'email', 'mail', false, null, $e->getMessage());
            }
        }
    }

    private function log(string $to, string $channel, string $provider, bool $ok, ?string $id, ?string $error): void
    {
        NotificationLog::create([
            'phone' => mb_substr($to, 0, 15), 'channel' => $channel, 'provider' => $provider, 'template_key' => 'owner_report',
            'message' => $this->text, 'status' => $ok ? 'sent' : 'failed', 'provider_message_id' => $id, 'error' => $error,
        ]);
    }
}
