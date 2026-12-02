<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PageView extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['visitor_id', 'session_id', 'path', 'page_type', 'referrer_host', 'source', 'utm_campaign', 'device', 'locale', 'created_at', 'ip', 'referrer', 'browser', 'os'];

    protected $casts = ['created_at' => 'datetime'];
}
