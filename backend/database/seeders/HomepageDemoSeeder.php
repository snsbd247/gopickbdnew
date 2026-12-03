<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Services\Catalog\HomeSections;
use Illuminate\Database\Seeder;

/**
 * হোমপেজের নতুন বিন্যাসের নমুনা (মালিক পরে অ্যাডমিন থেকে বদলাবেন):
 * - Popular Categories: ৬টা মূল + প্রতিটা মূলের সাব-ক্যাটাগরি পালাক্রমে, মোট ১৪টা
 * - ক্যাটাগরি সেকশন: কসমেটিক্স, বিছানার চাদর, নকশী কাঁথা, বাচ্চাদের ড্রেস, মেয়েদের ড্রেস
 * চালানো: php artisan db:seed --class=HomepageDemoSeeder --force
 */
class HomepageDemoSeeder extends Seeder
{
    public const SECTION_SLUGS = ['cosmetics', 'bed-sheets', 'nakshi-kantha', 'kids-dress', 'womens-dress'];

    /** কোন ক্যাটাগরিগুলো সেকশন হবে (ডেমো সিডার বদলায়) */
    public static array $sections = self::SECTION_SLUGS;

    public function run(): void
    {
        $mains = Category::active()->whereNull('parent_id')->orderBy('sort')->with(['children' => fn ($q) => $q->active()->orderBy('sort')])->get();

        $picked = $mains->pluck('id')->all();
        for ($round = 0; count($picked) < 14 && $round < 10; $round++) {
            foreach ($mains as $m) {
                if (count($picked) >= 14) {
                    break;
                }
                if ($child = $m->children->get($round)) {
                    $picked[] = $child->id;
                }
            }
        }
        Category::query()->update(['show_on_home' => false]);
        foreach ($picked as $i => $id) {
            Category::whereKey($id)->update(['show_on_home' => true, 'sort' => $i]);
        }

        app(HomeSections::class)->save(Category::whereIn('slug', static::$sections)->get()
            ->sortBy(fn ($c) => array_search($c->slug, static::$sections, true))
            ->map(fn ($c) => ['category_id' => $c->id, 'enabled' => true])->values()->all());

        $this->command?->info('Homepage: '.count($picked).' categories, '.count(static::$sections).' sections.');
    }
}
