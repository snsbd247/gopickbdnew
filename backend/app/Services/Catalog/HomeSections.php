<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Services\Settings\SettingsRepository;
use Illuminate\Support\Collection;

/**
 * হোমপেজের ক্যাটাগরি সেকশন (মালিকের নির্দেশ, UI.md §২.ক): অ্যাডমিন → Settings → Homepage থেকে বাছাই।
 * সেটিং `home.sections` = JSON [{category_id, title_en, title_bn, enabled}], ক্রম অনুযায়ী।
 */
class HomeSections
{
    public const KEY = 'home.sections';
    public const PER_SECTION = 10; // কম্পিউটারে ৫ × ২ লাইন (মোবাইলে প্রথম ৬টা)

    public function __construct(private SettingsRepository $settings) {}

    /** @return array<int, array{category_id:int, title_en:?string, title_bn:?string, enabled:bool}> */
    public function config(): array
    {
        $raw = json_decode((string) $this->settings->get(self::KEY, '[]'), true);

        return collect(is_array($raw) ? $raw : [])
            ->filter(fn ($r) => is_array($r) && ! empty($r['category_id']))
            ->map(fn ($r) => [
                'category_id' => (int) $r['category_id'],
                'title_en' => ($r['title_en'] ?? '') ?: null,
                'title_bn' => ($r['title_bn'] ?? '') ?: null,
                'enabled' => (bool) ($r['enabled'] ?? true),
            ])->values()->all();
    }

    public function save(array $rows): void
    {
        $clean = collect($rows)->filter(fn ($r) => ! empty($r['category_id']))->map(fn ($r) => [
            'category_id' => (int) $r['category_id'],
            'title_en' => trim((string) ($r['title_en'] ?? '')) ?: null,
            'title_bn' => trim((string) ($r['title_bn'] ?? '')) ?: null,
            'enabled' => (bool) ($r['enabled'] ?? true),
        ])->values()->all();
        $this->settings->set(self::KEY, json_encode($clean, JSON_UNESCAPED_UNICODE));
    }

    /**
     * স্টোরফ্রন্টের জন্য: শিরোনাম (ভাষা অনুযায়ী), ক্যাটাগরি slug, ১০টা প্রোডাক্ট (আগে Featured, তারপর নতুন)।
     * প্রোডাক্ট নেই বা ক্যাটাগরি বন্ধ হলে সেকশন বাদ।
     *
     * @return Collection<int, array{id:int, title:string, slug:string, products:\Illuminate\Support\Collection}>
     */
    public function build(string $locale): Collection
    {
        $cfg = collect($this->config())->where('enabled', true);
        $cats = Category::active()->with('children:id,parent_id')->whereIn('id', $cfg->pluck('category_id'))->get()->keyBy('id');

        return $cfg->map(function ($c) use ($cats, $locale) {
            $cat = $cats->get($c['category_id']);
            if (! $cat) {
                return null;
            }
            $ids = array_merge([$cat->id], $cat->children->pluck('id')->all());
            $products = ProductQuery::base()->whereIn('products.category_id', $ids)
                ->orderByDesc('products.is_featured')->orderByDesc('products.created_at')->orderByDesc('products.id')
                ->limit(self::PER_SECTION)->get();
            if ($products->isEmpty()) {
                return null;
            }

            return [
                'id' => $cat->id,
                'title' => ($locale === 'bn' ? $c['title_bn'] : $c['title_en']) ?: $cat->getTranslation('name', $locale, false) ?: $cat->name,
                'slug' => $cat->slug,
                'products' => $products,
            ];
        })->filter()->values();
    }
}
