<?php

namespace App\Services\Social;

use App\Jobs\FetchSocialMedia;
use App\Jobs\FetchSocialProfile;
use App\Jobs\SendSocialMessage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\SocialConversation as Conv;
use App\Models\SocialMessage as Msg;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Modules;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Notifications\Actions\Action as NotifAction;
use Filament\Notifications\Notification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Social inbox (মডিউল `social_inbox`, plan.md §১৪.ট-১৩, v1.48.0): Messenger, Instagram DM, WhatsApp এক জায়গায়।
 *
 * - আসা: Meta-র webhook (`/api/webhooks/meta`, `/api/webhooks/whatsapp`; সই যাচাই controller-এ) → এখানে সেভ।
 *   ওয়েবহুক দ্রুত শেষ হয়; নাম আর ছবি আনা, পাঠানো — সব queue job।
 * - একই মেসেজ দুবার এলে (Meta আবার পাঠায়) `external_id` দিয়ে বাদ।
 * - উত্তর শুধু কাস্টমারের শেষ মেসেজের ২৪ ঘণ্টার মধ্যে (Meta-র নিয়ম); Human Agent অনুমোদন থাকলে Messenger/Instagram-এ ৭ দিন।
 * - Facebook Page বা ফোনের অ্যাপ থেকে দেয়া উত্তরও (echo) এখানে দেখা যায়।
 */
class SocialInbox
{
    public const MODULE = 'social_inbox';

    public const DISK = 'local';

    /** ছবি/ফাইল এত দিন পরে মুছে যায় (হোস্টিংয়ের জায়গা) */
    public const MEDIA_DAYS = 180;

    public const MAX_MEDIA_BYTES = 10 * 1024 * 1024;

    /** এগুলোই নামানো আর দেখানো হয় */
    public const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
        'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'video/mp4' => 'mp4', 'audio/x-m4a' => 'm4a', 'audio/aac' => 'aac', 'application/pdf' => 'pdf'];

    public function __construct(private SettingsRepository $settings, private MetaInboxClient $client) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && ! \App\Sync\Node::isLocal();
    }

    // ---------------------------------------------------------------- আসা

    /** object = page (Messenger) বা instagram */
    public function ingestMeta(array $payload): void
    {
        $channel = ['page' => Conv::MESSENGER, 'instagram' => Conv::INSTAGRAM][$payload['object'] ?? ''] ?? null;
        if (! $channel) {
            return;
        }
        $mine = (string) $this->settings->get($channel === Conv::MESSENGER ? 'social.page_id' : 'social.instagram_id');
        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            // অন্য Page/অ্যাকাউন্টের মেসেজ নয়
            if ($mine === '' || (string) ($entry['id'] ?? '') !== $mine) {
                continue;
            }
            foreach ((array) ($entry['messaging'] ?? []) as $e) {
                if (is_array($e)) {
                    $this->metaEvent($channel, $e);
                }
            }
        }
    }

    private function metaEvent(string $channel, array $e): void
    {
        $at = $this->time((float) ($e['timestamp'] ?? 0) / 1000);
        $m = $e['message'] ?? null;

        if (is_array($m)) {
            $mid = $this->mid($m['mid'] ?? null);
            if (! empty($m['is_deleted'])) {
                Msg::where('external_id', $mid)->first()?->update(['body' => 'This message was deleted by the customer.', 'attachments' => null]);

                return;
            }
            $echo = ! empty($m['is_echo']);
            $contact = (string) (($echo ? $e['recipient'] ?? [] : $e['sender'] ?? [])['id'] ?? '');
            $files = collect((array) ($m['attachments'] ?? []))->filter(fn ($a) => is_array($a))->take(10)
                ->map(fn ($a) => array_filter(['type' => mb_substr((string) ($a['type'] ?? 'file'), 0, 20),
                    'url' => $this->link($a['payload']['url'] ?? ($a['url'] ?? null)), 'title' => mb_substr((string) ($a['payload']['title'] ?? $a['title'] ?? ''), 0, 200)]))
                ->values()->all();
            $body = (string) ($m['text'] ?? '');
            if ($body === '' && ! $files) {
                $body = '(A message that can only be seen in the '.Conv::CHANNELS[$channel].' app)';
            }
            $echo ? $this->echoed($channel, $contact, $mid, $at, $body, $files) : $this->inbound($channel, $contact, null, $mid, $at, $body, $files);

            return;
        }
        if (isset($e['postback'])) { // মেনু / "Get started" বাটন
            $this->inbound($channel, (string) ($e['sender']['id'] ?? ''), null, $this->mid($e['postback']['mid'] ?? null), $at, (string) ($e['postback']['title'] ?? 'Button pressed'), []);

            return;
        }
        if (isset($e['delivery']['mids'])) {
            $this->status(array_map(fn ($m) => $this->mid($m), (array) $e['delivery']['mids']), 'delivered');
        }
        if (isset($e['read'])) {
            if ($mid = $e['read']['mid'] ?? null) {
                $this->status([$this->mid($mid)], 'read');
            } elseif ($wm = $e['read']['watermark'] ?? null) {
                $c = $this->find($channel, (string) ($e['sender']['id'] ?? ''));
                $c && $c->messages()->where('direction', Msg::OUT)->whereIn('status', ['sent', 'delivered'])->where('sent_at', '<=', $this->time((float) $wm / 1000))->update(['status' => 'read']);
            }
        }
    }

    /** WhatsApp webhook-এর একটা `change.value` */
    public function ingestWhatsApp(array $v): void
    {
        if ((string) ($v['metadata']['phone_number_id'] ?? '') !== (string) $this->settings->get('whatsapp.phone_number_id')) {
            return;
        }
        foreach ((array) ($v['messages'] ?? []) as $i => $m) {
            if (! is_array($m) || in_array($type = (string) ($m['type'] ?? ''), ['reaction', 'system'], true)) {
                continue;
            }
            $userId = (string) ($m['from_user_id'] ?? '');
            $from = (string) ($m['from'] ?? '') ?: $userId;
            $contact = collect((array) ($v['contacts'] ?? []))->first(fn ($c) => in_array($from, [$c['wa_id'] ?? null, $c['user_id'] ?? null], true)) ?? ($v['contacts'][$i] ?? []);
            $part = is_array($m[$type] ?? null) ? $m[$type] : [];
            $files = in_array($type, ['image', 'video', 'audio', 'voice', 'document', 'sticker'], true) && ! empty($part['id'])
                ? [array_filter(['type' => ['voice' => 'audio', 'document' => 'file', 'sticker' => 'image'][$type] ?? $type, 'media_id' => (string) $part['id'], 'title' => mb_substr((string) ($part['filename'] ?? ''), 0, 200)])] : [];
            $body = match ($type) {
                'text' => (string) ($part['body'] ?? ''),
                'button' => (string) ($part['text'] ?? ''),
                'interactive' => (string) ($part['button_reply']['title'] ?? $part['list_reply']['title'] ?? ''),
                'location' => trim('Location: '.($part['name'] ?? '').' '.($part['address'] ?? '')).' https://maps.google.com/?q='.((float) ($part['latitude'] ?? 0)).','.((float) ($part['longitude'] ?? 0)),
                'contacts' => 'Contact: '.collect($part)->map(fn ($c) => ($c['name']['formatted_name'] ?? '').' '.($c['phones'][0]['phone'] ?? ''))->implode(', '),
                default => (string) ($part['caption'] ?? ''),
            };
            if (trim($body) === '' && ! $files) {
                $body = '(A message that can only be seen in the WhatsApp app)';
            }
            $this->inbound(Conv::WHATSAPP, $from, $userId ?: null, $this->mid($m['id'] ?? null), $this->time((float) ($m['timestamp'] ?? 0)), $body, $files, $contact['profile']['name'] ?? null);
        }
        foreach ((array) ($v['statuses'] ?? []) as $s) {
            $st = (string) ($s['status'] ?? '');
            if (in_array($st, ['delivered', 'read', 'failed'], true)) {
                $this->status([$this->mid($s['id'] ?? null)], $st, $st === 'failed' ? mb_substr((string) ($s['errors'][0]['title'] ?? 'Not delivered'), 0, 250) : null);
            }
        }
    }

    private function inbound(string $channel, string $contact, ?string $alt, ?string $mid, Carbon $at, string $body, array $files, ?string $name = null): void
    {
        if ($contact === '' || strlen($contact) > 64 || ($mid && Msg::where('external_id', $mid)->exists())) {
            return;
        }
        $body = trim(mb_substr($body, 0, 5000));
        $first = false;
        $msg = DB::transaction(function () use ($channel, $contact, $alt, $mid, $at, $body, $files, $name, &$first) {
            $c = $this->find($channel, $contact, $alt) ?? Conv::firstOrCreate(['channel' => $channel, 'contact_id' => $contact], ['status' => Conv::OPEN, 'last_message_at' => $at]);
            $c = Conv::whereKey($c->id)->lockForUpdate()->first();
            $msg = Msg::createOrFirst(['external_id' => $mid ?? 'x:'.bin2hex(random_bytes(12))], [
                'conversation_id' => $c->id, 'direction' => Msg::IN, 'body' => $body, 'attachments' => $files ?: null, 'status' => 'received', 'sent_at' => $at,
            ]);
            if (! $msg->wasRecentlyCreated) {
                return null;
            }
            $first = $c->unread === 0;
            $c->fill(['unread' => $c->unread + 1, 'status' => Conv::OPEN, 'last_message' => $this->preview($body, $files),
                'last_message_at' => $c->last_message_at?->gt($at) ? $c->last_message_at : $at, 'last_inbound_at' => $c->last_inbound_at?->gt($at) ? $c->last_inbound_at : $at]);
            if ($name && ! $c->name) {
                $c->name = mb_substr($name, 0, 120);
            }
            if ($alt && ! $c->alt_id) {
                $c->alt_id = $alt;
            }
            // ফোন নম্বর দিয়ে কাস্টমার চেনা: WhatsApp-এর নিজের নম্বর, নইলে মেসেজে লেখা নম্বর
            if (! $c->phone && ($phone = $channel === Conv::WHATSAPP && Phone::normalize($contact) ? Phone::normalize($contact) : self::phoneIn($body))) {
                $this->setPhone($c, $phone);
            }
            $c->save();

            return $msg->setRelation('conversation', $c);
        });
        if (! $msg) {
            return;
        }
        $c = $msg->conversation;
        if ($channel === Conv::WHATSAPP && $c->customer_id) {
            Customer::whereKey($c->customer_id)->where('whatsapp_status', '!=', 'yes')->update(['whatsapp_status' => 'yes', 'whatsapp_checked_at' => now()]);
        }
        if (! $c->name && $channel !== Conv::WHATSAPP) {
            FetchSocialProfile::dispatch($c->id);
        }
        if (collect($files)->contains(fn ($f) => $this->downloadable($f))) {
            FetchSocialMedia::dispatch($msg->id);
        }
        if ($first) { // একই কাস্টমারের প্রতিটা লাইনে নয়, না-পড়া শুরু হলে একবার
            $this->tellStaff($c, 'New '.Conv::CHANNELS[$channel].' message', $c->title().': '.$c->last_message);
        }
    }

    /** Page/অ্যাপ থেকে দেয়া উত্তর, বা আমাদের নিজের পাঠানোটাই ফিরে আসা */
    private function echoed(string $channel, string $contact, ?string $mid, Carbon $at, string $body, array $files): void
    {
        if ($contact === '' || strlen($contact) > 64 || ! $mid || Msg::where('external_id', $mid)->exists()) {
            return;
        }
        $body = trim(mb_substr($body, 0, 5000));
        $c = $this->find($channel, $contact) ?? Conv::firstOrCreate(['channel' => $channel, 'contact_id' => $contact], ['status' => Conv::OPEN, 'last_message_at' => $at]);
        $own = $c->messages()->where('direction', Msg::OUT)->whereNull('external_id')->whereIn('status', ['sending', 'sent'])->where('created_at', '>=', now()->subMinutes(15))
            ->orderBy('id')->get()->first(fn (Msg $m) => trim((string) $m->body) === $body);
        if ($own) {
            $own->update(['external_id' => $mid, 'status' => 'sent']);

            return;
        }
        $msg = Msg::createOrFirst(['external_id' => $mid], ['conversation_id' => $c->id, 'direction' => Msg::OUT, 'body' => $body, 'attachments' => $files ?: null, 'status' => 'sent', 'sent_at' => $at]);
        if ($msg->wasRecentlyCreated) {
            $c->update(['unread' => 0, 'last_message' => $this->preview($body, $files), 'last_message_at' => $at]);
            if (collect($files)->contains(fn ($f) => $this->downloadable($f))) {
                FetchSocialMedia::dispatch($msg->id);
            }
            $c->name || $channel === Conv::WHATSAPP || FetchSocialProfile::dispatch($c->id);
        }
    }

    /** ডেলিভারি / পড়া / ব্যর্থ: পেছনে যায় না (read-এর পরে delivered এলে read-ই থাকে) */
    private function status(array $mids, string $status, ?string $error = null): void
    {
        $from = ['delivered' => ['sending', 'sent'], 'read' => ['sending', 'sent', 'delivered'], 'failed' => ['sending', 'sent']][$status];
        Msg::whereIn('external_id', array_filter($mids))->where('direction', Msg::OUT)->whereIn('status', $from)->update(['status' => $status] + ($error ? ['error' => $error] : []));
    }

    // ---------------------------------------------------------------- উত্তর

    /** open = ২৪ ঘণ্টার মধ্যে · human = ৭ দিনের মধ্যে (Human Agent) · closed = আর উত্তর দেয়া যায় না */
    public function window(Conv $c): string
    {
        $last = $c->last_inbound_at;

        return match (true) {
            ! $last => 'closed',
            $last->gt(now()->subHours(24)) => 'open',
            $c->channel !== Conv::WHATSAPP && (bool) $this->settings->get('social.human_agent') && $last->gt(now()->subDays(7)) => 'human',
            default => 'closed',
        };
    }

    public function reply(Conv $c, string $body, User $by, bool $note = false): void
    {
        $body = trim($body);
        if ($body === '') {
            throw new RuntimeException('Write a message.');
        }
        if ($note) {
            $c->messages()->create(['direction' => Msg::NOTE, 'body' => mb_substr($body, 0, 5000), 'status' => 'note', 'user_id' => $by->id, 'sent_at' => now()]);

            return;
        }
        if (! $this->client->ready($c->channel)) {
            throw new RuntimeException(Conv::CHANNELS[$c->channel].' is not connected. Set it in Settings → Payment & messaging.');
        }
        if ($this->window($c) === 'closed') {
            throw new RuntimeException('Too late to reply here: Meta allows replies only within 24 hours of the customer\'s last message.');
        }
        $ids = DB::transaction(function () use ($c, $body, $by) {
            $ids = [];
            foreach (self::split($c->channel, $body) as $part) {
                $ids[] = $c->messages()->create(['direction' => Msg::OUT, 'body' => $part, 'status' => 'queued', 'user_id' => $by->id, 'sent_at' => now()])->id;
            }
            $c->update(['unread' => 0, 'last_message' => $this->preview($body, []), 'last_message_at' => now(), 'assigned_to' => $c->assigned_to ?? $by->id]);

            return $ids;
        });
        // ক্রম ঠিক রাখতে সব ভাগ এক job-এ
        SendSocialMessage::dispatch($ids);
    }

    public function retry(Msg $m, User $by): void
    {
        if ($this->window($m->conversation) === 'closed') {
            throw new RuntimeException('Too late to reply here: Meta allows replies only within 24 hours of the customer\'s last message.');
        }
        if (Msg::whereKey($m->id)->where('direction', Msg::OUT)->where('status', 'failed')->update(['status' => 'queued', 'error' => null, 'external_id' => null, 'user_id' => $by->id])) {
            SendSocialMessage::dispatch([$m->id]);
        }
    }

    /** Instagram: ১০০০ বাইট, Messenger: ২০০০ অক্ষর, WhatsApp: ৪০৯৬ অক্ষর — লম্বা লেখা শব্দ না ভেঙে ভাগ হয় */
    public static function split(string $channel, string $text): array
    {
        $cut = fn (string $s) => match ($channel) {
            Conv::INSTAGRAM => mb_strcut($s, 0, 1000),
            Conv::WHATSAPP => mb_substr($s, 0, 4000),
            default => mb_substr($s, 0, 1900),
        };
        $out = [];
        $rest = trim($text);
        while ($rest !== '') {
            $part = $cut($rest);
            if ($part !== $rest && preg_match('/^(.+)\s\S*$/su', $part, $m)) {
                $part = $m[1];
            }
            $out[] = trim($part);
            $rest = trim(substr($rest, strlen($part)));
        }

        return $out;
    }

    // ---------------------------------------------------------------- কথোপকথন

    public function assign(Conv $c, ?int $userId, User $by): void
    {
        $user = $userId ? $this->staff()->firstWhere('id', $userId) : null;
        if ($userId && ! $user) {
            throw new RuntimeException('Staff not found.');
        }
        if ($c->assigned_to === $user?->id) {
            return;
        }
        $c->update(['assigned_to' => $user?->id]);
        $this->system($c, $user ? 'Assigned to '.$user->name : 'Unassigned', $by);
        if ($user && $user->id !== $by->id) {
            $this->notify(collect([$user]), $c, 'A conversation was assigned to you', $c->title().': '.$c->last_message);
        }
    }

    /** যাদের Social inbox দেখার অনুমতি আছে */
    public function staff(): \Illuminate\Support\Collection
    {
        return User::where('type', User::TYPE_ADMIN)->where('is_active', true)->orderBy('name')->get()->filter(fn (User $u) => Permissions::allows($u, 'social_inbox', 'view'))->values();
    }

    public function setStatus(Conv $c, string $status, User $by): void
    {
        if (! in_array($status, [Conv::OPEN, Conv::DONE], true) || $c->status === $status) {
            return;
        }
        $c->update(['status' => $status] + ($status === Conv::DONE ? ['unread' => 0] : []));
        $this->system($c, $status === Conv::DONE ? 'Marked as done' : 'Opened again', $by);
    }

    public function savePhone(Conv $c, ?string $raw): void
    {
        $phone = blank($raw) ? null : Phone::normalize($raw);
        if (filled($raw) && ! $phone) {
            throw new RuntimeException('Enter a valid mobile number.');
        }
        $this->setPhone($c, $phone);
        $c->save();
    }

    private function setPhone(Conv $c, ?string $phone): void
    {
        $customer = $phone ? Customer::where('phone', $phone)->first() : null;
        $c->fill(['phone' => $phone, 'customer_id' => $customer?->id]);
        if ($customer && ! $c->name) {
            $c->name = $customer->name;
        }
    }

    public static function phoneIn(string $text): ?string
    {
        $text = strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);

        return preg_match('/(?<!\d)(?:\+?88)?0[\s-]?1[\s-]?[3-9](?:[\s-]?\d){8}(?!\d)/', $text, $m) ? Phone::normalize($m[0]) : null;
    }

    /** inbox থেকে অর্ডার: নতুন অর্ডার পাতায় আগে থেকে বসানো তথ্য */
    public static function forOrder(int $id): ?Conv
    {
        return $id && static::on() && Permissions::can('social_inbox', 'view') ? Conv::find($id) : null;
    }

    public function orderMade(int $id, Order $o, ?User $by): void
    {
        if (! $c = Conv::find($id)) {
            return;
        }
        $c->update(['phone' => $o->phone, 'customer_id' => $o->customer_id, 'name' => $c->name ?: $o->name]);
        $this->system($c, 'Order '.$o->order_no.' created', $by);
    }

    public function delete(Conv $c): void
    {
        Storage::disk(self::DISK)->deleteDirectory('social/'.$c->id);
        $c->delete();
    }

    /** পুরনো ছবি/ফাইল মোছা (দৈনিক cron) */
    public function pruneMedia(): int
    {
        $n = 0;
        Msg::whereNotNull('attachments')->where('sent_at', '<', now()->subDays(self::MEDIA_DAYS))->where('attachments', 'like', '%"path"%')
            ->chunkById(200, function ($rows) use (&$n) {
                foreach ($rows as $m) {
                    foreach ($m->attachments as $a) {
                        isset($a['path']) && Storage::disk(self::DISK)->delete($a['path']) && $n++;
                    }
                    $m->update(['attachments' => array_map(fn ($a) => ['type' => $a['type'] ?? 'file', 'gone' => true] + array_intersect_key($a, ['title' => 1]), $m->attachments)]);
                }
            });

        return $n;
    }

    public static function unreadCount(): int
    {
        return Conv::where('status', Conv::OPEN)->where('unread', '>', 0)->count();
    }

    // ---------------------------------------------------------------- ভেতরের

    public function downloadable(array $f): bool
    {
        return in_array($f['type'] ?? '', ['image', 'audio', 'file'], true) && (! empty($f['media_id']) || \App\Support\Meta::isMediaHost($f['url'] ?? null));
    }

    private function find(string $channel, string $contact, ?string $alt = null): ?Conv
    {
        return Conv::where('channel', $channel)->where(fn ($q) => $q->where('contact_id', $contact)->when($alt, fn ($w) => $w->orWhere('contact_id', $alt)->orWhere('alt_id', $alt)))->orderBy('id')->first();
    }

    private function mid(mixed $id): ?string
    {
        $id = is_scalar($id) ? (string) $id : '';

        return $id === '' ? null : (strlen($id) > 255 ? 'h:'.hash('sha256', $id) : $id);
    }

    private function link(mixed $url): ?string
    {
        return is_string($url) && preg_match('#^https://#i', $url) && strlen($url) <= 2000 ? $url : null;
    }

    /** ভবিষ্যতের বা ফাঁকা সময় এলে এখন */
    private function time(float $sec): Carbon
    {
        return $sec > 1e9 && $sec <= time() + 60 ? Carbon::createFromTimestamp((int) $sec, config('app.timezone')) : now();
    }

    private function preview(string $body, array $files): string
    {
        return $body !== '' ? mb_substr(preg_replace('/\s+/u', ' ', $body), 0, 140) : ['image' => 'Photo', 'audio' => 'Voice message', 'video' => 'Video'][$files[0]['type'] ?? ''] ?? 'File';
    }

    private function system(Conv $c, string $text, ?User $by): void
    {
        $c->messages()->create(['direction' => Msg::SYSTEM, 'body' => $text, 'status' => 'note', 'user_id' => $by?->id, 'sent_at' => now()]);
    }

    private function tellStaff(Conv $c, string $title, string $body): void
    {
        $staff = $this->staff();
        $this->notify($c->assigned_to && $staff->contains('id', $c->assigned_to) ? $staff->where('id', $c->assigned_to) : $staff, $c, $title, $body);
    }

    private function notify($users, Conv $c, string $title, string $body): void
    {
        if ($users->isEmpty()) {
            return;
        }
        rescue(fn () => Notification::make()->title($title)->body(e(mb_substr($body, 0, 180)))->icon('heroicon-o-chat-bubble-left-right')->iconColor('info')
            ->actions([NotifAction::make('view')->label('Open')->url(\App\Filament\Pages\SocialInboxPage::getUrl(['c' => $c->id]))->markAsRead()])
            ->sendToDatabase($users), report: true);
    }
}
