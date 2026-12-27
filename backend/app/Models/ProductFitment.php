<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** পার্টসটা কোন গাড়িতে লাগে (মডিউল garage) */
class ProductFitment extends Model
{
    protected $fillable = ['product_id', 'brand', 'model', 'year_from', 'year_to'];

    protected $casts = ['year_from' => 'integer', 'year_to' => 'integer'];
}
