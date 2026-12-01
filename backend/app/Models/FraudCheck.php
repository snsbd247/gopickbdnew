<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** কাস্টমারের ডেলিভারি হিস্ট্রি (কুরিয়ার + নিজস্ব) — শুধু স্টাফ দেখে, কাস্টমার কখনো না */
class FraudCheck extends Model
{
    public const LEVELS = ['new' => 'New', 'safe' => 'Safe', 'caution' => 'Caution', 'risky' => 'Risky'];

    protected $fillable = [
        'phone', 'total_parcels', 'delivered', 'returned', 'success_ratio', 'breakdown', 'sources_ok',
        'risk_score', 'risk_level', 'checked_by', 'expires_at',
    ];

    protected $casts = [
        'breakdown' => 'array',
        'sources_ok' => 'array',
        'success_ratio' => 'decimal:2',
        'expires_at' => 'datetime',
    ];
}
