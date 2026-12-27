<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

/** গাড়ির জব কার্ড = গাড়ি যুক্ত RepairJob। আলাদা ক্লাস শুধু অনুমতি আর তালিকা আলাদা রাখতে; টেবিল আর নিয়ম একই। */
class GarageJob extends RepairJob
{
    protected $table = 'repair_jobs';

    protected static function booted(): void
    {
        static::addGlobalScope('vehicle', fn (Builder $q) => $q->whereHas('card'));
    }

    public function getForeignKey(): string
    {
        return 'repair_job_id';
    }

    public function getMorphClass(): string
    {
        return RepairJob::class;
    }
}
