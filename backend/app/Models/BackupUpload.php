<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** একটা ব্যাকআপ ফাইল Google Drive-এ যাওয়ার অবস্থা (App\Services\Backup\OffsiteBackup) */
class BackupUpload extends Model
{
    protected $fillable = ['kind', 'file', 'size', 'sent', 'status', 'session_url', 'drive_id', 'tries', 'error', 'done_at'];

    protected $hidden = ['session_url'];

    protected $casts = ['session_url' => 'encrypted', 'done_at' => 'datetime', 'size' => 'integer', 'sent' => 'integer', 'tries' => 'integer'];
}
