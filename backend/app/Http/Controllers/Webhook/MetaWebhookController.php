<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Services\Settings\SettingsRepository;
use App\Services\Social\SocialInbox;
use App\Support\Meta;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Facebook Page + Instagram-এর মেসেজ (মডিউল social_inbox)। GET = verify token, POST = X-Hub-Signature-256 যাচাই। */
class MetaWebhookController extends Controller
{
    public function __construct(private SettingsRepository $settings) {}

    public function verify(Request $request): Response
    {
        $token = (string) $this->settings->get('social.verify_token');
        if ($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function handle(Request $request, SocialInbox $inbox): Response
    {
        if (! Meta::signed($request, (string) $this->settings->get('social.app_secret'))) {
            return response('Invalid signature', 403);
        }
        // বন্ধ থাকলেও 200 — নইলে Meta webhook-টাই বন্ধ করে দেয়
        if (SocialInbox::on()) {
            $inbox->ingestMeta($request->json()->all());
        }

        return response('EVENT_RECEIVED', 200);
    }
}
