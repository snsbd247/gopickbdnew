<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Customer;
use App\Models\DeliveryZone;
use App\Models\DemoRecord;
use App\Models\FraudCheck;
use App\Models\IncompleteOrder;
use App\Models\LandingPage;
use App\Models\Order;
use App\Models\OrderCall;
use App\Models\Page;
use App\Models\Product;
use App\Models\Review;
use App\Models\Shipment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * পুরো সাইটের ডেমো ডাটা (লাইভেও চালানো যায়):
 * ৬টা মূল + ৫২টা সাব-ক্যাটাগরি, প্রতি সাব-ক্যাটাগরিতে ২০–৩০টা প্রোডাক্ট, ১৩০ কাস্টমার, ১৬০ অর্ডার,
 * রিভিউ, ব্যানার, ল্যান্ডিং পেজ, কুপন, ইনকমপ্লিট অর্ডার।
 *
 * - সব রেকর্ড `demo_records`-এ থাকে → `php artisan demo:purge` এক কমান্ডে মোছে।
 * - ডেমো অর্ডারে কোনো SMS/WhatsApp, কুরিয়ার API বা Facebook ইভেন্ট যায় না (Order::isDemo গার্ড)।
 * - সরাসরি DB-তে লেখে (OrderService নয়) → কোনো job/মেসেজ queue হয় না।
 *
 * চালানো: php artisan db:seed --class=LiveDemoSeeder --force
 */
class LiveDemoSeeder extends Seeder
{
    /** টেস্টে ছোট করে চালাতে (১ = পুরো) */
    public static float $scale = 1.0;

    protected const DIR = 'demo';

    /** মূল ক্যাটাগরি: [slug, en, bn, টাইল রং, ছবির গ্রুপ, দাম min-max, ভ্যারিয়েন্ট] */
    protected const PARENTS = [
        ['cosmetics', 'Cosmetics', 'কসমেটিক্স', '#FCE6EE', 'cosmetics', [250, 2800], null],
        ['bed-sheets', 'Bed Sheets', 'বিছানার চাদর', '#E3F1EE', 'bedsheet', [900, 3800], ['size', ['Single', 'Double', 'King']]],
        ['nakshi-kantha', 'Nakshi Kantha', 'নকশী কাঁথা', '#FDEEDD', 'kantha', [1500, 9000], null],
        ['kids-dress', 'Kids Dress', 'বাচ্চাদের ড্রেস', '#FCE6EE', 'kids', [450, 2600], ['size', ['2-3Y', '4-5Y', '6-7Y', '8-9Y']]],
        ['womens-dress', "Women's Dress", 'মেয়েদের ড্রেস', '#F1E7F6', 'women', [900, 6500], ['size', ['S', 'M', 'L', 'XL']]],
        ['home-textiles', 'Home Textiles', 'গৃহসজ্জা ও টেক্সটাইল', '#EAF0FB', 'home', [300, 4200], null],
    ];

    /** সাব-ক্যাটাগরি: parent => [[slug, en, bn, [[noun_en, noun_bn], ...]], ...] */
    protected const CHILDREN = [
        'cosmetics' => [
            ['face-care', 'Face Care', 'ফেস কেয়ার', [['Face Wash', 'ফেস ওয়াশ'], ['Face Serum', 'ফেস সিরাম'], ['Face Cream', 'ফেস ক্রিম'], ['Toner', 'টোনার']]],
            ['skin-care', 'Skin Care', 'স্কিন কেয়ার', [['Body Lotion', 'বডি লোশন'], ['Sunscreen', 'সানস্ক্রিন'], ['Night Cream', 'নাইট ক্রিম']]],
            ['hair-care', 'Hair Care', 'হেয়ার কেয়ার', [['Hair Oil', 'হেয়ার অয়েল'], ['Shampoo', 'শ্যাম্পু'], ['Hair Mask', 'হেয়ার মাস্ক']]],
            ['makeup', 'Makeup', 'মেকআপ', [['Lipstick', 'লিপস্টিক'], ['Foundation', 'ফাউন্ডেশন'], ['Kajal', 'কাজল'], ['Compact Powder', 'কমপ্যাক্ট পাউডার']]],
            ['fragrance', 'Fragrance', 'সুগন্ধি', [['Perfume', 'পারফিউম'], ['Body Mist', 'বডি মিস্ট'], ['Attar', 'আতর']]],
            ['body-care', 'Body Care', 'বডি কেয়ার', [['Body Wash', 'বডি ওয়াশ'], ['Body Scrub', 'বডি স্ক্রাব'], ['Soap', 'সাবান']]],
            ['lip-care', 'Lip Care', 'লিপ কেয়ার', [['Lip Balm', 'লিপ বাম'], ['Lip Scrub', 'লিপ স্ক্রাব']]],
            ['herbal-beauty', 'Herbal Beauty', 'হারবাল বিউটি', [['Herbal Face Pack', 'হারবাল ফেস প্যাক'], ['Aloe Vera Gel', 'অ্যালোভেরা জেল'], ['Neem Face Wash', 'নিম ফেস ওয়াশ']]],
            ['beauty-combo', 'Beauty Combo', 'বিউটি কম্বো', [['Skin Care Combo', 'স্কিন কেয়ার কম্বো'], ['Gift Box', 'গিফট বক্স']]],
        ],
        'bed-sheets' => [
            ['cotton-bed-sheets', 'Cotton Bed Sheets', 'কটন বিছানার চাদর', [['Cotton Bed Sheet', 'কটন বিছানার চাদর']]],
            ['printed-bed-sheets', 'Printed Bed Sheets', 'প্রিন্টেড বিছানার চাদর', [['Printed Bed Sheet', 'প্রিন্টেড বিছানার চাদর']]],
            ['king-size-bed-sheets', 'King Size Bed Sheets', 'কিং সাইজ বিছানার চাদর', [['King Bed Sheet', 'কিং বিছানার চাদর']]],
            ['single-bed-sheets', 'Single Bed Sheets', 'সিঙ্গেল বিছানার চাদর', [['Single Bed Sheet', 'সিঙ্গেল বিছানার চাদর']]],
            ['bed-sheet-sets', 'Bed Sheet Sets', 'বিছানার চাদর সেট', [['Bed Sheet Set', 'বিছানার চাদর সেট'], ['Bed Sheet with Pillow Covers', 'বালিশের কভারসহ চাদর']]],
            ['kids-bed-sheets', 'Kids Bed Sheets', 'বাচ্চাদের বিছানার চাদর', [['Cartoon Bed Sheet', 'কার্টুন বিছানার চাদর']]],
            ['satin-bed-sheets', 'Satin Bed Sheets', 'সাটিন বিছানার চাদর', [['Satin Bed Sheet', 'সাটিন বিছানার চাদর']]],
            ['handloom-bed-sheets', 'Handloom Bed Sheets', 'হ্যান্ডলুম বিছানার চাদর', [['Handloom Bed Sheet', 'হ্যান্ডলুম বিছানার চাদর']]],
        ],
        'nakshi-kantha' => [
            ['single-nakshi-kantha', 'Single Nakshi Kantha', 'সিঙ্গেল নকশী কাঁথা', [['Single Nakshi Kantha', 'সিঙ্গেল নকশী কাঁথা']]],
            ['double-nakshi-kantha', 'Double Nakshi Kantha', 'ডাবল নকশী কাঁথা', [['Double Nakshi Kantha', 'ডাবল নকশী কাঁথা']]],
            ['baby-kantha', 'Baby Kantha', 'বাচ্চাদের কাঁথা', [['Baby Kantha', 'বাচ্চাদের কাঁথা']]],
            ['kantha-bed-covers', 'Kantha Bed Covers', 'কাঁথা বেড কভার', [['Kantha Bed Cover', 'কাঁথা বেড কভার']]],
            ['kantha-cushion-covers', 'Kantha Cushion Covers', 'কাঁথা কুশন কভার', [['Kantha Cushion Cover', 'কাঁথা কুশন কভার']]],
            ['kantha-wall-hangings', 'Kantha Wall Hangings', 'কাঁথা ওয়াল হ্যাঙ্গিং', [['Kantha Wall Hanging', 'কাঁথা ওয়াল হ্যাঙ্গিং']]],
            ['kantha-shawls', 'Kantha Shawls', 'কাঁথা শাল', [['Kantha Stitch Shawl', 'কাঁথা স্টিচ শাল']]],
            ['jessore-stitch', 'Jessore Stitch', 'যশোর স্টিচ', [['Jessore Stitch Kantha', 'যশোর স্টিচ কাঁথা']]],
            ['kantha-sarees', 'Kantha Stitch Sarees', 'কাঁথা স্টিচ শাড়ি', [['Kantha Stitch Saree', 'কাঁথা স্টিচ শাড়ি']]],
        ],
        'kids-dress' => [
            ['girls-frocks', 'Girls Frocks', 'মেয়েদের ফ্রক', [['Girls Frock', 'মেয়েদের ফ্রক']]],
            ['girls-party-dress', 'Girls Party Dress', 'মেয়েদের পার্টি ড্রেস', [['Party Gown', 'পার্টি গাউন'], ['Lehenga', 'লেহেঙ্গা']]],
            ['boys-panjabi', 'Boys Panjabi', 'ছেলেদের পাঞ্জাবি', [['Boys Panjabi', 'ছেলেদের পাঞ্জাবি']]],
            ['boys-shirts', 'Boys Shirts', 'ছেলেদের শার্ট', [['Boys Shirt', 'ছেলেদের শার্ট']]],
            ['boys-pants', 'Boys Pants', 'ছেলেদের প্যান্ট', [['Boys Jeans', 'ছেলেদের জিন্স'], ['Boys Trouser', 'ছেলেদের ট্রাউজার']]],
            ['kids-t-shirts', 'Kids T-Shirts', 'বাচ্চাদের টি-শার্ট', [['Kids T-Shirt', 'বাচ্চাদের টি-শার্ট']]],
            ['baby-sets', 'Baby Sets', 'বেবি সেট', [['Baby Romper Set', 'বেবি রম্পার সেট']]],
            ['kids-winter-wear', 'Kids Winter Wear', 'বাচ্চাদের শীতের পোশাক', [['Kids Sweater', 'বাচ্চাদের সোয়েটার'], ['Kids Hoodie', 'বাচ্চাদের হুডি']]],
            ['newborn', 'Newborn', 'নবজাতক', [['Newborn Set', 'নবজাতকের সেট']]],
        ],
        'womens-dress' => [
            ['three-piece', 'Three-Piece', 'থ্রি-পিস', [['Three-Piece', 'থ্রি-পিস']]],
            ['kurti', 'Kurti', 'কুর্তি', [['Kurti', 'কুর্তি']]],
            ['salwar-kameez', 'Salwar Kameez', 'সালোয়ার কামিজ', [['Salwar Kameez', 'সালোয়ার কামিজ']]],
            ['sarees', 'Sarees', 'শাড়ি', [['Cotton Saree', 'সুতি শাড়ি'], ['Silk Saree', 'সিল্ক শাড়ি']]],
            ['abaya-borka', 'Abaya & Borka', 'আবায়া ও বোরকা', [['Abaya', 'আবায়া'], ['Borka', 'বোরকা']]],
            ['tops-tunics', 'Tops & Tunics', 'টপস ও টিউনিক', [['Top', 'টপ'], ['Tunic', 'টিউনিক']]],
            ['palazzo-pants', 'Palazzo & Pants', 'পালাজো ও প্যান্ট', [['Palazzo', 'পালাজো']]],
            ['party-wear', 'Party Wear', 'পার্টি ওয়্যার', [['Party Gown', 'পার্টি গাউন'], ['Embroidered Kameez', 'এমব্রয়ডারি কামিজ']]],
            ['hijab-orna', 'Hijab & Orna', 'হিজাব ও ওড়না', [['Hijab', 'হিজাব'], ['Orna', 'ওড়না']]],
        ],
        'home-textiles' => [
            ['cushion-covers', 'Cushion Covers', 'কুশন কভার', [['Cushion Cover', 'কুশন কভার']]],
            ['curtains', 'Curtains', 'পর্দা', [['Window Curtain', 'জানালার পর্দা'], ['Door Curtain', 'দরজার পর্দা']]],
            ['pillow-covers', 'Pillow Covers', 'বালিশের কভার', [['Pillow Cover Pair', 'বালিশের কভার জোড়া']]],
            ['table-runners', 'Table Runners', 'টেবিল রানার', [['Table Runner', 'টেবিল রানার']]],
            ['comforters', 'Comforters', 'কমফোর্টার', [['Comforter', 'কমফোর্টার']]],
            ['prayer-mats', 'Prayer Mats', 'জায়নামাজ', [['Prayer Mat', 'জায়নামাজ']]],
            ['towels', 'Towels', 'তোয়ালে', [['Bath Towel', 'বাথ তোয়ালে']]],
            ['door-mats', 'Door Mats', 'পাপোশ', [['Door Mat', 'পাপোশ']]],
        ],
    ];

    /** ছবির গ্রুপ → database/seeders/demo-এর আসল ছবি (রং বদলে অনেকগুলো ভার্সন হবে) */
    protected const IMAGES = [
        'cosmetics' => ['promo2.jpg', 'cat1.jpg'],
        'bedsheet' => ['p1.jpg', 'p2.jpg', 'p3.jpg', 'p4.jpg', 'hero.jpg', 'cat2.jpg'],
        'kantha' => ['n5.jpg', 'promo1.jpg', 'cat3.jpg'],
        'kids' => ['n2.jpg', 'n4.jpg', 'cat4.jpg'],
        'women' => ['n1.jpg', 'n3.jpg', 'cat5.jpg'],
        'home' => ['cat2.jpg', 'p2.jpg', 'promo1.jpg', 'cat3.jpg'],
    ];

    protected const DESC = [['Premium', 'প্রিমিয়াম'], ['Classic', 'ক্লাসিক'], ['Elegant', 'এলিগ্যান্ট'], ['Royal', 'রয়্যাল'], ['Comfort', 'কমফোর্ট'],
        ['Floral', 'ফ্লোরাল'], ['Handmade', 'হ্যান্ডমেড'], ['Deluxe', 'ডিলাক্স'], ['Everyday', 'এভরিডে'], ['Festive', 'উৎসবের'],
        ['Luxury', 'লাক্সারি'], ['Soft', 'নরম'], ['Trendy', 'ট্রেন্ডি'], ['Traditional', 'ঐতিহ্যবাহী'], ['Signature', 'সিগনেচার']];
    protected const COLORS = [['Red', 'লাল'], ['Blue', 'নীল'], ['Green', 'সবুজ'], ['Pink', 'গোলাপি'], ['Maroon', 'মেরুন'], ['Yellow', 'হলুদ'],
        ['Purple', 'বেগুনি'], ['White', 'সাদা'], ['Black', 'কালো'], ['Orange', 'কমলা'], ['Sky Blue', 'আকাশি'], ['Cream', 'ক্রিম']];
    protected const VOLUMES = [['50ml', '৫০ মিলি'], ['100ml', '১০০ মিলি'], ['150ml', '১৫০ মিলি'], ['200ml', '২০০ মিলি'], ['30g', '৩০ গ্রাম'], ['75g', '৭৫ গ্রাম']];

    protected const FIRST_F = ['Nusrat', 'Sabiha', 'Rezwana', 'Farzana', 'Tahmina', 'Sumaiya', 'Jannatul', 'Mehjabin', 'Sharmin', 'Afroza', 'Tania', 'Rumana',
        'Shirin', 'Nasrin', 'Lamia', 'Anika', 'Tasnim', 'Rokeya', 'Moushumi', 'Sadia', 'Fatema', 'Ayesha', 'Rabeya', 'Khadija', 'Israt'];
    protected const FIRST_M = ['Rahim', 'Karim', 'Tanvir', 'Shakil', 'Imran', 'Mahmud', 'Arif', 'Sohel', 'Rakib', 'Hasan', 'Fahim', 'Nayeem',
        'Rafiq', 'Jamal', 'Sabbir', 'Masud', 'Ashik', 'Rubel', 'Saiful', 'Mizan'];
    protected const LAST = ['Akter', 'Islam', 'Rahman', 'Hossain', 'Ahmed', 'Chowdhury', 'Khan', 'Sarker', 'Begum', 'Uddin', 'Mia', 'Sultana',
        'Haque', 'Karim', 'Alam', 'Biswas', 'Das', 'Roy', 'Talukder', 'Molla'];
    protected const DHAKA = ['Dhanmondi', 'Mirpur 10', 'Uttara Sector 7', 'Gulshan 1', 'Banani', 'Mohammadpur', 'Bashundhara R/A', 'Badda', 'Rampura',
        'Motijheel', 'Lalbagh', 'Khilgaon', 'Shyamoli', 'Farmgate', 'Tejgaon', 'Malibagh', 'Jatrabari', 'Mohakhali'];
    protected const OUTSIDE = ['Chattogram', 'Sylhet', 'Rajshahi', 'Khulna', 'Barishal', 'Rangpur', 'Mymensingh', 'Cumilla', 'Gazipur', 'Narayanganj',
        'Bogura', 'Jashore', 'Noakhali', 'Feni', 'Cox\'s Bazar', 'Tangail', 'Pabna', 'Dinajpur'];
    protected const REVIEWS = [
        [5, 'Excellent quality, exactly like the picture. Fast delivery too!'], [5, 'খুবই ভালো মানের, ছবির মতোই পেয়েছি। ধন্যবাদ!'],
        [4, 'Good product for the price. Packaging was nice.'], [5, 'কাপড়ের মান অসাধারণ, আবার কিনব।'],
        [4, 'রং সুন্দর, ডেলিভারি একটু দেরি হয়েছে কিন্তু প্রোডাক্ট ভালো।'], [5, 'My family loved it. Highly recommended.'],
        [3, 'Average, size was slightly different.'], [5, 'দাম অনুযায়ী খুবই ভালো। কল করে কনফার্ম করার সার্ভিস ভালো লেগেছে।'],
        [4, 'Nice stitching and finishing.'], [5, 'অসাধারণ! উপহার দেওয়ার জন্য পারফেক্ট।'],
    ];

    /** @var array<string, array<int, string>> গ্রুপ → তৈরি করা ছবির পাথ */
    protected array $pics = [];
    private int $skuSeq = 0;
    /** @var array<int, array{string, string}> কাস্টমার → [এলাকা, ঠিকানা] */
    protected array $areas = [];

    protected function n(int $count): int
    {
        return max(1, (int) round($count * self::$scale));
    }

    public function run(): void
    {
        if (DB::table('demo_records')->exists()) {
            throw new RuntimeException('Demo data already exists. Run `php artisan demo:purge --force` first.');
        }
        mt_srand(20261201);

        $this->makeImages();
        // এক transaction-এ: অনেক দ্রুত, আর মাঝপথে এরর হলে অর্ধেক ডাটা থাকে না
        DB::transaction(fn () => $this->seedData());
        HomepageDemoSeeder::$sections = $this->homeSections();
        try {
            $this->call(HomepageDemoSeeder::class);
        } finally {
            HomepageDemoSeeder::$sections = HomepageDemoSeeder::SECTION_SLUGS;
        }
        $this->afterSeed();

        $this->command?->info(sprintf(
            'Demo: %d categories, %d products, %d customers, %d orders.',
            count(DemoRecord::idsOf(Category::class)), count(DemoRecord::idsOf(Product::class)),
            count(DemoRecord::idsOf(Customer::class)), count(DemoRecord::idsOf(Order::class)),
        ));
    }

    /** হোমপেজের ক্যাটাগরি সেকশন (slug) */
    protected function homeSections(): array
    {
        return HomepageDemoSeeder::SECTION_SLUGS;
    }

    /** ক্যাটালগ তৈরির পরে বাড়তি ডেমো (child class) */
    protected function afterSeed(): void {}

    protected function seedData(): void
    {
        $zones = $this->zones();
        $staff = $this->staff();
        [$parents, $children] = $this->categories();
        $products = $this->products($children);
        $this->banners();
        $landings = $this->landingPages($products);
        $coupons = $this->coupons();
        $customers = $this->customers();
        $this->reviews($products, $customers);
        $this->orders($customers, $products, $zones, $staff, $landings, $coupons);
        $this->incomplete($products, $landings);
        $this->fraudAndStats($customers);
        $this->pages();
    }

    // ---------- ছবি ----------
    protected function makeImages(): void
    {
        $disk = Storage::disk('public');
        $tints = [[0, 0, 0], [40, -10, -10], [-15, 25, -5], [-10, -5, 35], [30, 15, -25], [20, -20, 30]];
        $per = self::$scale < 1 ? 1 : count($tints);
        foreach (static::IMAGES as $group => $files) {
            foreach ($files as $fi => $file) {
                $src = @imagecreatefromstring(File::get(database_path('seeders/demo/'.$file)));
                if (! $src) {
                    continue;
                }
                for ($k = 0; $k < $per; $k++) {
                    $w = imagesx($src);
                    $h = imagesy($src);
                    $scale = min(1, 900 / max($w, 1));
                    $im = imagecreatetruecolor((int) ($w * $scale), (int) ($h * $scale));
                    imagecopyresampled($im, $src, 0, 0, 0, 0, imagesx($im), imagesy($im), $w, $h);
                    [$r, $g, $b] = $tints[$k];
                    if ($r || $g || $b) {
                        imagefilter($im, IMG_FILTER_COLORIZE, $r, $g, $b);
                    }
                    if ($k % 2 === 1) {
                        imageflip($im, IMG_FLIP_HORIZONTAL);
                    }
                    ob_start();
                    function_exists('imagewebp') ? imagewebp($im, null, 78) : imagejpeg($im, null, 80);
                    $bytes = ob_get_clean();
                    imagedestroy($im);
                    $path = self::DIR.'/'.$group.'-'.$fi.'-'.$k.(function_exists('imagewebp') ? '.webp' : '.jpg');
                    $disk->put($path, $bytes);
                    $this->pics[$group][] = $path;
                }
                imagedestroy($src);
            }
        }
        // রিভিউয়ের ছবি (অবতার)
        foreach (['a1.jpg', 'a2.jpg', 'a3.jpg'] as $a) {
            $disk->put(self::DIR.'/avatar-'.$a, File::get(database_path('seeders/demo/'.$a)));
            $this->pics['avatar'][] = self::DIR.'/avatar-'.$a;
        }
    }

    protected function pic(string $group, int $i): string
    {
        $list = $this->pics[$group];

        return $list[$i % count($list)];
    }

    // ---------- ডেলিভারি, স্টাফ ----------
    /** ডেলিভারি জোন: না থাকলে তৈরি; চার্জ ০/বন্ধ থাকলে ডেমোর জন্য নমুনা চার্জ দিয়ে চালু (মালিক অ্যাডমিন থেকে বদলাবেন) */
    protected function zones(): array
    {
        $out = [];
        foreach ([DeliveryZone::INSIDE_DHAKA => ['Inside Dhaka', 'ঢাকার ভিতরে', 70], DeliveryZone::OUTSIDE_DHAKA => ['Outside Dhaka', 'ঢাকার বাইরে', 130]] as $type => [$en, $bn, $charge]) {
            $z = DeliveryZone::firstOrCreate(['area_type' => $type], ['name' => ['en' => $en, 'bn' => $bn], 'charge' => $charge, 'is_active' => true]);
            if (! $z->is_active || (float) $z->charge <= 0) {
                $z->update(['charge' => $charge, 'free_above' => $z->free_above ?: 3000, 'is_active' => true]);
            }
            $out[$type] = $z->fresh();
        }

        return $out;
    }

    /** ডেমো স্টাফ (রিপোর্টের জন্য) — র‍্যান্ডম পাসওয়ার্ড, কেউ লগইন করতে পারবে না */
    protected function staff(): array
    {
        $out = [];
        foreach ([['Demo Staff Rina', 'demo.staff1@example.com'], ['Demo Staff Kamal', 'demo.staff2@example.com']] as [$name, $email]) {
            $u = User::create(['name' => $name, 'email' => $email, 'password' => Hash::make(Str::random(40)), 'type' => User::TYPE_ADMIN, 'is_active' => false]);
            $u->assignRole(User::ROLE_ORDER_STAFF);
            DemoRecord::tag($u);
            $out[] = $u;
        }

        return $out;
    }

    // ---------- ক্যাটাগরি, প্রোডাক্ট ----------
    protected function categories(): array
    {
        $parents = [];
        $children = [];
        foreach (static::PARENTS as $i => [$slug, $en, $bn, $color, $group, $range, $variant]) {
            $p = Category::where('slug', $slug)->first() ?? Category::create([
                'slug' => $slug, 'name' => ['en' => $en, 'bn' => $bn], 'image' => $this->pic($group, 0),
                'tile_color' => $color, 'sort' => $i, 'is_active' => true, 'show_on_home' => true,
            ]);
            if ($p->wasRecentlyCreated) {
                DemoRecord::tag($p);
            }
            $parents[$slug] = $p;
            foreach (static::CHILDREN[$slug] as $j => [$cslug, $cen, $cbn, $nouns]) {
                $c = Category::create([
                    'parent_id' => $p->id, 'slug' => $cslug, 'name' => ['en' => $cen, 'bn' => $cbn],
                    'image' => $this->pic($group, $j + 1), 'tile_color' => $color, 'sort' => $j,
                    'is_active' => true, 'show_on_home' => false,
                ]);
                DemoRecord::tag($c);
                $children[] = ['model' => $c, 'nouns' => $nouns, 'group' => $group, 'range' => $range, 'variant' => $variant];
            }
        }

        return [$parents, $children];
    }

    protected function products(array $children): array
    {
        $all = [];
        foreach ($children as $ci => $c) {
            $count = $this->n(mt_rand(20, 30));
            $used = [];
            for ($i = 0; $i < $count; $i++) {
                do {
                    [$nen, $nbn] = $c['nouns'][mt_rand(0, count($c['nouns']) - 1)];
                    [$den, $dbn] = self::DESC[mt_rand(0, count(self::DESC) - 1)];
                    [$xen, $xbn] = $c['group'] === 'cosmetics' ? self::VOLUMES[mt_rand(0, count(self::VOLUMES) - 1)] : self::COLORS[mt_rand(0, count(self::COLORS) - 1)];
                    $en = $c['group'] === 'cosmetics' ? "{$den} {$nen} {$xen}" : "{$den} {$xen} {$nen}";
                } while (isset($used[$en]) && count($used) < 400);
                $used[$en] = true;
                $bn = $c['group'] === 'cosmetics' ? "{$dbn} {$nbn} {$xbn}" : "{$dbn} {$xbn} {$nbn}";

                [$min, $max] = $c['range'];
                $price = (int) (round(mt_rand($min, $max) / 10) * 10);
                $sale = mt_rand(1, 100) <= 45 ? (int) (round($price * mt_rand(70, 90) / 100 / 10) * 10) : null;
                $hasVar = $c['variant'] !== null && mt_rand(1, 100) <= 60;
                $stockRoll = mt_rand(1, 100);
                $stock = $stockRoll <= 5 ? 0 : ($stockRoll <= 12 ? mt_rand(1, 4) : mt_rand(8, 60));
                $sku = 'DM-'.str_pad((string) ++$this->skuSeq, 5, '0', STR_PAD_LEFT);

                $p = Product::create([
                    'category_id' => $c['model']->id,
                    'name' => ['en' => $en, 'bn' => $bn],
                    'slug' => Str::slug($en).'-'.Str::lower(Str::random(5)),
                    'sku' => $sku,
                    'short_description' => [
                        'en' => "{$en} — carefully selected quality. Cash on delivery all over Bangladesh.",
                        'bn' => "{$bn} — যত্ন করে বাছাই করা মানসম্মত পণ্য। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।",
                    ],
                    'description' => [
                        'en' => "<p><strong>{$en}</strong> from {$this->shop()}.</p><ul><li>Quality checked before dispatch</li><li>Colour stays bright after wash</li><li>Easy return &amp; exchange</li><li>Cash on delivery</li></ul>",
                        'bn' => "<p>{$this->shop()}-এর <strong>{$bn}</strong>।</p><ul><li>পাঠানোর আগে মান যাচাই করা</li><li>ধোয়ার পরও রং উজ্জ্বল থাকে</li><li>সহজ রিটার্ন ও এক্সচেঞ্জ</li><li>ক্যাশ অন ডেলিভারি</li></ul>",
                    ],
                    'price' => $price,
                    'sale_price' => $sale,
                    'cost_price' => (int) round(($sale ?? $price) * 0.6),
                    'stock' => $hasVar ? 0 : $stock,
                    'has_variants' => $hasVar,
                    'weight_grams' => mt_rand(200, 1500),
                    'is_featured' => mt_rand(1, 100) <= 8,
                    'status' => Product::STATUS_ACTIVE,
                    'sort' => $i,
                    'created_at' => now()->subDays(mt_rand(1, 120)),
                ]);
                $base = $ci * 7 + $i;
                $p->images()->create(['path' => $this->pic($c['group'], $base), 'alt' => $en, 'sort' => 0]);
                $p->images()->create(['path' => $this->pic($c['group'], $base + 1), 'alt' => $en, 'sort' => 1]);

                if ($hasVar) {
                    [$opt, $values] = $c['variant'];
                    foreach ($values as $vi => $v) {
                        $vp = $price + $vi * (int) (round($price * 0.08 / 10) * 10);
                        $p->variants()->create([
                            'sku' => $sku.'-'.Str::upper(Str::slug($v)),
                            'options' => [$opt => $v],
                            'price' => $vp,
                            'sale_price' => $sale ? (int) (round($vp * ($sale / $price) / 10) * 10) : null,
                            'stock' => $stockRoll <= 5 ? 0 : mt_rand(0, 25),
                            'sort' => $vi,
                        ]);
                    }
                }
                $all[] = $p;
            }
        }
        DemoRecord::tag($all);

        return $all;
    }

    // ---------- ব্যানার, ল্যান্ডিং, কুপন ----------
    protected function banners(): void
    {
        $rows = [
            [Banner::POSITION_HERO, 0, null, ['Beautify your home', 'ঘরের সৌন্দর্য বাড়ুক'], ["NokshiRong\nBed Sheets", "নকশীরঙের\nবিছানার চাদর"], ["Modern design, premium fabric\nand the comfort of a good sleep", "আধুনিক ডিজাইন, প্রিমিয়াম কাপড়\nআর আরামদায়ক ঘুমের নিশ্চয়তা"], ['Shop Now', 'এখনই কিনুন'], null, '/category/bed-sheets', 'bedsheet', 4],
            [Banner::POSITION_HERO, 1, null, ['Hand-stitched heritage', 'হাতের সেলাইয়ের ঐতিহ্য'], ["Authentic\nNakshi Kantha", "খাঁটি\nনকশী কাঁথা"], ["Stitched by rural artisans,\nmade to last for generations", "গ্রামের কারিগরদের হাতে সেলাই,\nপ্রজন্মের পর প্রজন্ম টিকে থাকে"], ['View Collection', 'কালেকশন দেখুন'], null, '/category/nakshi-kantha', 'kantha', 6],
            [Banner::POSITION_HERO, 2, null, ['New arrivals', 'নতুন কালেকশন'], ["Women's\nThree-Piece", "মেয়েদের\nথ্রি-পিস"], ["Festive colours for every occasion", "প্রতিটি উৎসবের জন্য রঙিন কালেকশন"], ['Shop Now', 'এখনই কিনুন'], null, '/category/womens-dress', 'women', 6],
            [Banner::POSITION_PROMO, 0, '#FCEBEA', ['Hand-stitched', 'হাতের সেলাইয়ে'], ["Nakshi Kantha\nUnique Collection", "নকশি কাঁথার\nঅনন্য সংগ্রহ"], null, ['View Collection', 'কালেকশন দেখুন'], null, '/category/nakshi-kantha', 'kantha', 7],
            [Banner::POSITION_PROMO, 1, '#FCE7EC', ['For your skin', 'ত্বকের যত্নে'], ['Trusted Cosmetics', 'বিশ্বস্ত কসমেটিক্স'], null, ['Shop Now', 'এখনই কিনুন'], ["Special\n30% OFF", "বিশেষ ছাড়\n৩০%"], '/category/cosmetics', 'cosmetics', 0],
        ];
        $t = fn (?array $v) => $v ? ['en' => $v[0], 'bn' => $v[1]] : null;
        foreach ($rows as [$pos, $sort, $bg, $kicker, $title, $sub, $btn, $badge, $link, $group, $img]) {
            DemoRecord::tag(Banner::create([
                'position' => $pos, 'sort' => $sort, 'is_active' => true, 'bg_color' => $bg,
                'kicker' => $t($kicker), 'title' => $t($title), 'subtitle' => $t($sub), 'button_text' => $t($btn), 'badge_text' => $t($badge),
                'link' => $link, 'image' => $this->pic($group, $img),
            ]));
        }
    }

    protected function landingPages(array $products): array
    {
        $find = fn (string $parentSlug) => collect($products)->first(fn ($p) => $p->category->parent?->slug === $parentSlug && ! $p->has_variants)
            ?? collect($products)->first(fn ($p) => $p->category->parent?->slug === $parentSlug);
        $out = [];
        foreach ([
            ['nokshi-kantha-offer', 'nakshi-kantha', 'kantha', 'bn', 'খাঁটি নকশী কাঁথা', 'হাতের সেলাইয়ে শীতের আরাম আর দেশীয় ঐতিহ্য — পণ্য হাতে পেয়ে টাকা দিন।', 'অর্ডার করতে চাই'],
            ['bed-sheet-combo', 'bed-sheets', 'bedsheet', 'bn', 'প্রিমিয়াম বিছানার চাদর কম্বো', 'দুটো কিনলে ফ্রি ডেলিভারি — সীমিত সময়ের অফার।', 'এখনই অর্ডার করুন'],
            ['glow-skin-kit', 'cosmetics', 'cosmetics', 'en', 'Glow Skin Care Kit', 'Everything your skin needs — pay on delivery.', 'Order Now'],
        ] as [$slug, $parent, $group, $locale, $heading, $sub, $btn]) {
            $p = $find($parent);
            if (! $p) {
                continue;
            }
            $price = (int) $p->effectivePrice();
            $bn = $locale === 'bn';
            $lp = LandingPage::create([
                'product_id' => $p->id, 'slug' => $slug, 'title' => $heading.' (demo)', 'locale' => $locale,
                'status' => LandingPage::PUBLISHED, 'published_at' => now()->subDays(40),
                'theme' => ['primary' => '#8F2252', 'accent' => '#C50F52'],
                'countdown_ends_at' => now()->addDays(5),
                'packages' => [
                    ['label' => $bn ? '১টি' : '1 piece', 'note' => $bn ? 'সিঙ্গেল' : 'Single', 'qty' => 1, 'price' => $price, 'free_delivery' => false],
                    ['label' => $bn ? '২টি (কম্বো)' : '2 pieces (combo)', 'note' => $bn ? 'ফ্রি ডেলিভারি · সবচেয়ে জনপ্রিয়' : 'Free delivery · Most popular', 'qty' => 2, 'price' => (int) (round($price * 1.85 / 10) * 10), 'free_delivery' => true],
                ],
                'seo_title' => $heading, 'seo_description' => $sub,
                'sections' => [
                    ['type' => 'hero', 'data' => ['badge' => $bn ? 'সীমিত সময়ের অফার' : 'Limited offer', 'heading' => $heading, 'subheading' => $sub, 'image' => $this->pic($group, 2), 'button_text' => $btn]],
                    ['type' => 'features', 'data' => ['title' => $bn ? 'কেন আমাদের পণ্য?' : 'Why choose us?', 'items' => $bn
                        ? ['১০০% মান যাচাই করা', 'ধোয়ার পরও রং নষ্ট হয় না', 'পণ্য হাতে পেয়ে টাকা দিন', 'সহজ রিটার্ন']
                        : ['100% quality checked', 'Dermatologist friendly', 'Pay on delivery', 'Easy returns']]],
                    ['type' => 'gallery', 'data' => ['title' => $bn ? 'কাছ থেকে দেখুন' : 'Take a closer look', 'images' => [$this->pic($group, 3), $this->pic($group, 5), $this->pic($group, 8)]]],
                    ['type' => 'countdown', 'data' => ['title' => $bn ? 'অফার শেষ হতে বাকি' : 'Offer ends in', 'ends_at' => now()->addDays(5)->toDateTimeString()]],
                    ['type' => 'order_form', 'data' => ['title' => $bn ? 'অর্ডার করতে ফর্মটি পূরণ করুন' : 'Fill in the form to order', 'button_text' => $bn ? 'অর্ডার কনফার্ম করুন' : 'Confirm order']],
                    ['type' => 'faq', 'data' => ['title' => $bn ? 'সাধারণ প্রশ্ন' : 'FAQ', 'items' => [
                        ['q' => $bn ? 'ডেলিভারি পেতে কত দিন লাগবে?' : 'How long does delivery take?', 'a' => $bn ? 'ঢাকার ভিতরে ১–২ দিন, বাইরে ২–৪ দিন।' : '1–2 days in Dhaka, 2–4 days outside.'],
                    ]]],
                ],
            ]);
            DemoRecord::tag($lp);
            // গত ৪০ দিনের ভিজিট (রিপোর্টের কনভার্শন রেটের জন্য)
            $rows = [];
            for ($d = 40; $d >= 0; $d--) {
                $rows[] = ['landing_page_id' => $lp->id, 'date' => now()->subDays($d)->toDateString(), 'visits' => mt_rand(30, 220)];
            }
            DB::table('landing_page_visits')->insert($rows);
            $out[] = $lp;
        }

        return $out;
    }

    protected function coupons(): array
    {
        $out = [];
        foreach ([
            ['DEMO10', 'percent', 10, 1000, 300],
            ['DEMO200', 'fixed', 200, 2000, null],
            ['DEMOEID15', 'percent', 15, 2500, 500],
        ] as [$code, $type, $value, $min, $max]) {
            $c = Coupon::create(['code' => $code, 'type' => $type, 'value' => $value, 'min_order' => $min, 'max_discount' => $max, 'is_active' => true]);
            DemoRecord::tag($c);
            $out[] = $c;
        }

        return $out;
    }

    // ---------- কাস্টমার, রিভিউ ----------
    protected function customers(): array
    {
        $out = [];
        $phones = [];
        $count = $this->n(130);
        for ($i = 0; $i < $count; $i++) {
            $female = mt_rand(1, 100) <= 65;
            $first = $female ? self::FIRST_F[mt_rand(0, count(self::FIRST_F) - 1)] : self::FIRST_M[mt_rand(0, count(self::FIRST_M) - 1)];
            $name = $first.' '.self::LAST[mt_rand(0, count(self::LAST) - 1)];
            do {
                $phone = '01'.[3, 4, 5, 6, 7, 8, 9][mt_rand(0, 6)].str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
            } while (isset($phones[$phone]) || Customer::where('phone', $phone)->exists());
            $phones[$phone] = true;
            $inside = mt_rand(1, 100) <= 55;
            $user = null;
            if ($i % 3 === 0) { // প্রতি ৩ জনে ১ জনের অ্যাকাউন্ট (লগইন করা যায় না — র‍্যান্ডম পাসওয়ার্ড)
                $user = User::create([
                    'name' => $name, 'email' => 'demo.customer'.($i + 1).'@example.com', 'phone' => $phone,
                    'password' => Hash::make(Str::random(40)), 'type' => User::TYPE_CUSTOMER, 'is_active' => true,
                    'phone_verified_at' => now()->subDays(mt_rand(5, 90)),
                ]);
                DemoRecord::tag($user);
            }
            $c = Customer::create([
                'user_id' => $user?->id, 'name' => $name, 'phone' => $phone,
                'email' => $user?->email, 'preferred_locale' => mt_rand(1, 100) <= 70 ? 'bn' : 'en',
                'notes' => null,
            ]);
            $this->areas[$c->id] = ($inside
                ? ['inside_dhaka', 'House '.mt_rand(1, 120).', Road '.mt_rand(1, 30).', '.self::DHAKA[mt_rand(0, count(self::DHAKA) - 1)].', Dhaka']
                : ['outside_dhaka', 'Village/Para '.mt_rand(1, 40).', Ward '.mt_rand(1, 12).', '.self::OUTSIDE[mt_rand(0, count(self::OUTSIDE) - 1)]]);
            $out[] = $c;
        }
        DemoRecord::tag($out);

        return $out;
    }

    protected function reviews(array $products, array $customers): void
    {
        $rows = [];
        foreach ($products as $i => $p) {
            if (mt_rand(1, 100) > 35) {
                continue;
            }
            for ($k = 0, $n = mt_rand(1, 4); $k < $n; $k++) {
                $c = $customers[mt_rand(0, count($customers) - 1)];
                [$rating, $text] = static::REVIEWS[mt_rand(0, count(static::REVIEWS) - 1)];
                $rows[] = Review::create([
                    'product_id' => $p->id, 'customer_id' => $c->id, 'name' => $c->name,
                    'avatar' => mt_rand(1, 100) <= 30 ? $this->pic('avatar', $i + $k) : null,
                    'rating' => $rating, 'comment' => $text,
                    'status' => mt_rand(1, 100) <= 85 ? Review::STATUS_APPROVED : Review::STATUS_PENDING,
                    'show_on_home' => count($rows) < 6 && $rating === 5,
                ]);
            }
        }
        DemoRecord::tag($rows);
    }

    // ---------- অর্ডার ----------
    protected function orders(array $customers, array $products, array $zones, array $staff, array $landings, array $coupons): void
    {
        $count = $this->n(160);
        $seq = [];
        $byDayOrders = [];
        $sources = array_merge(array_fill(0, 45, Order::SOURCE_WEBSITE), array_fill(0, 20, Order::SOURCE_LANDING),
            array_fill(0, 12, Order::SOURCE_WHATSAPP), array_fill(0, 13, Order::SOURCE_FACEBOOK), array_fill(0, 10, Order::SOURCE_PHONE));
        $admin = User::role(User::ROLE_SUPER_ADMIN)->first();
        $actors = array_values(array_filter([$admin, ...$staff]));

        for ($i = 0; $i < $count; $i++) {
            // কিছু কাস্টমার বারবার কেনে (রিপিট কাস্টমার)
            $c = $customers[$i < count($customers) ? $i : mt_rand(0, min(39, count($customers) - 1))];
            $source = $sources[mt_rand(0, count($sources) - 1)];
            if ($source === Order::SOURCE_LANDING && ! $landings) {
                $source = Order::SOURCE_WEBSITE;
            }
            $lp = $source === Order::SOURCE_LANDING ? $landings[mt_rand(0, count($landings) - 1)] : null;
            $created = CarbonImmutable::now()->subDays(mt_rand(0, 60))->setTime(mt_rand(8, 23), mt_rand(0, 59), mt_rand(0, 59));
            $age = (int) $created->diffInDays(now());

            // আইটেম
            $lines = [];
            $picks = $lp ? [$lp->product] : array_values(array_unique(array_map(fn () => $products[mt_rand(0, count($products) - 1)], range(1, $this->lineCount())), SORT_REGULAR));
            foreach ($picks as $p) {
                $variant = $p->has_variants ? $p->variants()->inRandomOrder()->first() : null;
                $unit = (float) ($variant ? ($variant->sale_price ?? $variant->price ?? $p->effectivePrice()) : $p->effectivePrice());
                $qty = $lp ? mt_rand(1, 2) : $this->lineQty($p);
                $lines[] = [
                    'product_id' => $p->id, 'product_variant_id' => $variant?->id,
                    'product_name' => $p->getTranslation('name', $lp?->locale ?? 'en'),
                    'variant_label' => $variant ? collect($variant->options)->filter()->implode(' / ') : null,
                    'sku' => $variant?->sku ?? $p->sku, 'unit_price' => $unit, 'qty' => $qty, 'line_total' => round($unit * $qty, 2),
                    'unit' => $p->isWeighed() ? $p->unit : null,
                ];
            }
            $subtotal = array_sum(array_column($lines, 'line_total'));
            [$areaType, $address] = $this->areas[$c->id];
            $zone = $zones[$areaType];
            $coupon = ! $lp && mt_rand(1, 100) <= 12 ? $coupons[mt_rand(0, count($coupons) - 1)] : null;
            $discount = 0;
            if ($coupon && $subtotal >= (float) $coupon->min_order) {
                $discount = $coupon->type === 'percent' ? min($subtotal * $coupon->value / 100, (float) ($coupon->max_discount ?: PHP_INT_MAX)) : (float) $coupon->value;
                $discount = round($discount);
            } else {
                $coupon = null;
            }
            $delivery = ($zone->free_above && $subtotal >= (float) $zone->free_above) ? 0 : (float) $zone->charge;
            $total = $subtotal - $discount + $delivery;
            $bkash = mt_rand(1, 100) <= 15;

            // স্ট্যাটাস (পুরনো অর্ডার বেশিরভাগ ডেলিভারড)
            $roll = mt_rand(1, 100);
            $status = match (true) {
                $age >= 8 => $roll <= 64 ? Order::DELIVERED : ($roll <= 76 ? Order::RETURNED : ($roll <= 90 ? Order::CANCELLED : Order::SHIPPED)),
                $age >= 3 => $roll <= 30 ? Order::DELIVERED : ($roll <= 65 ? Order::SHIPPED : ($roll <= 80 ? Order::CONFIRMED : ($roll <= 90 ? Order::CANCELLED : Order::ON_HOLD))),
                default => $roll <= 40 ? Order::PENDING : ($roll <= 60 ? Order::CONFIRMED : ($roll <= 72 ? Order::PROCESSING : ($roll <= 85 ? Order::SHIPPED : ($roll <= 93 ? Order::ON_HOLD : Order::CANCELLED)))),
            };
            if ($bkash && $status === Order::RETURNED) {
                $status = Order::DELIVERED;
            }
            $paid = $bkash && ! in_array($status, [Order::PENDING, Order::CANCELLED], true);

            $day = $created->format('ymd');
            $seq[$day] = ($seq[$day] ?? 0) + 1;
            $actor = $actors[mt_rand(0, count($actors) - 1)];
            $manual = in_array($source, [Order::SOURCE_WHATSAPP, Order::SOURCE_FACEBOOK, Order::SOURCE_PHONE], true);
            $t = fn (int $h) => $created->addHours($h);

            $order = Order::create([
                'order_no' => 'DM-'.$day.'-'.str_pad((string) (500 + $seq[$day]), 4, '0', STR_PAD_LEFT),
                'customer_id' => $c->id, 'user_id' => $c->user_id, 'source' => $source, 'landing_page_id' => $lp?->id,
                'created_by' => $manual ? $actor->id : null, 'assigned_to' => mt_rand(1, 100) <= 50 ? $actor->id : null,
                'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'address' => $address,
                ...self::addressParts($areaType, $address),
                'delivery_zone_id' => $zone->id, 'area_type' => $areaType,
                'subtotal' => $subtotal, 'delivery_charge' => $delivery, 'discount' => $discount, 'total' => $total,
                'advance_paid' => $paid ? $total : 0, 'cod_amount' => $paid ? 0 : $total,
                'payment_method' => $bkash ? 'bkash' : 'cod', 'payment_status' => $paid ? 'paid' : 'unpaid',
                'status' => $status, 'stock_released' => in_array($status, [Order::CANCELLED, Order::RETURNED], true),
                'coupon_id' => $coupon?->id, 'coupon_code' => $coupon?->code,
                'customer_note' => mt_rand(1, 100) <= 15 ? 'Please call before delivery.' : null,
                'locale' => $lp?->locale ?? ($c->preferred_locale ?? 'en'),
                'utm_source' => in_array($source, [Order::SOURCE_LANDING, Order::SOURCE_WEBSITE], true) && mt_rand(1, 100) <= 50 ? 'facebook' : null,
                'utm_campaign' => $lp ? $lp->slug : null,
                'confirmed_at' => in_array($status, [Order::PENDING, Order::ON_HOLD], true) || ($status === Order::CANCELLED && $roll % 2) ? null : $t(2),
                'shipped_at' => in_array($status, [Order::SHIPPED, Order::DELIVERED, Order::RETURNED], true) ? $t(20) : null,
                'delivered_at' => $status === Order::DELIVERED ? $t(mt_rand(40, 96)) : null,
                'cancelled_at' => $status === Order::CANCELLED ? $t(5) : null,
                'created_at' => $created, 'updated_at' => $created,
            ]);
            foreach ($lines as $l) {
                $order->items()->create($l + ['created_at' => $created, 'updated_at' => $created]);
            }
            $coupon?->increment('used_count');

            // স্ট্যাটাস হিস্ট্রি
            $chain = match ($status) {
                Order::PENDING => [Order::PENDING],
                Order::ON_HOLD => [Order::PENDING, Order::ON_HOLD],
                Order::CONFIRMED => [Order::PENDING, Order::CONFIRMED],
                Order::PROCESSING => [Order::PENDING, Order::CONFIRMED, Order::PROCESSING],
                Order::SHIPPED => [Order::PENDING, Order::CONFIRMED, Order::SHIPPED],
                Order::DELIVERED => [Order::PENDING, Order::CONFIRMED, Order::SHIPPED, Order::DELIVERED],
                Order::RETURNED => [Order::PENDING, Order::CONFIRMED, Order::SHIPPED, Order::RETURNED],
                Order::CANCELLED => $order->confirmed_at ? [Order::PENDING, Order::CONFIRMED, Order::CANCELLED] : [Order::PENDING, Order::CANCELLED],
            };
            $hours = [0, 2, 20, 60];
            foreach ($chain as $k => $to) {
                DB::table('order_status_histories')->insert([
                    'order_id' => $order->id, 'from_status' => $k ? $chain[$k - 1] : null, 'to_status' => $to,
                    'note' => $k ? null : 'Order placed via '.(Order::SOURCES[$source] ?? $source).' (demo)',
                    'changed_by' => $k === 0 ? ($manual ? $actor->id : null) : (in_array($to, [Order::DELIVERED, Order::RETURNED], true) ? null : $actor->id),
                    'source' => $k === 0 ? ($manual ? 'admin' : 'customer') : (in_array($to, [Order::DELIVERED, Order::RETURNED], true) ? 'courier_webhook' : 'admin'),
                    'created_at' => $t($hours[min($k, 3)] + ($to === Order::DELIVERED ? mt_rand(20, 50) : 0)),
                ]);
            }

            // কনফার্মেশন কল
            if ($status !== Order::PENDING && mt_rand(1, 100) <= 70) {
                OrderCall::create([
                    'order_id' => $order->id, 'staff_id' => $actor->id,
                    'result' => $status === Order::CANCELLED ? 'cancelled' : ($status === Order::ON_HOLD ? 'no_answer' : 'confirmed'),
                    'note' => null,
                ])->forceFill(['created_at' => $t(1)])->save();
            }

            // কুরিয়ার (ডেমো — আসল কুরিয়ারে যায়নি; চলমানগুলো manual যাতে সিঙ্ক না হয়)
            if (in_array($status, [Order::SHIPPED, Order::DELIVERED, Order::RETURNED], true)) {
                $final = $status !== Order::SHIPPED;
                $courier = ['pathao', 'steadfast'][mt_rand(0, 1)];
                $code = 'DEMO'.strtoupper(Str::random(8));
                Shipment::create([
                    'order_id' => $order->id,
                    'courier' => $final ? $courier : 'manual', 'courier_name' => $final ? null : ucfirst($courier).' (demo)',
                    'consignment_id' => $code, 'tracking_code' => $code, 'tracking_url' => null,
                    'cod_amount' => $order->cod_amount, 'delivery_fee' => $areaType === 'inside_dhaka' ? 60 : 110,
                    'courier_status' => match ($status) { Order::DELIVERED => 'Delivered', Order::RETURNED => 'Returned', default => 'In transit' },
                    'is_final' => $final, 'sent_by' => $actor->id, 'sent_at' => $t(20), 'last_synced_at' => $t(30),
                    'cod_settled' => $status === Order::DELIVERED && $age >= 12,
                    'cod_settled_at' => $status === Order::DELIVERED && $age >= 12 ? $t(24 * 7) : null,
                    'settlement_ref' => $status === Order::DELIVERED && $age >= 12 ? 'DEMO-INV-'.mt_rand(1000, 9999) : null,
                ]);
            }
            $byDayOrders[] = $order->id;
        }
        DemoRecord::tag(Order::whereIn('id', $byDayOrders)->get(['id']));
    }

    /** একটা অর্ডারে কয়টা আলাদা পণ্য */
    protected function lineCount(): int
    {
        return mt_rand(1, 3);
    }

    /** এক লাইনের পরিমাণ */
    protected function lineQty(Product $p): float|int
    {
        return mt_rand(1, 100) <= 80 ? 1 : 2;
    }

    /** দোকানের নাম (সেটিং থেকে — কোডে কোনো দোকানের নাম নেই) */
    protected function shop(): string
    {
        return (string) (app(\App\Services\Settings\SettingsRepository::class)->get('general.site_name') ?: config('app.name'));
    }

    /** ডেমো ঠিকানা থেকে District / Upazila / Area (Order Details-এ দেখায়) */
    public static function addressParts(string $areaType, string $address): array
    {
        $parts = array_map('trim', explode(',', $address));
        $district = end($parts);
        $area = $parts[count($parts) - 2] ?? null;
        $upazila = $areaType === 'inside_dhaka' ? trim(preg_replace('/\s*(sector\s*)?\d+$/i', '', (string) $area)) : $district.' Sadar';

        return ['district' => $district, 'upazila' => $upazila ?: null, 'area' => $area];
    }

    protected function incomplete(array $products, array $landings): void
    {
        $rows = [];
        for ($i = 0, $n = $this->n(18); $i < $n; $i++) {
            $p = $products[mt_rand(0, count($products) - 1)];
            $lp = $landings && $i % 3 === 0 ? $landings[mt_rand(0, count($landings) - 1)] : null;
            $rows[] = IncompleteOrder::create([
                'phone' => '01'.mt_rand(3, 9).str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT),
                'name' => mt_rand(1, 100) <= 70 ? self::FIRST_F[mt_rand(0, count(self::FIRST_F) - 1)] : null,
                'address' => mt_rand(1, 100) <= 50 ? self::DHAKA[mt_rand(0, count(self::DHAKA) - 1)].', Dhaka' : null,
                'cart' => [['product_id' => ($lp?->product_id ?? $p->id), 'variant_id' => null, 'qty' => 1, 'name' => $lp?->product?->name ?? $p->name]],
                'source' => $lp ? 'landing_page' : 'website', 'landing_page_id' => $lp?->id,
                'status' => [IncompleteOrder::NEW, IncompleteOrder::NEW, IncompleteOrder::CONTACTED, IncompleteOrder::IGNORED][mt_rand(0, 3)],
            ]);
        }
        DemoRecord::tag($rows);
    }

    /** কাস্টমারের কাউন্টার আর ফ্রড চেক (শুধু নিজস্ব হিস্ট্রি থেকে — বাইরের কোনো API কল নয়) */
    protected function fraudAndStats(array $customers): void
    {
        $threshold = 50;
        $checks = [];
        foreach ($customers as $c) {
            $orders = Order::where('customer_id', $c->id)->get(['id', 'status', 'total']);
            $delivered = $orders->whereIn('status', [Order::DELIVERED, Order::PARTIAL_DELIVERED])->count();
            $returned = $orders->where('status', Order::RETURNED)->count();
            $cancelled = $orders->where('status', Order::CANCELLED)->count();
            $decided = $delivered + $returned;
            $ratio = $decided ? round($delivered / $decided * 100, 2) : null;
            $level = $ratio === null ? 'new' : ($ratio >= 80 ? 'safe' : ($ratio >= $threshold || $decided < 3 ? 'caution' : 'risky'));
            $score = $ratio === null ? 0 : (int) round(100 - $ratio);

            $c->update([
                'total_orders' => $orders->count(), 'delivered_orders' => $delivered, 'returned_orders' => $returned,
                'cancelled_orders' => $cancelled, 'total_spent' => $orders->whereIn('status', [Order::DELIVERED, Order::PARTIAL_DELIVERED])->sum('total'),
                'last_risk_level' => $level, 'last_risk_score' => $score,
            ]);
            if ($orders->isEmpty()) {
                continue;
            }
            $fc = FraudCheck::create([
                'phone' => $c->phone, 'total_parcels' => $decided, 'delivered' => $delivered, 'returned' => $returned,
                'success_ratio' => $ratio, 'breakdown' => ['internal' => ['total' => $decided, 'delivered' => $delivered, 'returned' => $returned]],
                'sources_ok' => ['internal' => true], 'risk_score' => $score, 'risk_level' => $level, 'expires_at' => now()->addDay(),
            ]);
            $checks[] = $fc;
            Order::where('customer_id', $c->id)->update(['fraud_check_id' => $fc->id, 'risk_level' => $level, 'risk_score' => $score]);
        }
        DemoRecord::tag($checks);
    }

    /** স্ট্যাটিক পেজ (না থাকলে) — ডেমো নয়, মালিক লেখা বদলাবেন */
    protected function pages(): void
    {
        foreach ([['about-us', 'About Us', 'আমাদের সম্পর্কে'], ['contact', 'Contact', 'যোগাযোগ'], ['return-policy', 'Return & Exchange Policy', 'রিটার্ন ও এক্সচেঞ্জ নীতি'],
            ['privacy-policy', 'Privacy Policy', 'গোপনীয়তা নীতি'], ['terms', 'Terms & Conditions', 'শর্তাবলী'], ['faq', 'FAQ', 'সাধারণ প্রশ্ন']] as [$slug, $en, $bn]) {
            Page::firstOrCreate(['slug' => $slug], [
                'title' => ['en' => $en, 'bn' => $bn],
                'content' => ['en' => '<p>Content coming soon.</p>', 'bn' => '<p>শীঘ্রই আসছে।</p>'],
                'is_active' => true,
            ]);
        }
    }
}
