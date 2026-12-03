<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** শিফটের মাঝে ড্রয়ারে ক্যাশ রাখা/তোলা (খুচরা আনা, ব্যাংকে জমা ইত্যাদি) */
class PosCashMovement extends Model
{
    protected $fillable = ['pos_session_id', 'type', 'amount', 'reason', 'user_id'];

    protected $casts = ['amount' => 'decimal:2'];

    public function session(): BelongsTo
    {
        return $this->belongsTo(PosSession::class, 'pos_session_id');
    }
}
