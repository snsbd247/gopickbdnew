<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeaveType extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'days_per_year', 'is_paid', 'is_active'];

    protected $casts = ['is_paid' => 'boolean', 'is_active' => 'boolean'];

    protected $attributes = ['is_paid' => true, 'is_active' => true, 'days_per_year' => 0];
}
