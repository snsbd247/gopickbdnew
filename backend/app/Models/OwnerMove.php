<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** মালিক বা অংশীদারের টাকা দেয়া আর তোলা (মডিউল loans) */
class OwnerMove extends Model
{
    public const KINDS = ['in' => ['Put in', 'green'], 'out' => ['Taken out', 'red']];

    protected $fillable = ['name', 'kind', 'amount', 'moved_on', 'account_id', 'note', 'created_by'];

    protected $casts = ['amount' => 'float', 'moved_on' => 'date'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
