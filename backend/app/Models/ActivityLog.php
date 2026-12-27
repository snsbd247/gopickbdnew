<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** কে কখন কী বদলাল বা মুছল — শুধু যোগ হয় (App\Services\Security\ActivityLogger) */
class ActivityLog extends Model
{
    public const UPDATED_AT = null;

    public const ACTIONS = ['created' => 'Added', 'updated' => 'Changed', 'deleted' => 'Deleted', 'restored' => 'Restored', 'login' => 'Signed in', 'security' => 'Security'];

    protected $fillable = ['user_id', 'user_name', 'action', 'area', 'subject_type', 'subject_id', 'subject', 'changes', 'ip'];

    protected $casts = ['changes' => 'array', 'created_at' => 'datetime'];
}
