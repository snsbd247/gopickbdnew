<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

class Banner extends Model
{
    use HasTranslations;

    public const POSITION_HERO = 'hero';
    public const POSITION_PROMO = 'promo';

    public array $translatable = ['kicker', 'title', 'subtitle', 'button_text', 'badge_text'];

    protected $fillable = [
        'position', 'kicker', 'title', 'subtitle', 'button_text', 'badge_text',
        'link', 'image', 'bg_color', 'sort', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderBy('sort');
    }
}
