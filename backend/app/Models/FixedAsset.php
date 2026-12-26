<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** স্থায়ী সম্পদ (মডিউল fixed_assets, v1.46.0) — টাকার অঙ্ক বদলায় শুধু {@see \App\Services\Accounting\FixedAssets} */
class FixedAsset extends Model
{
    use BelongsToBranch;

    public const ACTIVE = 'active';
    public const SOLD = 'sold';
    public const WRITTEN_OFF = 'written_off';

    public const STATES = [self::ACTIVE => ['In use', 'green'], self::SOLD => ['Sold', 'blue'], self::WRITTEN_OFF => ['Written off', 'gray']];

    /** মূল দাম কোথা থেকে */
    public const MONEY = 'money';
    public const SUPPLIER = 'supplier';
    public const OPENING = 'opening';

    public const BOUGHT = [
        self::MONEY => 'Paid from cash, bKash or bank', self::SUPPLIER => 'On credit from a supplier', self::OPENING => 'We already had it (before using this system)',
    ];

    public const CATEGORIES = [
        'furniture' => 'Furniture & fittings', 'computer' => 'Computer & IT', 'electronics' => 'Electronics & AC', 'vehicle' => 'Vehicle',
        'machinery' => 'Machinery & tools', 'office' => 'Office equipment', 'building' => 'Building & decoration', 'land' => 'Land', 'other' => 'Other',
    ];

    protected $fillable = [
        'asset_no', 'name', 'category', 'serial', 'branch_id', 'employee_id', 'purchase_date', 'book_date', 'cost', 'salvage', 'life_years', 'opening_depreciation',
        'accumulated', 'bought_with', 'account_id', 'supplier_id', 'supplier_paid', 'status', 'disposed_on', 'disposal_amount', 'note', 'created_by',
    ];

    protected $casts = [
        'purchase_date' => 'date', 'book_date' => 'date', 'disposed_on' => 'date', 'cost' => 'float', 'salvage' => 'float', 'life_years' => 'float',
        'opening_depreciation' => 'float', 'accumulated' => 'float', 'supplier_paid' => 'float', 'disposal_amount' => 'float',
    ];

    protected $attributes = ['status' => self::ACTIVE, 'salvage' => 0, 'life_years' => 0, 'opening_depreciation' => 0, 'accumulated' => 0, 'supplier_paid' => 0];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withoutGlobalScope('branch');
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function depreciations(): HasMany
    {
        return $this->hasMany(FixedAssetDepreciation::class)->orderBy('month');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FixedAssetPayment::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** খাতায় এখনকার দাম */
    public function bookValue(): float
    {
        return round($this->cost - $this->accumulated, 2);
    }

    /** সাপ্লায়ারের বাকি */
    public function due(): float
    {
        return $this->bought_with === self::SUPPLIER ? round($this->cost - $this->supplier_paid, 2) : 0.0;
    }
}
