<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক মাসে এক খরচের খাতের সীমা (মডিউল budgets) */
class Budget extends Model
{
    protected $fillable = ['month', 'account_id', 'amount', 'warned', 'created_by'];

    protected $casts = ['month' => 'date', 'amount' => 'float', 'warned' => 'integer'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
