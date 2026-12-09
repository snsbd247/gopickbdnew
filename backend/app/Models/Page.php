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

    /** slug দেখে পেজের ভূমিকা — ফুটারের Return/Contact লিংকের জন্য (slug কোডে বাঁধা নয়) */
    public const ROLES = ['return' => '/return|refund|exchange/', 'contact' => '/contact/', 'privacy' => '/privacy/', 'terms' => '/terms|condition/', 'about' => '/about/'];

    public static function roleOf(string $slug): ?string
    {
        foreach (self::ROLES as $role => $re) {
            if (preg_match($re, $slug)) {
                return $role;
            }
        }

        return null;
    }

    /** বর্তমান ভাষার লেখা; খালি হলে অন্য ভাষার লেখা */
    public function localized(string $field): string
    {
        $value = (string) $this->getTranslation($field, app()->getLocale(), false);
        if (trim(strip_tags($value)) !== '') {
            return $value;
        }
        foreach ($this->getTranslatedLocales($field) as $locale) {
            $other = (string) $this->getTranslation($field, $locale, false);
            if (trim(strip_tags($other)) !== '') {
                return $other;
            }
        }

        return $value;
    }

    /** ফুটারের লিংক: সব চালু পেজ, অ্যাডমিনের নামে */
    public static function footerLinks(): array
    {
        return rescue(fn () => static::where('is_active', true)->orderBy('id')->get()
            ->map(fn (self $p) => ['slug' => $p->slug, 'title' => $p->localized('title'), 'role' => self::roleOf($p->slug)])
            ->all(), [], false);
    }
}
