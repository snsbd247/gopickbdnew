<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** মেরামতে লাগা পার্টস — যোগ করলেই স্টক কমে (StockMovement type "repair") */
class RepairPart extends Model
{
    protected $fillable = ['repair_job_id', 'product_id', 'product_variant_id', 'name', 'qty', 'unit', 'unit_price', 'unit_cost', 'created_by'];

    protected $casts = ['qty' => 'float', 'unit_price' => 'float', 'unit_cost' => 'float'];

    public function total(): float
    {
        return round($this->qty * $this->unit_price, 2);
    }
}
