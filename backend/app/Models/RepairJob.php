<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** মেরামতের জব কার্ড (মডিউল repairs, v1.45.0) */
class RepairJob extends Model
{
    public const READY = 'ready';
    public const DELIVERED = 'delivered';
    public const CANCELLED = 'cancelled';

    /** key => [নাম, রং, কাস্টমারকে যা দেখানো হয়] */
    public const STATES = [
        'received' => ['Received', 'gray', 'We have received your item'], 'diagnosing' => ['Diagnosing', 'blue', 'We are finding the problem'],
        'approval' => ['Waiting approval', 'amber', 'Waiting for your approval'], 'parts' => ['Waiting parts', 'amber', 'Waiting for parts'],
        'repairing' => ['Repairing', 'violet', 'Repair is going on'], self::READY => ['Ready', 'green', 'Ready — please collect it'],
        self::DELIVERED => ['Delivered', 'gray', 'Delivered'], self::CANCELLED => ['Cancelled', 'red', 'Cancelled'],
    ];

    public const CLOSED = [self::DELIVERED, self::CANCELLED];

    protected $fillable = ['job_no', 'token', 'customer_id', 'name', 'phone', 'address', 'device_type', 'brand', 'model', 'serial', 'product_serial_id', 'in_warranty', 'problem',
        'accessories', 'estimate', 'service_charge', 'technician_id', 'warehouse_id', 'promised_on', 'status', 'note', 'order_id', 'ready_at', 'closed_at', 'created_by'];

    protected $casts = ['in_warranty' => 'boolean', 'estimate' => 'float', 'service_charge' => 'float', 'promised_on' => 'date', 'ready_at' => 'datetime', 'closed_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScope('branch');
    }

    public function soldPiece(): BelongsTo
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id')->withoutGlobalScopes();
    }

    public function parts(): HasMany
    {
        return $this->hasMany(RepairPart::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RepairPayment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(RepairEvent::class)->orderByDesc('id');
    }

    // ---------- গাড়ির কার্ড (মডিউল garage) ----------

    public function card(): HasOne
    {
        return $this->hasOne(GarageCard::class);
    }

    public function works(): HasMany
    {
        return $this->hasMany(GarageWork::class)->orderBy('id');
    }

    public function garageParts(): HasMany
    {
        return $this->hasMany(GaragePart::class)->orderBy('id');
    }

    /** নতুনটা আগে */
    public function approvals(): HasMany
    {
        return $this->hasMany(GarageApproval::class)->orderByDesc('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(GaragePhoto::class)->orderBy('id');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->status, self::CLOSED, true);
    }

    public function late(): bool
    {
        return $this->isOpen() && $this->status !== self::READY && $this->promised_on && $this->promised_on->lt(today());
    }

    public function device(): string
    {
        return collect([$this->device_type, $this->brand, $this->model])->filter()->implode(' ');
    }

    public function partsTotal(): float
    {
        return round($this->parts->sum(fn (RepairPart $p) => $p->total()), 2);
    }

    public function advance(): float
    {
        return round((float) $this->payments->sum('amount'), 2);
    }

    public function publicUrl(): string
    {
        return url('/job/'.$this->token);
    }
}
