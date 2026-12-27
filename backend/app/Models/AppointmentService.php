<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** বুকিংয়ের সার্ভিস (যেমন "Car wash", ৪৫ মিনিট) */
class AppointmentService extends Model
{
    protected $fillable = ['name', 'description', 'minutes', 'price', 'is_online', 'is_active', 'sort'];

    protected $casts = ['minutes' => 'integer', 'price' => 'float', 'is_online' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];

    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }
}
