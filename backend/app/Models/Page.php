<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

class Page extends Model
{
    use HasTranslations;

    public array $translatable = ['title', 'content'];

    protected $fillable = ['title', 'slug', 'content', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];
}
