<?php

namespace App\Filament\Support;

use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

/** পেজ থেকে সার্ভিস ডাকা: পার্মিশন দেখা, ভুলের বার্তা দেখিয়ে ফর্ম খোলা রাখা (নতুন মডিউলগুলোর সাধারণ পথ, v1.52.0) */
trait RunsService
{
    protected function go(string $area, string $ability, callable $fn, ?string $ok = null, bool $refresh = false): mixed
    {
        abort_unless(Permissions::can($area, $ability), 403);
        try {
            $r = $fn();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
            throw new Halt;
        }
        if ($refresh) {
            $this->record = $this->record->fresh();
        }
        $ok ? Notification::make()->title($ok)->success()->send() : null;

        return $r;
    }
}
