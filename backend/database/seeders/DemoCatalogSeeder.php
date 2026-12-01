<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * ডেমো ক্যাটালগ — মালিকের রেফারেন্স ডিজাইনের ছবি দিয়ে।
 * শুধু লোকাল/ডেমোর জন্য। লাইভে আসল প্রোডাক্ট অ্যাডমিন থেকে যোগ হবে।
 * চালানো: php artisan db:seed --class=DemoCatalogSeeder
 */
class DemoCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $img = fn (string $file, string $dir) => $this->copyImage($file, $dir);

        $cats = [];
        foreach ([
            ['cosmetics', 'Cosmetics', 'কসমেটিক্স', 'cat1.jpg', '#FCE6EE'],
            ['bed-sheets', 'Bed Sheets', 'বিছানার চাদর', 'cat2.jpg', '#E3F1EE'],
            ['nakshi-kantha', 'Nakshi Kantha', 'নকশী কাঁথা', 'cat3.jpg', '#FDEEDD'],
            ['kids-dress', 'Kids Dress', 'বাচ্চাদের ড্রেস', 'cat4.jpg', '#FCE6EE'],
            ['womens-dress', "Women's Dress", 'মেয়েদের ড্রেস', 'cat5.jpg', '#F1E7F6'],
        ] as $i => [$slug, $en, $bn, $file, $color]) {
            $cats[$slug] = Category::updateOrCreate(['slug' => $slug], [
                'name' => ['en' => $en, 'bn' => $bn],
                'image' => $img($file, 'categories'),
                'tile_color' => $color,
                'sort' => $i,
                'is_active' => true,
                'show_on_home' => true,
            ]);
        }

        $products = [
            // [slug, category, en, bn, price, sale, image, featured, variants?]
            ['premium-cotton-bed-sheet-double', 'bed-sheets', 'Premium Cotton Bed Sheet (Double Size)', 'প্রিমিয়াম কটন বিছানার চাদর (ডাবল সাইজ)', 1600, 1280, ['p1.jpg', 'hero.jpg'], true, true],
            ['modern-design-bed-sheet-double', 'bed-sheets', 'Modern Design Bed Sheet (Double Size)', 'মডার্ন ডিজাইনের বিছানার চাদর (ডাবল সাইজ)', 1600, 1360, ['p2.jpg'], true, false],
            ['premium-cotton-bed-sheet-red', 'bed-sheets', 'Premium Cotton Bed Sheet – Red (Double Size)', 'প্রিমিয়াম কটন বিছানার চাদর – লাল (ডাবল সাইজ)', 1600, 1200, ['p3.jpg'], true, false],
            ['printed-bed-sheet-double', 'bed-sheets', 'Attractive Printed Bed Sheet (Double Size)', 'আকর্ষণীয় প্রিন্টেড বিছানার চাদর (ডাবল সাইজ)', 1600, 1310, ['p4.jpg'], true, false],
            ['womens-embroidered-kameez', 'womens-dress', "Women's Embroidered Kameez", 'মেয়েদের এমব্রয়ডারি কামিজ', 2450, null, ['n1.jpg'], false, false],
            ['girls-party-frock', 'kids-dress', 'Girls Party Frock', 'মেয়েদের পার্টি ফ্রক', 1350, 1150, ['n2.jpg', 'cat4.jpg'], false, false],
            ['womens-printed-three-piece', 'womens-dress', "Women's Printed Three-Piece", 'মেয়েদের প্রিন্টেড থ্রি-পিস', 2200, 1890, ['n3.jpg'], false, false],
            ['boys-cotton-panjabi', 'kids-dress', 'Boys Cotton Panjabi', 'ছেলেদের কটন পাঞ্জাবি', 990, null, ['n4.jpg'], false, false],
            ['hand-stitched-nakshi-kantha', 'nakshi-kantha', 'Hand-stitched Nakshi Kantha', 'হাতে সেলাই করা নকশী কাঁথা', 3500, 3150, ['n5.jpg', 'promo1.jpg', 'cat3.jpg'], false, false],
            ['face-care-combo', 'cosmetics', 'Face Care Combo', 'ফেস কেয়ার কম্বো', 1800, 1260, ['promo2.jpg', 'cat1.jpg'], false, false],
        ];

        foreach ($products as $i => [$slug, $cat, $en, $bn, $price, $sale, $images, $featured, $variants]) {
            $p = Product::withTrashed()->updateOrCreate(['slug' => $slug], [
                'category_id' => $cats[$cat]->id,
                'name' => ['en' => $en, 'bn' => $bn],
                'sku' => 'NR-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT),
                'short_description' => [
                    'en' => 'Premium quality, carefully selected for you. Cash on delivery all over Bangladesh.',
                    'bn' => 'প্রিমিয়াম মানের, যত্ন করে বাছাই করা। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।',
                ],
                'description' => [
                    'en' => '<ul><li>100% quality checked</li><li>Colour stays bright after wash</li><li>Easy return &amp; exchange</li></ul>',
                    'bn' => '<ul><li>১০০% মান যাচাই করা</li><li>ধোয়ার পরও রং উজ্জ্বল থাকে</li><li>সহজ রিটার্ন ও এক্সচেঞ্জ</li></ul>',
                ],
                'price' => $price,
                'sale_price' => $sale,
                'stock' => 25,
                'has_variants' => $variants,
                'is_featured' => $featured,
                'status' => Product::STATUS_ACTIVE,
                'sort' => $i,
                'deleted_at' => null,
            ]);

            $p->images()->delete();
            foreach ($images as $k => $file) {
                $p->images()->create(['path' => $img($file, 'products'), 'alt' => $en, 'sort' => $k]);
            }

            if ($variants) {
                $p->variants()->delete();
                $vi = 0;
                foreach (['Single' => 1180, 'Double' => null, 'King' => 1480] as $k => $vp) {
                    $p->variants()->create([
                        'options' => ['size' => $k],
                        'price' => $vp === null ? null : $vp + 300,
                        'sale_price' => $vp,
                        'stock' => 10,
                        'sort' => $vi++,
                    ]);
                }
            }
        }

        Banner::query()->delete();
        Banner::create([
            'position' => Banner::POSITION_HERO, 'sort' => 0, 'is_active' => true,
            'kicker' => ['en' => 'Beautify your home', 'bn' => 'ঘরের সৌন্দর্য বাড়ুক'],
            'title' => ['en' => "NokshiRong\nBed Sheets", 'bn' => "নকশীরঙের\nবিছানার চাদর"],
            'subtitle' => ['en' => "Modern design, premium fabric\nand the comfort of a good sleep", 'bn' => "আধুনিক ডিজাইন, প্রিমিয়াম কাপড়\nআর আরামদায়ক ঘুমের নিশ্চয়তা"],
            'button_text' => ['en' => 'Shop Now', 'bn' => 'এখনই কিনুন'],
            'link' => '/category/bed-sheets',
            'image' => $img('hero.jpg', 'banners'),
        ]);
        Banner::create([
            'position' => Banner::POSITION_HERO, 'sort' => 1, 'is_active' => true,
            'kicker' => ['en' => 'Hand-stitched heritage', 'bn' => 'হাতের সেলাইয়ের ঐতিহ্য'],
            'title' => ['en' => "Authentic\nNakshi Kantha", 'bn' => "খাঁটি\nনকশী কাঁথা"],
            'subtitle' => ['en' => "Stitched by rural artisans,\nmade to last for generations", 'bn' => "গ্রামের কারিগরদের হাতে সেলাই,\nপ্রজন্মের পর প্রজন্ম টিকে থাকে"],
            'button_text' => ['en' => 'View Collection', 'bn' => 'কালেকশন দেখুন'],
            'link' => '/category/nakshi-kantha',
            'image' => $img('promo1.jpg', 'banners'),
        ]);
        Banner::create([
            'position' => Banner::POSITION_PROMO, 'sort' => 0, 'is_active' => true, 'bg_color' => '#FCEBEA',
            'kicker' => ['en' => 'Hand-stitched', 'bn' => 'হাতের সেলাইয়ে'],
            'title' => ['en' => "Nakshi Kantha\nUnique Collection", 'bn' => "নকশি কাঁথার\nঅনন্য সংগ্রহ"],
            'button_text' => ['en' => 'View Collection', 'bn' => 'কালেকশন দেখুন'],
            'link' => '/category/nakshi-kantha',
            'image' => $img('promo1.jpg', 'banners'),
        ]);
        Banner::create([
            'position' => Banner::POSITION_PROMO, 'sort' => 1, 'is_active' => true, 'bg_color' => '#FCE7EC',
            'kicker' => ['en' => 'For your skin', 'bn' => 'ত্বকের যত্নে'],
            'title' => ['en' => 'Trusted Cosmetics', 'bn' => 'বিশ্বস্ত কসমেটিক্স'],
            'button_text' => ['en' => 'Shop Now', 'bn' => 'এখনই কিনুন'],
            'badge_text' => ['en' => "Special\n30% OFF", 'bn' => "বিশেষ ছাড়\n৩০%"],
            'link' => '/category/cosmetics',
            'image' => $img('promo2.jpg', 'banners'),
        ]);

        Review::query()->delete();
        $byslug = fn ($s) => Product::where('slug', $s)->value('id');
        foreach ([
            ['Sabiha Akter', 'a1.jpg', 'premium-cotton-bed-sheet-double', 'The bed sheet fabric is really good and the design looks exactly like the picture. Delivery was quick too.'],
            ['Rezwana Islam', 'a2.jpg', 'hand-stitched-nakshi-kantha', 'The nakshi kantha is amazing! Beautiful stitching and excellent finishing.'],
            ['Nusrat Jahan', 'a3.jpg', 'girls-party-frock', 'My daughter\'s dress is lovely — soft and comfortable fabric. Very satisfied.'],
        ] as [$name, $avatar, $slug, $text]) {
            Review::create([
                'product_id' => $byslug($slug), 'name' => $name, 'avatar' => $img($avatar, 'reviews'),
                'rating' => 5, 'comment' => $text, 'status' => Review::STATUS_APPROVED, 'show_on_home' => true,
            ]);
        }

        $this->demoDeliveryZones();
        $this->demoLandingPage($img);

        foreach ([
            ['about-us', 'About Us', 'আমাদের সম্পর্কে'],
            ['contact', 'Contact', 'যোগাযোগ'],
            ['return-policy', 'Return & Exchange Policy', 'রিটার্ন ও এক্সচেঞ্জ নীতি'],
            ['privacy-policy', 'Privacy Policy', 'গোপনীয়তা নীতি'],
            ['terms', 'Terms & Conditions', 'শর্তাবলী'],
        ] as [$slug, $en, $bn]) {
            Page::updateOrCreate(['slug' => $slug], [
                'title' => ['en' => $en, 'bn' => $bn],
                'content' => ['en' => '<p>Content coming soon.</p>', 'bn' => '<p>শীঘ্রই আসছে।</p>'],
                'is_active' => true,
            ]);
        }
    }

    /** লোকাল ডেমোর জন্য নমুনা চার্জ (লাইভে মালিক নিজে দেবেন) */
    private function demoDeliveryZones(): void
    {
        foreach ([\App\Models\DeliveryZone::INSIDE_DHAKA => 70, \App\Models\DeliveryZone::OUTSIDE_DHAKA => 130] as $type => $charge) {
            \App\Models\DeliveryZone::where('area_type', $type)->update(['charge' => $charge, 'free_above' => 3000, 'is_active' => true]);
        }
        \App\Models\Coupon::updateOrCreate(['code' => 'WELCOME10'], ['type' => 'percent', 'value' => 10, 'max_discount' => 300, 'min_order' => 1000, 'is_active' => true]);
    }

    /** নকশী কাঁথার বাংলা ল্যান্ডিং পেজ (ডেমো) */
    private function demoLandingPage(callable $img): void
    {
        $product = Product::where('slug', 'hand-stitched-nakshi-kantha')->firstOrFail();

        \App\Models\LandingPage::updateOrCreate(['slug' => 'nokshi-katha-offer'], [
            'product_id' => $product->id,
            'title' => 'Nakshi kantha winter offer',
            'locale' => 'bn',
            'status' => \App\Models\LandingPage::PUBLISHED,
            'theme' => ['primary' => '#8F2252', 'accent' => '#C50F52'],
            'countdown_ends_at' => now()->addDays(3),
            'packages' => [
                ['label' => '১টি নকশী কাঁথা', 'note' => 'সিঙ্গেল', 'qty' => 1, 'price' => 2950, 'free_delivery' => false],
                ['label' => '২টি নকশী কাঁথা (কম্বো)', 'note' => 'ফ্রি ডেলিভারি · সবচেয়ে জনপ্রিয়', 'qty' => 2, 'price' => 5600, 'free_delivery' => true],
            ],
            'seo_title' => 'হাতে সেলাই করা খাঁটি নকশী কাঁথা — বিশেষ অফার',
            'seo_description' => 'গ্রামের কারিগরদের হাতে সেলাই করা খাঁটি নকশী কাঁথা। ক্যাশ অন ডেলিভারিতে সারা দেশে।',
            'sections' => [
                ['type' => 'hero', 'data' => [
                    'badge' => 'সীমিত সময়ের অফার', 'kicker' => 'হাতের সেলাইয়ে',
                    'heading' => 'খাঁটি নকশী কাঁথা',
                    'subheading' => 'শীতের আরাম আর দেশীয় ঐতিহ্য — একসাথে। পণ্য হাতে পেয়ে টাকা দিন।',
                    'image' => $img('n5.jpg', 'landing'), 'button_text' => 'অর্ডার করতে চাই',
                ]],
                ['type' => 'features', 'data' => ['title' => 'কেন আমাদের কাঁথা?', 'items' => [
                    '১০০% হাতে সেলাই, খাঁটি সুতি কাপড়', 'ধোয়ার পরও রং নষ্ট হয় না', 'প্রতিটি কাঁথার নকশা ইউনিক', 'পণ্য হাতে পেয়ে টাকা দিন',
                ]]],
                ['type' => 'gallery', 'data' => ['title' => 'কাছ থেকে দেখুন', 'images' => [$img('cat3.jpg', 'landing'), $img('promo1.jpg', 'landing')]]],
                ['type' => 'countdown', 'data' => ['title' => 'অফার শেষ হতে বাকি', 'ends_at' => now()->addDays(3)->toDateTimeString()]],
                ['type' => 'order_form', 'data' => ['title' => 'অর্ডার করতে নিচের ফর্মটি পূরণ করুন', 'button_text' => 'অর্ডার কনফার্ম করুন']],
                ['type' => 'faq', 'data' => ['title' => 'সাধারণ প্রশ্ন', 'items' => [
                    ['q' => 'ডেলিভারি পেতে কত দিন লাগবে?', 'a' => 'ঢাকার ভিতরে ১–২ দিন, ঢাকার বাইরে ২–৪ দিন।'],
                    ['q' => 'প্রোডাক্ট পছন্দ না হলে কী করব?', 'a' => 'ডেলিভারির সময় চেক করে নিন। সমস্যা থাকলে সাথে সাথে এক্সচেঞ্জ।'],
                ]]],
            ],
        ]);
    }

    private function copyImage(string $file, string $dir): string
    {
        $target = $dir.'/demo-'.$file;
        if (! Storage::disk('public')->exists($target)) {
            Storage::disk('public')->put($target, File::get(database_path('seeders/demo/'.$file)));
        }

        return $target;
    }
}
