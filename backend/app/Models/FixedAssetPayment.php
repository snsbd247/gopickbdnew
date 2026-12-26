<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** বাকিতে কেনা সম্পদের দাম সাপ্লায়ারকে দেয়া */
class FixedAssetPayment extends Model
{
    protected $fillable = ['fixed_asset_id', 'paid_on', 'amount', 'account_id', 'reference', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'float'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id')->withoutGlobalScope('branch');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
