<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    protected $fillable = ['name', 'bin', 'contact_person', 'phone', 'email', 'address', 'notes', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function purchaseReturns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    /** মোট বাকি (রিসিভড পারচেজের total − paid) */
    public function due(): float
    {
        return (float) $this->purchases()->where('status', Purchase::RECEIVED)
            ->selectRaw('coalesce(sum('.Purchase::DUE_SQL.'), 0) as d')->value('d');
    }
}
