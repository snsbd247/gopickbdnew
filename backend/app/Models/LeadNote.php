<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** লিডের সাথে কথা, নোট আর ধাপ বদল */
class LeadNote extends Model
{
    protected $fillable = ['lead_id', 'kind', 'body', 'created_by'];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
