<?php

namespace App\Jobs;

use App\Models\SocialConversation;
use App\Services\Social\MetaInboxClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Messenger/Instagram-এর কাস্টমারের নাম আনা */
class FetchSocialProfile implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $conversationId) {}

    public function handle(MetaInboxClient $client): void
    {
        $c = SocialConversation::find($this->conversationId);
        if ($c && ! $c->name && ($name = $client->profileName($c))) {
            SocialConversation::whereKey($c->id)->whereNull('name')->update(['name' => $name]);
        }
    }
}
