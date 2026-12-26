<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** এক সম্পদের এক মাসের অবচয় (একই মাস দুবার হয় না) */
class FixedAssetDepreciation extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['fixed_asset_id', 'month', 'amount'];

    protected $casts = ['month' => 'date', 'amount' => 'float'];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id')->withoutGlobalScope('branch');
    }
}
