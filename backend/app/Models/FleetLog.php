<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** গাড়ির এক দিনের হিসাব; টাকা থাকে Expense-এ, তাই দুই জায়গায় আলাদা অঙ্ক হয় না */
class FleetLog extends Model
{
    /** ধরন => [নাম, খরচের ক্যাটাগরি (null = শুধু কিলোমিটার)] */
    public const KINDS = ['fuel' => ['Fuel', 'Vehicle fuel'], 'repair' => ['Repair and parts', 'Vehicle repair'], 'paper' => ['Papers and tax', 'Vehicle papers'], 'toll' => ['Toll and parking', 'Vehicle other cost'], 'other' => ['Other cost', 'Vehicle other cost'], 'km' => ['Only the kilometres', null]];

    protected $fillable = ['fleet_vehicle_id', 'kind', 'logged_on', 'km', 'litres', 'expense_id', 'note', 'created_by'];

    protected $casts = ['logged_on' => 'date', 'km' => 'integer', 'litres' => 'float'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class)->withoutGlobalScope('branch');
    }
}
