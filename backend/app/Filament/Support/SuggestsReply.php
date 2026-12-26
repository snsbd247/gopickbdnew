<?php

namespace App\Filament\Support;

use App\Services\Ai\AiClient;
use App\Services\Ai\Assistant;
use Filament\Notifications\Notification;
use RuntimeException;

/** "Suggest reply" বাটন (মডিউল ai_assistant, v1.48.0): শুধু লেখার ঘর ভরে, পাঠায় না। পাতায় public $reply আর canEdit() থাকে */
trait SuggestsReply
{
    /** @return array{0:string, 1:array<int, array{0:string, 1:string}>, 2:?string}|null [কোথায়, কথাবার্তা, ফোন] */
    abstract protected function suggestContext(): ?array;

    public function canSuggest(): bool
    {
        return $this->canEdit() && AiClient::ready();
    }

    public function suggest(): void
    {
        abort_unless($this->canSuggest(), 403);
        if (! $ctx = $this->suggestContext()) {
            return;
        }
        try {
            $this->reply = app(Assistant::class)->suggestReply($ctx[0], $ctx[1], $ctx[2], auth()->user());
            $this->resetErrorBag();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }
}
