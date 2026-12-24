<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** হাজিরা মেশিন (মডিউল biometric) — সিরিয়াল নম্বর দিয়ে চেনা */
class AttendanceDevice extends Model
{
    protected $fillable = ['branch_id', 'name', 'serial_no', 'is_active', 'mode', 'host', 'port', 'comm_key', 'attlog_stamp', 'last_seen_at', 'last_ip', 'info', 'last_pull_at', 'last_error'];

    protected $casts = ['is_active' => 'boolean', 'last_seen_at' => 'datetime', 'last_pull_at' => 'datetime', 'port' => 'integer', 'comm_key' => 'encrypted'];

    protected $hidden = ['comm_key'];

    protected $attributes = ['is_active' => true, 'mode' => 'push', 'port' => 4370];

    public const MODES = ['push' => 'Machine sends (Cloud Server / ADMS)', 'pull' => 'Server reads the machine (public IP + port forward)'];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function punches(): HasMany
    {
        return $this->hasMany(AttendancePunch::class);
    }

    /** মেশিন কয়েক সেকেন্ড পরপর যোগাযোগ করে — ৫ মিনিটে না এলে Offline */
    public function isOnline(): bool
    {
        // push: মেশিন কয়েক সেকেন্ড পরপর আসে; pull: সার্ভার ৫ মিনিট পরপর পড়ে
        return $this->last_seen_at !== null && $this->last_seen_at->gt(now()->subMinutes($this->mode === 'pull' ? 12 : 5));
    }
}
