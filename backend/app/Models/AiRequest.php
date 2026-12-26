<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** AI assistant-এর প্রতিটা API কলের হিসাব (লেখা/উত্তর রাখা হয় না, শুধু পরিমাণ আর আনুমানিক খরচ) */
class AiRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['cost_usd' => 'float'];
}
