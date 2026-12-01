<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PathaoLocation extends Model
{
    public $timestamps = false;

    protected $fillable = ['type', 'pathao_id', 'parent_pathao_id', 'name'];
}
