<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** গাড়ি নেয়ার সময়ের ছবি (private storage; দেখা যায় শুধু লগইন করে) */
class GaragePhoto extends Model
{
    protected $fillable = ['repair_job_id', 'path', 'note', 'created_by'];
}
