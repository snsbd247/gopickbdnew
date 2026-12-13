<?php

namespace App\Models;

use App\Sync\Node;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** ক্লাউডে: শাখার কম্পিউটার (অফলাইন সিংক) — প্রতি শাখায় একটা */
class SyncDevice extends Model
{
    protected $fillable = ['name', 'branch_id', 'slot', 'is_active', 'created_by'];

    protected $hidden = ['token_hash', 'pair_code_hash'];

    protected $casts = [
        'is_active' => 'boolean', 'pair_expires_at' => 'datetime', 'paired_at' => 'datetime', 'last_seen_at' => 'datetime',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public static function freeSlot(): int
    {
        $used = self::pluck('slot')->map(fn ($s) => (int) $s)->all();
        for ($s = Node::CLOUD_SLOT + 1; $s < Node::STEP; $s++) {
            if (! in_array($s, $used, true)) {
                return $s;
            }
        }
        throw new \RuntimeException('No free device slot (max '.(Node::STEP - 2).' computers).');
    }

    /** নতুন জোড়া লাগানোর কোড (একবার দেখানো হয়, ৩০ মিনিট) */
    public function newPairCode(): string
    {
        $code = strtoupper(Str::random(4).'-'.Str::random(4));
        $code = strtr($code, ['0' => 'X', 'O' => 'Y', 'I' => 'Z', 'L' => 'W', '1' => 'Q']);
        $this->forceFill(['pair_code_hash' => hash('sha256', $code), 'pair_expires_at' => now()->addMinutes(30)])->save();

        return $code;
    }

    public static function byToken(?string $token): ?self
    {
        if (! $token || strlen($token) < 32) {
            return null;
        }

        return self::where('token_hash', hash('sha256', $token))->where('is_active', true)->whereNotNull('paired_at')->first();
    }

    public function online(): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes(3));
    }
}
