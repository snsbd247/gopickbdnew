<?php

namespace App\Http\Controllers;

use App\Models\SmsCampaignPerson;
use App\Models\SmsOptOut;
use App\Services\Campaigns\Campaigns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** "অফারের SMS চাই না" (/stop/{code}) — GET শুধু দেখায়, বন্ধ হয় বাটনে (লিংক প্রিভিউ যেন নিজে বন্ধ না করে) */
class SmsStopController extends Controller
{
    private function phone(string $code): string
    {
        // মডিউল পরে বন্ধ হলেও পুরনো লিংক কাজ করে
        return SmsCampaignPerson::where('code', $code)->value('phone') ?? abort(404);
    }

    public function show(string $code): Response
    {
        $phone = $this->phone($code);

        return response()->view('sms-stop', ['done' => SmsOptOut::where('phone', $phone)->exists(), 'phone' => substr($phone, 0, 3).'•••••'.substr($phone, -3)])->header('Cache-Control', 'no-store, private');
    }

    public function stop(string $code): RedirectResponse
    {
        Campaigns::optOut($this->phone($code));

        return redirect('/stop/'.$code);
    }
}
