<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** বানানোয় খরচ হওয়া একটা কাঁচামাল */
class ProductionRunItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['qty' => 'float', 'unit_cost' => 'decimal:2', 'line_cost' => 'decimal:2'];
}
