<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** কাজের ইতিহাস: কে, কখন, কী বদলাল বা লিখল */
class StaffTaskEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['staff_task_id', 'user_id', 'type', 'from_status', 'to_status', 'body'];

    public function task(): BelongsTo
    {
        return $this->belongsTo(StaffTask::class, 'staff_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
