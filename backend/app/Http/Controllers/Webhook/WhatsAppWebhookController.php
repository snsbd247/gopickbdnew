<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\NotificationLog;
use App\Services\Notification\NotificationService;
use App\Services\Notification\WhatsAppClient;
use App\Services\Settings\SettingsRepository;
use App\Services\Social\SocialInbox;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Meta WhatsApp webhook: মেসেজের ডেলিভারি স্ট্যাটাস, আর Social inbox চালু থাকলে কাস্টমারের মেসেজ।
 * GET = যাচাই (verify token), POST = স্ট্যাটাস (X-Hub-Signature-256 যাচাই)।
 */
class WhatsAppWebhookController extends Controller
{
    public function __construct(private SettingsRepository $settings) {}

    public function verify(Request $request): Response
    {
        $token = (string) $this->settings->get('whatsapp.verify_token');
        if ($token && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200);
        }

        return response('Forbidden', 403);
    }

    public function handle(Request $request, NotificationService $notifications): Response
    {
        // App secret ছাড়া কোনো স্ট্যাটাস নেয়া হয় না (জাল "failed" পাঠিয়ে SMS খরচ করানো ঠেকাতে)
        $secret = (string) $this->settings->get('whatsapp.app_secret');
        if ($secret === '') {
            return response('Webhook secret not configured', 403);
        }
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        if (! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            return response('Invalid signature', 403);
        }

        foreach ((array) $request->input('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                // Social inbox (v1.48.0): কাস্টমারের মেসেজ আর আমাদের উত্তরের অবস্থা
                if (SocialInbox::on() && is_array($change['value'] ?? null)) {
                    app(SocialInbox::class)->ingestWhatsApp($change['value']);
                }
                foreach ((array) ($change['value']['statuses'] ?? []) as $st) {
                    $log = NotificationLog::where('provider_message_id', $st['id'] ?? '')->where('channel', 'whatsapp')->first();
                    if (! $log) {
                        continue;
                    }
                    $status = $st['status'] ?? '';
                    $code = (int) ($st['errors'][0]['code'] ?? 0);

                    if (in_array($status, ['delivered', 'read'], true)) {
                        $log->update(['status' => $status]);
                        Customer::whereKey($log->customer_id)->update(['whatsapp_status' => 'yes', 'whatsapp_checked_at' => now()]);
                    } elseif ($status === 'failed') {
                        $log->update(['status' => 'failed', 'error' => $st['errors'][0]['title'] ?? 'failed']);
                        if (in_array($code, WhatsAppClient::NOT_ON_WHATSAPP_CODES, true)) {
                            Customer::whereKey($log->customer_id)->update(['whatsapp_status' => 'no', 'whatsapp_checked_at' => now()]);
                        }
                        $notifications->smsFallback($log);
                    }
                }
            }
        }

        return response('OK', 200);
    }
}
