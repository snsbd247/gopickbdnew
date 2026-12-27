<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** একটা SMS ক্যাম্পেইন (মডিউল sms_campaigns) */
class SmsCampaign extends Model
{
    public const DRAFT = 'draft';
    public const SENDING = 'sending'; // চালু: send_at হলে আর দিনের বেলায় যায়
    public const DONE = 'done';
    public const STOPPED = 'stopped';

    protected $fillable = ['name', 'message', 'filters', 'status', 'send_at', 'people', 'parts', 'finished_at', 'created_by'];

    protected $attributes = ['status' => self::DRAFT, 'people' => 0, 'parts' => 0];

    protected $casts = ['filters' => 'array', 'send_at' => 'datetime', 'finished_at' => 'datetime'];

    public function list(): HasMany
    {
        return $this->hasMany(SmsCampaignPerson::class);
    }

    /** @return array{0:string,1:string} */
    public function state(): array
    {
        return match ($this->status) {
            self::SENDING => $this->send_at?->isFuture() ? ['Scheduled', 'blue'] : ['Sending', 'amber'],
            self::DONE => ['Sent', 'green'],
            self::STOPPED => ['Stopped', 'red'],
            default => ['Draft', 'gray'],
        };
    }
}
