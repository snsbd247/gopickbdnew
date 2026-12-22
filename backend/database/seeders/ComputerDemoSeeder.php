<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\Category;
use App\Models\DemoRecord;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarrantyClaim;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Services\Serial\Serials;
use App\Services\Serial\Warranty;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * কম্পিউটার/ল্যাপটপ শোরুমের পুরো ডেমো — LiveDemoSeeder-এর একই ব্যবস্থা, ক্যাটালগ আলাদা:
 * ৮টা মূল + ২৫টা সাব-ক্যাটাগরি, ১০৮টা পণ্য (ল্যাপটপ, ডেস্কটপ, মনিটর, কম্পোনেন্ট, স্টোরেজ, এক্সেসরিজ, নেটওয়ার্কিং, প্রিন্টার/UPS),
 * দামি পণ্যে সিরিয়াল ট্র্যাকিং + ওয়ারেন্টি (মডিউল serials চালু থাকলে প্রতিটা পিসের সিরিয়াল),
 * অনলাইন অর্ডার, গত ১৪ দিনের POS বিক্রি (আসল PosService দিয়ে, সিরিয়াল স্ক্যানসহ), কয়েকটা ওয়ারেন্টি ক্লেইম।
 *
 * - ছবি GD দিয়ে আঁকা (কোনো ব্র্যান্ডের লোগো/ছবি নয়)।
 * - সব রেকর্ড `demo_records`-এ → `php artisan demo:purge --force` এক কমান্ডে মোছে।
 * - কোনো SMS/কুরিয়ার/বাইরের API কল হয় না।
 *
 * চালানো: php artisan db:seed --class=ComputerDemoSeeder --force
 */
class ComputerDemoSeeder extends LiveDemoSeeder
{
    /** মূল ক্যাটাগরি: [slug, en, bn, টাইল রং, ছবির ধরন] */
    protected const PARENTS = [
        ['laptops', 'Laptops', 'ল্যাপটপ', '#E8F0FE', 'laptop'],
        ['desktop-pcs', 'Desktop PCs', 'ডেস্কটপ পিসি', '#EAF2EC', 'desktop'],
        ['monitors', 'Monitors', 'মনিটর', '#EEF0FA', 'monitor'],
        ['pc-components', 'PC Components', 'পিসি কম্পোনেন্ট', '#FDF0E6', 'gpu'],
        ['storage', 'Storage', 'স্টোরেজ', '#F1ECFA', 'ssd'],
        ['accessories', 'Accessories', 'এক্সেসরিজ', '#E7F5F4', 'keyboard'],
        ['networking', 'Networking', 'নেটওয়ার্কিং', '#E9F3FB', 'router'],
        ['printers-power', 'Printers & Power', 'প্রিন্টার ও পাওয়ার', '#F4F1E8', 'printer'],
    ];

    /**
     * সাব-ক্যাটাগরি: parent => [[slug, en, bn, ছবির ধরন, ওয়ারেন্টি মাস, সিরিয়াল?, পণ্য[]], ...]
     * পণ্য: [নাম, দাম] বা [নাম, দাম, ছবির ধরন]
     */
    protected const CHILDREN = [
        'laptops' => [
            ['everyday-laptops', 'Everyday Laptops', 'সাধারণ ল্যাপটপ', 'laptop', 24, true, [
                ['HP 15s Core i3 12th Gen 8GB RAM 512GB SSD', 58500], ['Lenovo IdeaPad Slim 3 Core i5 12th Gen 8GB 512GB SSD', 72500],
                ['ASUS Vivobook 15 Core i5 13th Gen 16GB 512GB SSD', 82000], ['Dell Inspiron 15 3520 Core i5 8GB 512GB SSD', 76500],
                ['Acer Aspire 5 Core i5 12th Gen 8GB 512GB SSD', 69500], ['HP 250 G9 Celeron 8GB 256GB SSD', 39500],
            ]],
            ['gaming-laptops', 'Gaming Laptops', 'গেমিং ল্যাপটপ', 'laptop', 24, true, [
                ['ASUS TUF Gaming F15 Core i5 RTX 3050', 145000], ['Lenovo LOQ 15 Ryzen 7 RTX 4050', 158000],
                ['Acer Nitro V 15 Core i5 RTX 4050', 135000], ['MSI Thin GF63 Core i7 RTX 4050', 149000],
            ]],
            ['business-laptops', 'Business Laptops', 'বিজনেস ল্যাপটপ', 'laptop', 36, true, [
                ['Lenovo ThinkPad E14 Core i5 16GB 512GB SSD', 105000], ['HP ProBook 440 G10 Core i5 16GB 512GB SSD', 98500],
                ['Dell Latitude 3440 Core i5 8GB 512GB SSD', 92000], ['Apple MacBook Air M2 13 inch 8GB 256GB', 135000],
            ]],
        ],
        'desktop-pcs' => [
            ['brand-pcs', 'Brand PCs', 'ব্র্যান্ড পিসি', 'desktop', 12, true, [
                ['HP Pro Tower 280 G9 Core i5 8GB 512GB', 72000], ['Dell OptiPlex 3000 Core i3 8GB 256GB', 58000],
                ['Lenovo ThinkCentre neo 50s Core i5 8GB 512GB', 75000], ['ASUS ExpertCenter D5 Core i5 8GB 512GB', 70500],
            ]],
            ['custom-pcs', 'Custom Built PCs', 'কাস্টম বিল্ড পিসি', 'desktop', 36, true, [
                ['Office PC Core i3 12100 8GB 256GB SSD', 38500], ['Budget PC Ryzen 5 5600G 16GB 512GB SSD', 52000],
                ['Gaming PC Ryzen 5 5600 RTX 3060 16GB', 112000], ['Creator PC Core i7 14700 32GB RTX 4060', 185000],
            ]],
            ['all-in-one-pcs', 'All-in-One PCs', 'অল-ইন-ওয়ান পিসি', 'monitor', 12, true, [
                ['HP 24 All-in-One Core i5 8GB 512GB', 89000], ['Lenovo IdeaCentre AIO 3 Ryzen 5 8GB 512GB', 78000],
            ]],
        ],
        'monitors' => [
            ['office-monitors', 'Office Monitors', 'অফিস মনিটর', 'monitor', 36, true, [
                ['Dell E2222H 22 inch FHD Monitor', 12500], ['HP V24i 24 inch IPS Monitor', 15800], ['Samsung LS24C310 24 inch IPS Monitor', 14200],
                ['Lenovo L24i-30 23.8 inch IPS Monitor', 14500], ['ViewSonic VA2215-H 22 inch Monitor', 11200],
            ]],
            ['gaming-monitors', 'Gaming Monitors', 'গেমিং মনিটর', 'monitor', 36, true, [
                ['ASUS TUF VG249Q1A 24 inch 165Hz', 25500], ['MSI G2412 24 inch 170Hz', 22800], ['Gigabyte G27F 2 27 inch 165Hz', 29500],
                ['Samsung Odyssey G5 27 inch QHD 165Hz', 39500], ['LG UltraGear 27GN800 27 inch QHD 144Hz', 38000],
            ]],
        ],
        'pc-components' => [
            ['processors', 'Processors', 'প্রসেসর', 'cpu', 36, true, [
                ['Intel Core i3 12100 Processor', 13500], ['Intel Core i5 12400 Processor', 19800], ['Intel Core i5 13400 Processor', 25500],
                ['Intel Core i7 14700 Processor', 46500], ['AMD Ryzen 5 5600 Processor', 13800], ['AMD Ryzen 7 5700X Processor', 21000],
            ]],
            ['graphics-cards', 'Graphics Cards', 'গ্রাফিক্স কার্ড', 'gpu', 36, true, [
                ['GeForce GTX 1650 4GB Graphics Card', 21500], ['GeForce RTX 3050 6GB Graphics Card', 26000], ['GeForce RTX 3060 12GB Graphics Card', 38500],
                ['GeForce RTX 4060 8GB Graphics Card', 41000], ['Radeon RX 6600 8GB Graphics Card', 30500],
            ]],
            ['ram', 'RAM', 'র‍্যাম', 'ram', 36, true, [
                ['Desktop RAM DDR4 8GB 3200MHz', 2400], ['Desktop RAM DDR4 16GB 3200MHz', 4300], ['Desktop RAM DDR5 16GB 5600MHz', 5900],
                ['Laptop RAM DDR4 8GB 3200MHz', 2500], ['Laptop RAM DDR5 16GB 5600MHz', 5800],
            ]],
            ['motherboards', 'Motherboards', 'মাদারবোর্ড', 'board', 36, true, [
                ['Gigabyte H610M S2H Motherboard', 10500], ['MSI PRO B760M-E Motherboard', 15500],
                ['ASUS PRIME B550M-K Motherboard', 13800], ['Gigabyte B650M D3HP Motherboard', 18900],
            ]],
            ['power-casing', 'Power Supply & Casing', 'পাওয়ার সাপ্লাই ও কেসিং', 'psu', 24, true, [
                ['Corsair CV550 550W Power Supply', 6200], ['Antec ATOM V550 Power Supply', 4300], ['Gigabyte P650B 650W Power Supply', 6800],
                ['Mid Tower Casing with 3 RGB Fans', 4200, 'desktop'],
            ]],
        ],
        'storage' => [
            ['ssd', 'SSD', 'এসএসডি', 'ssd', 36, true, [
                ['Samsung 980 500GB NVMe SSD', 6200], ['WD Blue SN580 1TB NVMe SSD', 8900], ['Kingston NV2 500GB NVMe SSD', 4300],
                ['Crucial BX500 480GB SATA SSD', 3900], ['Samsung 870 EVO 500GB SATA SSD', 6800],
            ]],
            ['hard-drives', 'Hard Drives', 'হার্ড ড্রাইভ', 'hdd', 24, true, [
                ['Seagate 1TB Portable Hard Drive', 6500], ['WD Elements 2TB Portable Hard Drive', 9500],
                ['Toshiba Canvio 1TB Portable Hard Drive', 6200], ['Seagate Barracuda 1TB Desktop HDD', 4800],
            ]],
            ['pendrives-cards', 'Pen Drives & Memory Cards', 'পেনড্রাইভ ও মেমোরি কার্ড', 'usb', 12, false, [
                ['SanDisk 32GB Pen Drive', 550], ['SanDisk 64GB Pen Drive', 850], ['Kingston 128GB Pen Drive', 1450], ['SanDisk 64GB microSD Card', 750],
            ]],
        ],
        'accessories' => [
            ['keyboard-mouse', 'Keyboard & Mouse', 'কিবোর্ড ও মাউস', 'keyboard', 12, false, [
                ['Logitech MK270 Wireless Keyboard Mouse Combo', 2650], ['A4Tech KR-85 USB Keyboard', 750], ['Logitech B100 USB Mouse', 450, 'mouse'],
                ['Logitech G102 Gaming Mouse', 1950, 'mouse'], ['Redragon K552 Mechanical Keyboard', 4200], ['Fantech WGC2 Wireless Mouse', 1150, 'mouse'],
            ]],
            ['headphones-speakers', 'Headphones & Speakers', 'হেডফোন ও স্পিকার', 'headset', 12, false, [
                ['Havit H2002d Gaming Headphone', 1950], ['Logitech H111 Stereo Headset', 1150], ['Microlab M-108 2.1 Speaker', 2600, 'speaker'],
                ['Edifier R1080BT Bluetooth Speaker', 9200, 'speaker'], ['JBL Tune 520BT Wireless Headphone', 5900],
            ]],
            ['webcams-bags', 'Webcams, Bags & More', 'ওয়েবক্যাম, ব্যাগ ও অন্যান্য', 'webcam', 6, false, [
                ['Logitech C270 HD Webcam', 3200], ['A4Tech PK-910H Full HD Webcam', 2600], ['Laptop Cooling Pad with 2 Fans', 1350, 'laptop'],
                ['Laptop Backpack 15.6 inch', 1950, 'bag'],
            ]],
            ['cables-chargers', 'Cables, Hubs & Chargers', 'ক্যাবল, হাব ও চার্জার', 'cable', 6, false, [
                ['HDMI Cable 1.5 Meter', 350], ['USB-C to USB-C Cable 1 Meter', 450], ['Universal Laptop Adapter 65W', 1850], ['USB-C Hub 6-in-1', 2900],
            ]],
        ],
        'networking' => [
            ['routers', 'WiFi Routers', 'ওয়াইফাই রাউটার', 'router', 12, true, [
                ['TP-Link Archer C6 AC1200 Router', 3600], ['TP-Link TL-WR841N 300Mbps Router', 1650], ['Tenda AC10 AC1200 Router', 2700],
                ['Mercusys MR30G AC1200 Router', 2450], ['TP-Link Deco M4 Mesh WiFi (2 Pack)', 8900],
            ]],
            ['switches-adapters', 'Switches & Adapters', 'সুইচ ও অ্যাডাপ্টার', 'switch', 12, false, [
                ['TP-Link 8-Port Gigabit Switch', 1450], ['Tenda 5-Port Desktop Switch', 850], ['TP-Link USB WiFi Adapter', 750, 'usb'],
            ]],
        ],
        'printers-power' => [
            ['printers', 'Printers', 'প্রিন্টার', 'printer', 12, true, [
                ['HP LaserJet M111w Printer', 15800], ['Canon PIXMA G2010 Ink Tank Printer', 14200], ['Epson L3250 WiFi Ink Tank Printer', 18500],
                ['Brother HL-L2321D Laser Printer', 17500],
            ]],
            ['ups', 'UPS', 'ইউপিএস', 'ups', 12, true, [
                ['Apollo 650VA Offline UPS', 4300], ['Power Guard 1200VA UPS', 8900], ['APC Back-UPS 650VA', 6100],
            ]],
            ['toner-ink', 'Toner & Ink', 'টোনার ও কালি', 'ink', 0, false, [
                ['HP 107A Black Toner', 3800], ['Epson 003 Ink Bottle', 650], ['Canon GI-790 Ink Bottle', 750],
            ]],
        ],
    ];

    protected const REVIEWS = [
        [5, 'Original product with serial and warranty card. Fast delivery!'], [5, 'The laptop is brand new, came in a sealed box.'],
        [4, 'Good price, they set up Windows and drivers for me.'], [5, 'Warranty claim was very easy, thank you.'],
        [4, 'Monitor is great, delivery took one extra day.'], [5, 'Helpful staff, they explained everything before I bought.'],
        [3, 'Product is fine but the box was a little damaged.'], [5, 'Cheaper than the market and good service.'],
    ];

    private const BODY = [[44, 48, 56], [196, 201, 208], [28, 30, 36], [52, 92, 170], [120, 126, 136], [150, 44, 56]];

    protected const SUPPLIERS = [
        ['Dhaka Computer Distribution', 'Rafiqul Islam', 'IDB Bhaban, Agargaon, Dhaka'],
        ['Global Tech Importers', 'Mahbub Alam', 'Elephant Road, Dhaka'],
        ['Star Components Wholesale', 'Sajid Hasan', 'Multiplan Center, Dhaka'],
    ];

    /** @var array<int, array{months:int, serial:bool}> */
    private array $meta = [];

    private int $sku = 0;

    protected function homeSections(): array
    {
        return ['laptops', 'monitors', 'pc-components', 'accessories', 'storage'];
    }

    // ---------- ছবি (GD দিয়ে আঁকা) ----------
    protected function makeImages(): void
    {
        $kinds = ['laptop', 'desktop', 'monitor', 'cpu', 'gpu', 'ram', 'board', 'psu', 'ssd', 'hdd', 'usb', 'keyboard', 'mouse',
            'headset', 'speaker', 'webcam', 'bag', 'cable', 'router', 'switch', 'printer', 'ups', 'ink'];
        $per = self::$scale < 1 ? 1 : count(self::BODY);
        foreach ($kinds as $kind) {
            for ($v = 0; $v < $per; $v++) {
                $this->pics[$kind][] = $this->saveImage(self::DIR.'/pc-'.$kind.'-'.$v, $this->drawProduct($kind, $v));
            }
        }
        $banners = [['laptop', [33, 87, 200], [14, 34, 92]], ['monitor', [20, 24, 36], [70, 40, 140]], ['gpu', [12, 110, 96], [8, 40, 52]]];
        foreach ($banners as $i => [$kind, $a, $b]) {
            $this->pics['banner'][] = $this->saveImage(self::DIR.'/pc-banner-'.$i, $this->drawBanner($kind, $a, $b, $i));
        }
        foreach (['a1.jpg', 'a2.jpg', 'a3.jpg'] as $a) {
            Storage::disk('public')->put(self::DIR.'/avatar-'.$a, \Illuminate\Support\Facades\File::get(database_path('seeders/demo/'.$a)));
            $this->pics['avatar'][] = self::DIR.'/avatar-'.$a;
        }
    }

    private function saveImage(string $base, \GdImage $im): string
    {
        ob_start();
        function_exists('imagewebp') ? imagewebp($im, null, 82) : imagejpeg($im, null, 85);
        $bytes = ob_get_clean();
        imagedestroy($im);
        $path = $base.(function_exists('imagewebp') ? '.webp' : '.jpg');
        Storage::disk('public')->put($path, $bytes);

        return $path;
    }

    private static function c(\GdImage $im, array $rgb, int $alpha = 0): int
    {
        return imagecolorallocatealpha($im, max(0, min(255, $rgb[0])), max(0, min(255, $rgb[1])), max(0, min(255, $rgb[2])), $alpha);
    }

    private static function shade(array $rgb, int $d): array
    {
        return array_map(fn ($v) => max(0, min(255, $v + $d)), $rgb);
    }

    private static function rrect(\GdImage $im, int $x1, int $y1, int $x2, int $y2, int $r, int $col): void
    {
        $r = max(0, min($r, (int) (($x2 - $x1) / 2), (int) (($y2 - $y1) / 2)));
        imagefilledrectangle($im, $x1 + $r, $y1, $x2 - $r, $y2, $col);
        imagefilledrectangle($im, $x1, $y1 + $r, $x2, $y2 - $r, $col);
        if ($r > 0) {
            foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
                imagefilledellipse($im, $cx, $cy, $r * 2, $r * 2, $col);
            }
        }
    }

    private static function gradient(\GdImage $im, array $top, array $bottom): void
    {
        $h = imagesy($im);
        for ($y = 0; $y < $h; $y++) {
            $t = $y / max(1, $h - 1);
            $col = imagecolorallocate($im, (int) ($top[0] + ($bottom[0] - $top[0]) * $t), (int) ($top[1] + ($bottom[1] - $top[1]) * $t), (int) ($top[2] + ($bottom[2] - $top[2]) * $t));
            imageline($im, 0, $y, imagesx($im) - 1, $y, $col);
        }
    }

    /** ৮০০×৮০০ পণ্যের ছবি: হালকা পটভূমি + ছায়া + যন্ত্রের নকশা */
    private function drawProduct(string $kind, int $v): \GdImage
    {
        $im = imagecreatetruecolor(800, 800);
        imagealphablending($im, true);
        $bgs = [[242, 245, 250], [246, 243, 238], [240, 246, 243], [245, 241, 248], [243, 244, 246], [248, 242, 242]];
        $bg = $bgs[$v % count($bgs)];
        self::gradient($im, self::shade($bg, 8), self::shade($bg, -10));
        imagefilledellipse($im, 400, 640, 560, 70, self::c($im, [0, 0, 0], 105));
        $this->device($im, $kind, self::BODY[$v % count(self::BODY)], 400, 400, 1.0);

        return $im;
    }

    /** ১৪০০×৮০০ ব্যানার: গাঢ় গ্রেডিয়েন্ট + ডানে বড় যন্ত্র + আলোর বৃত্ত */
    private function drawBanner(string $kind, array $a, array $b, int $i): \GdImage
    {
        $im = imagecreatetruecolor(1400, 800);
        imagealphablending($im, true);
        self::gradient($im, $a, $b);
        imagefilledellipse($im, 1020, 380, 760, 760, self::c($im, [255, 255, 255], 112));
        imagefilledellipse($im, 1020, 380, 520, 520, self::c($im, [255, 255, 255], 116));
        for ($k = 0; $k < 40; $k++) {
            $x = mt_rand(0, 1400);
            $y = mt_rand(0, 800);
            imagefilledellipse($im, $x, $y, 4, 4, self::c($im, [255, 255, 255], 90));
        }
        imagefilledellipse($im, 1020, 650, 620, 60, self::c($im, [0, 0, 0], 90));
        $this->device($im, $kind, self::BODY[$i === 1 ? 2 : 1], 1020, 400, 1.15);

        return $im;
    }

    /** যন্ত্রের নকশা: (cx, cy) কেন্দ্র, s = মাপ */
    private function device(\GdImage $im, string $kind, array $body, int $cx, int $cy, float $s): void
    {
        $B = self::c($im, $body);
        $D = self::c($im, self::shade($body, -28));
        $L = self::c($im, self::shade($body, 34));
        $K = self::c($im, [22, 24, 30]);
        $scr = self::c($im, [38, 92, 190]);
        $scr2 = self::c($im, [92, 170, 240]);
        $W = self::c($im, [255, 255, 255]);
        $acc = self::c($im, [235, 120, 40]);
        $grn = self::c($im, [40, 170, 110]);
        $p = fn (float $x) => (int) round($x * $s);
        $R = fn (int $x1, int $y1, int $x2, int $y2, int $r, int $col) => self::rrect($im, $cx + $p($x1), $cy + $p($y1), $cx + $p($x2), $cy + $p($y2), $p($r), $col);
        $screen = function (int $x1, int $y1, int $x2, int $y2) use ($im, $cx, $cy, $p, $scr, $scr2) {
            imagefilledrectangle($im, $cx + $p($x1), $cy + $p($y1), $cx + $p($x2), $cy + $p($y2), $scr);
            imagefilledpolygon($im, [$cx + $p($x1), $cy + $p($y2), $cx + $p(($x1 + $x2) / 2), $cy + $p($y1), $cx + $p($x2), $cy + $p($y1), $cx + $p($x2), $cy + $p($y2)], $scr2);
        };

        switch ($kind) {
            case 'laptop':
                $R(-230, -200, 230, 110, 18, $D);
                $screen(-210, -182, 210, 92);
                imagefilledpolygon($im, [$cx + $p(-270), $cy + $p(118), $cx + $p(270), $cy + $p(118), $cx + $p(300), $cy + $p(170), $cx + $p(-300), $cy + $p(170)], $B);
                imagefilledrectangle($im, $cx + $p(-300), $cy + $p(170), $cx + $p(300), $cy + $p(184), $D);
                imagefilledrectangle($im, $cx + $p(-60), $cy + $p(150), $cx + $p(60), $cy + $p(166), $L);
                break;
            case 'desktop':
                $R(-150, -230, 70, 230, 14, $B);
                imagefilledrectangle($im, $cx + $p(-130), $cy + $p(-200), $cx + $p(50), $cy + $p(-150), $D);
                for ($k = 0; $k < 3; $k++) {
                    imagefilledellipse($im, $cx + $p(-40), $cy + $p(-80 + $k * 90), $p(70), $p(70), $K);
                    imagefilledellipse($im, $cx + $p(-40), $cy + $p(-80 + $k * 90), $p(56), $p(56), self::c($im, [80, 160, 255], 40));
                }
                imagefilledellipse($im, $cx + $p(40), $cy + $p(-120), $p(14), $p(14), $grn);
                $R(110, -60, 300, 210, 10, $K);
                $R(118, -52, 292, 202, 6, $L);
                break;
            case 'monitor':
                $R(-280, -220, 280, 110, 14, $K);
                $screen(-262, -202, 262, 92);
                imagefilledrectangle($im, $cx + $p(-26), $cy + $p(110), $cx + $p(26), $cy + $p(190), $D);
                $R(-130, 186, 130, 210, 12, $B);
                break;
            case 'cpu':
                $R(-170, -170, 170, 170, 18, self::c($im, [42, 110, 70]));
                for ($k = -150; $k <= 150; $k += 30) {
                    foreach ([[-190, $k, -170, $k + 10], [170, $k, 190, $k + 10], [$k, -190, $k + 10, -170], [$k, 170, $k + 10, 190]] as [$a1, $b1, $a2, $b2]) {
                        imagefilledrectangle($im, $cx + $p($a1), $cy + $p($b1), $cx + $p($a2), $cy + $p($b2), self::c($im, [212, 170, 60]));
                    }
                }
                $R(-120, -120, 120, 120, 14, $L);
                $R(-100, -100, 100, 100, 10, $B);
                break;
            case 'gpu':
                $R(-300, -120, 300, 110, 20, $K);
                $R(-290, -110, 290, 100, 16, $B);
                foreach ([-170, 0, 170] as $fx) {
                    imagefilledellipse($im, $cx + $p($fx), $cy + $p(-5), $p(150), $p(150), $K);
                    imagefilledellipse($im, $cx + $p($fx), $cy + $p(-5), $p(130), $p(130), $D);
                    for ($k = 0; $k < 7; $k++) {
                        $ang = $k * M_PI * 2 / 7;
                        imageline($im, $cx + $p($fx), $cy + $p(-5), $cx + $p($fx + cos($ang) * 60), $cy + $p(-5 + sin($ang) * 60), $L);
                    }
                    imagefilledellipse($im, $cx + $p($fx), $cy + $p(-5), $p(36), $p(36), $K);
                }
                imagefilledrectangle($im, $cx + $p(-220), $cy + $p(110), $cx + $p(120), $cy + $p(130), self::c($im, [212, 170, 60]));
                break;
            case 'ram':
                foreach ([-60, 60] as $dy) {
                    $R(-300, -60 + $dy, 300, 20 + $dy, 6, self::c($im, [36, 120, 80]));
                    $R(-280, -80 + $dy, 280, -10 + $dy, 8, $B);
                    for ($k = -260; $k <= 220; $k += 80) {
                        imagefilledrectangle($im, $cx + $p($k), $cy + $p(-40 + $dy), $cx + $p($k + 56), $cy + $p(10 + $dy), $K);
                    }
                    imagefilledrectangle($im, $cx + $p(-290), $cy + $p(20 + $dy), $cx + $p(290), $cy + $p(30 + $dy), self::c($im, [212, 170, 60]));
                }
                break;
            case 'board':
                $R(-230, -230, 230, 230, 10, self::c($im, [28, 60, 52]));
                $R(-170, -170, -30, -30, 6, $L);
                $R(-150, -150, -50, -50, 4, $B);
                foreach ([20, 50, 80, 110] as $x) {
                    imagefilledrectangle($im, $cx + $p($x), $cy + $p(-200), $cx + $p($x + 14), $cy + $p(-20), $K);
                }
                foreach ([40, 110] as $y) {
                    imagefilledrectangle($im, $cx + $p(-190), $cy + $p($y), $cx + $p(150), $cy + $p($y + 20), $K);
                }
                imagefilledrectangle($im, $cx + $p(160), $cy + $p(-200), $cx + $p(210), $cy + $p(-60), $D);
                break;
            case 'psu':
                $R(-200, -160, 200, 160, 14, $B);
                imagefilledellipse($im, $cx, $cy, $p(240), $p(240), $K);
                for ($r = 220; $r > 20; $r -= 40) {
                    imageellipse($im, $cx, $cy, $p($r), $p($r), $L);
                }
                imageline($im, $cx + $p(-110), $cy, $cx + $p(110), $cy, $L);
                imageline($im, $cx, $cy + $p(-110), $cx, $cy + $p(110), $L);
                break;
            case 'ssd':
                $R(-300, -70, 300, 70, 8, self::c($im, [24, 60, 48]));
                $R(-200, -50, 40, 50, 6, $B);
                $R(70, -45, 190, 45, 6, $K);
                imagefilledrectangle($im, $cx + $p(280), $cy + $p(-60), $cx + $p(300), $cy + $p(60), self::c($im, [212, 170, 60]));
                imagefilledellipse($im, $cx + $p(-275), $cy, $p(24), $p(24), $L);
                break;
            case 'hdd':
                $R(-170, -230, 170, 230, 24, $B);
                $R(-150, -210, 150, 210, 18, $D);
                imagefilledellipse($im, $cx, $cy + $p(-20), $p(240), $p(240), $L);
                imagefilledellipse($im, $cx, $cy + $p(-20), $p(60), $p(60), $D);
                imagefilledellipse($im, $cx + $p(100), $cy + $p(170), $p(16), $p(16), $acc);
                break;
            case 'usb':
                $R(-220, -60, 150, 60, 26, $B);
                $R(150, -40, 270, 40, 6, $L);
                imagefilledrectangle($im, $cx + $p(185), $cy + $p(-20), $cx + $p(205), $cy + $p(0), $K);
                imagefilledrectangle($im, $cx + $p(225), $cy + $p(-20), $cx + $p(245), $cy + $p(0), $K);
                imagefilledellipse($im, $cx + $p(-180), $cy, $p(30), $p(30), $D);
                break;
            case 'keyboard':
                $R(-320, -120, 320, 120, 20, $K);
                $R(-306, -106, 306, 106, 14, $B);
                for ($r = 0; $r < 4; $r++) {
                    for ($k = 0; $k < 13; $k++) {
                        $x = -290 + $k * 45;
                        $y = -92 + $r * 46;
                        $R($x, $y, $x + 38, $y + 38, 5, $L);
                    }
                }
                $R(-160, 92 - 2, 160, 98, 3, $L);
                break;
            case 'mouse':
                imagefilledellipse($im, $cx, $cy, $p(260), $p(400), $K);
                imagefilledellipse($im, $cx, $cy, $p(240), $p(380), $B);
                imageline($im, $cx, $cy + $p(-190), $cx, $cy + $p(-40), $D);
                $R(-12, -150, 12, -90, 10, $K);
                break;
            case 'headset':
                imagesetthickness($im, max(1, $p(34)));
                imagearc($im, $cx, $cy + $p(20), $p(400), $p(400), 190, 350, $B);
                imagesetthickness($im, 1);
                foreach ([-195, 195] as $x) {
                    $R($x - 55, -10, $x + 55, 170, 40, $K);
                    $R($x - 42, 4, $x + 42, 156, 32, $B);
                }
                break;
            case 'speaker':
                foreach ([-170, 170] as $x) {
                    $R($x - 110, -200, $x + 110, 200, 16, $B);
                    imagefilledellipse($im, $cx + $p($x), $cy + $p(-100), $p(110), $p(110), $K);
                    imagefilledellipse($im, $cx + $p($x), $cy + $p(70), $p(170), $p(170), $K);
                    imagefilledellipse($im, $cx + $p($x), $cy + $p(70), $p(70), $p(70), $D);
                }
                break;
            case 'webcam':
                $R(-200, -90, 200, 90, 60, $K);
                imagefilledellipse($im, $cx, $cy, $p(140), $p(140), $D);
                imagefilledellipse($im, $cx, $cy, $p(90), $p(90), $scr);
                imagefilledellipse($im, $cx + $p(-15), $cy + $p(-15), $p(26), $p(26), $scr2);
                imagefilledellipse($im, $cx + $p(140), $cy, $p(16), $p(16), $grn);
                $R(-60, 90, 60, 200, 10, $D);
                break;
            case 'bag':
                $R(-200, -200, 200, 250, 60, $B);
                $R(-150, 40, 150, 220, 30, $D);
                imagesetthickness($im, max(1, $p(20)));
                imagearc($im, $cx, $cy + $p(-200), $p(160), $p(120), 180, 360, $K);
                imagesetthickness($im, 1);
                imagefilledrectangle($im, $cx + $p(-150), $cy + $p(120), $cx + $p(150), $cy + $p(130), $K);
                break;
            case 'cable':
                imagesetthickness($im, max(1, $p(18)));
                imagearc($im, $cx, $cy, $p(380), $p(300), 20, 340, $K);
                imagesetthickness($im, 1);
                $R(160, -150, 280, -70, 12, $B);
                $R(160, 70, 280, 150, 12, $B);
                imagefilledrectangle($im, $cx + $p(280), $cy + $p(-130), $cx + $p(320), $cy + $p(-90), $L);
                imagefilledrectangle($im, $cx + $p(280), $cy + $p(90), $cx + $p(320), $cy + $p(130), $L);
                break;
            case 'router':
                foreach ([-170, -60, 60, 170] as $x) {
                    imagefilledpolygon($im, [$cx + $p($x - 12), $cy + $p(20), $cx + $p($x + 12), $cy + $p(20), $cx + $p($x + 8), $cy + $p(-230), $cx + $p($x - 8), $cy + $p(-230)], $K);
                }
                $R(-280, 0, 280, 130, 30, $B);
                for ($k = 0; $k < 6; $k++) {
                    imagefilledellipse($im, $cx + $p(-170 + $k * 50), $cy + $p(70), $p(16), $p(16), $k < 4 ? $grn : $acc);
                }
                break;
            case 'switch':
                $R(-300, -70, 300, 70, 10, $B);
                for ($k = 0; $k < 8; $k++) {
                    $R(-260 + $k * 62, -30, -214 + $k * 62, 30, 4, $K);
                    imagefilledellipse($im, $cx + $p(-237 + $k * 62), $cy + $p(-50), $p(10), $p(10), $grn);
                }
                break;
            case 'printer':
                $R(-150, -230, 150, -60, 6, $W);
                $R(-260, -90, 260, 140, 26, $B);
                $R(-200, 140, 200, 220, 10, $D);
                $R(-160, 120, 160, 190, 4, $W);
                imagefilledrectangle($im, $cx + $p(150), $cy + $p(-50), $cx + $p(230), $cy + $p(-20), $K);
                imagefilledellipse($im, $cx + $p(210), $cy + $p(20), $p(20), $p(20), $grn);
                break;
            case 'ups':
                $R(-130, -230, 130, 230, 18, $K);
                $R(-110, -210, 110, 210, 12, $B);
                $R(-70, -160, 70, -70, 8, $scr);
                imagefilledellipse($im, $cx, $cy + $p(40), $p(80), $p(80), $D);
                imagefilledellipse($im, $cx, $cy + $p(40), $p(40), $p(40), $grn);
                break;
            case 'ink':
                foreach ([[-150, [30, 30, 30]], [-50, [0, 170, 220]], [50, [220, 40, 140]], [150, [250, 210, 30]]] as [$x, $col]) {
                    $R($x - 40, -160, $x + 40, 200, 16, self::c($im, $col));
                    $R($x - 20, -200, $x + 20, -160, 6, $K);
                    $R($x - 30, -60, $x + 30, 100, 8, $W);
                }
                break;
        }
    }

    // ---------- ক্যাটাগরি, পণ্য ----------
    protected function categories(): array
    {
        $parents = [];
        $children = [];
        foreach (static::PARENTS as $i => [$slug, $en, $bn, $color, $kind]) {
            $p = Category::where('slug', $slug)->first() ?? Category::create([
                'slug' => $slug, 'name' => ['en' => $en, 'bn' => $bn], 'image' => $this->pic($kind, $i),
                'tile_color' => $color, 'sort' => $i, 'is_active' => true, 'show_on_home' => true,
            ]);
            if ($p->wasRecentlyCreated) {
                DemoRecord::tag($p);
            }
            $parents[$slug] = $p;
            foreach (static::CHILDREN[$slug] as $j => [$cslug, $cen, $cbn, $ckind, $months, $serial, $items]) {
                $c = Category::where('slug', $cslug)->first() ?? Category::create([
                    'parent_id' => $p->id, 'slug' => $cslug, 'name' => ['en' => $cen, 'bn' => $cbn],
                    'image' => $this->pic($ckind, $j + 1), 'tile_color' => $color, 'sort' => $j, 'is_active' => true, 'show_on_home' => false,
                ]);
                if ($c->wasRecentlyCreated) {
                    DemoRecord::tag($c);
                }
                $children[] = ['model' => $c, 'kind' => $ckind, 'months' => $months, 'serial' => $serial, 'items' => $items];
            }
        }

        return [$parents, $children];
    }

    protected function products(array $children): array
    {
        $all = [];
        $serialsOn = Modules::enabled(Serials::MODULE);
        foreach ($children as $c) {
            foreach ($c['items'] as $i => $item) {
                [$en, $price] = $item;
                $kind = $item[2] ?? $c['kind'];
                $sku = 'PC-'.str_pad((string) ++$this->sku, 4, '0', STR_PAD_LEFT);
                if (Product::where('sku', $sku)->exists()) {
                    continue;
                }
                $sale = mt_rand(1, 100) <= 25 ? (int) (round($price * mt_rand(92, 97) / 100 / 50) * 50) : null;
                $roll = mt_rand(1, 100);
                $big = $price >= 10000;
                $stock = $this->openingStock($roll, $big);
                $months = (int) $c['months'];
                $bn = $en; // মডেলের নাম বাংলায়ও একই থাকে
                $wEn = $months ? ($months >= 12 ? ($months / 12).' year'.($months > 12 ? 's' : '') : $months.' months').' warranty' : 'No warranty';
                $wBn = $months ? ($months >= 12 ? ($months / 12).' বছরের' : $months.' মাসের').' ওয়ারেন্টি' : 'ওয়ারেন্টি নেই';

                $p = Product::create([
                    'category_id' => $c['model']->id,
                    'name' => ['en' => $en, 'bn' => $bn],
                    'slug' => Str::slug($en).'-'.Str::lower(Str::random(4)),
                    'sku' => $sku,
                    'barcode' => '29'.str_pad((string) (1000000000 + $this->sku), 11, '0', STR_PAD_LEFT),
                    'short_description' => [
                        'en' => "Brand new {$en} — {$wEn}. Cash on delivery all over Bangladesh.",
                        'bn' => "একদম নতুন {$en} — {$wBn}। সারা বাংলাদেশে ক্যাশ অন ডেলিভারি।",
                    ],
                    'description' => [
                        'en' => "<p><strong>{$en}</strong> from {$this->shop()}.</p><ul><li>100% original, sealed box</li><li>{$wEn}".($c['serial'] ? ' (by serial number)' : '').'</li><li>Free setup and testing before delivery</li><li>Cash on delivery or EMI on cards</li></ul>',
                        'bn' => "<p>{$this->shop()}-এর <strong>{$en}</strong>।</p><ul><li>১০০% অরিজিনাল, সিল করা বক্স</li><li>{$wBn}".($c['serial'] ? ' (সিরিয়াল নম্বর দিয়ে)' : '').'</li><li>ডেলিভারির আগে সেটআপ আর টেস্ট ফ্রি</li><li>ক্যাশ অন ডেলিভারি বা কার্ডে কিস্তি</li></ul>',
                    ],
                    'price' => $price,
                    'sale_price' => $sale,
                    'cost_price' => round(($sale ?? $price) * ($big ? 0.9 : 0.75), 2),
                    'stock' => $stock,
                    'reorder_level' => $big ? 2 : 8,
                    'unit' => 'pcs',
                    'has_variants' => false,
                    'track_serial' => $serialsOn && $c['serial'],
                    'warranty_months' => $months ?: null,
                    'warranty_type' => $months ? ($c['serial'] && $big ? 'brand' : 'shop') : null,
                    'supplier_warranty_months' => $months ?: null,
                    'weight_grams' => $big ? mt_rand(1500, 6000) : mt_rand(80, 900),
                    'is_featured' => mt_rand(1, 100) <= 12,
                    'status' => Product::STATUS_ACTIVE,
                    'sort' => $i,
                    'created_at' => now()->subDays(mt_rand(1, 90)),
                ]);
                $v = mt_rand(0, 99);
                $p->images()->create(['path' => $this->pic($kind, $v), 'alt' => $en, 'sort' => 0]);
                $p->images()->create(['path' => $this->pic($kind, $v + 1), 'alt' => $en, 'sort' => 1]);
                $all[] = $p;
            }
        }
        DemoRecord::tag($all);

        return $all;
    }

    /** শুরুর স্টক (ShowroomDemoSeeder-এ ০: স্টক আসে কেনা থেকে) */
    protected function openingStock(int $roll, bool $big): int
    {
        return $roll <= 5 ? 0 : ($big ? mt_rand(2, 9) : ($roll <= 12 ? mt_rand(1, 4) : mt_rand(12, 60)));
    }

    protected function banners(): void
    {
        $rows = [
            [Banner::POSITION_HERO, 0, null, ['New arrivals', 'নতুন এসেছে'], ["Latest Laptops\nfor Work & Study", "কাজ আর পড়ার জন্য\nনতুন ল্যাপটপ"], ["Original products with official warranty,\nfree setup before delivery", "অফিসিয়াল ওয়ারেন্টিসহ অরিজিনাল পণ্য,\nডেলিভারির আগে সেটআপ ফ্রি"], ['Shop Laptops', 'ল্যাপটপ দেখুন'], null, '/category/laptops', 0],
            [Banner::POSITION_HERO, 1, null, ['Gaming zone', 'গেমিং জোন'], ["High Refresh\nGaming Monitors", "হাই রিফ্রেশ\nগেমিং মনিটর"], ["165Hz and QHD screens\nfor smooth gaming", "স্মুথ গেমিংয়ের জন্য\n১৬৫Hz আর QHD স্ক্রিন"], ['Shop Now', 'এখনই কিনুন'], null, '/category/gaming-monitors', 1],
            [Banner::POSITION_HERO, 2, null, ['Build your PC', 'নিজের পিসি বানান'], ["Graphics Cards\n& Components", "গ্রাফিক্স কার্ড\nও কম্পোনেন্ট"], ["We build and test your PC for free", "আপনার পিসি আমরা ফ্রিতে বানিয়ে টেস্ট করে দিই"], ['View Parts', 'পার্টস দেখুন'], null, '/category/pc-components', 2],
            [Banner::POSITION_PROMO, 0, '#E8F0FE', ['Accessories', 'এক্সেসরিজ'], ["Keyboard, Mouse\n& Headphones", "কিবোর্ড, মাউস\nও হেডফোন"], null, ['Shop Now', 'এখনই কিনুন'], null, '/category/accessories', 'keyboard'],
            [Banner::POSITION_PROMO, 1, '#EAF2EC', ['Fast storage', 'দ্রুত স্টোরেজ'], ['NVMe SSD', 'NVMe এসএসডি'], null, ['Shop Now', 'এখনই কিনুন'], ["Save\nup to 8%", "সাশ্রয়\n৮% পর্যন্ত"], '/category/ssd', 'ssd'],
        ];
        $t = fn (?array $v) => $v ? ['en' => $v[0], 'bn' => $v[1]] : null;
        foreach ($rows as [$pos, $sort, $bg, $kicker, $title, $sub, $btn, $badge, $link, $img]) {
            DemoRecord::tag(Banner::create([
                'position' => $pos, 'sort' => $sort, 'is_active' => true, 'bg_color' => $bg,
                'kicker' => $t($kicker), 'title' => $t($title), 'subtitle' => $t($sub), 'button_text' => $t($btn), 'badge_text' => $t($badge),
                'link' => $link, 'image' => is_int($img) ? $this->pic('banner', $img) : $this->pic($img, 3),
            ]));
        }
    }

    /** শোরুমে ল্যান্ডিং পেজের ডেমো নেই */
    protected function landingPages(array $products): array
    {
        return [];
    }

    protected function coupons(): array
    {
        $out = [];
        foreach ([['TECH5', 'percent', 5, 3000, 2000], ['SAVE500', 'fixed', 500, 20000, null]] as [$code, $type, $value, $min, $max]) {
            $c = \App\Models\Coupon::create(['code' => $code, 'type' => $type, 'value' => $value, 'min_order' => $min, 'max_discount' => $max, 'is_active' => true]);
            DemoRecord::tag($c);
            $out[] = $c;
        }

        return $out;
    }

    protected function lineCount(): int
    {
        return mt_rand(1, 100) <= 70 ? 1 : 2;
    }

    protected function lineQty(Product $p): float|int
    {
        return (float) $p->price >= 10000 ? 1 : (mt_rand(1, 100) <= 75 ? 1 : 2);
    }

    // ---------- সিরিয়াল, POS, ক্লেইম ----------
    protected function afterSeed(): void
    {
        $serialsOn = Modules::enabled(Serials::MODULE);
        $wh = app(StockService::class)->defaultWarehouse()->id;
        $tracked = Product::whereIn('id', DemoRecord::idsOf(Product::class))->where('track_serial', true)->get()->keyBy('id');
        $suppliers = $this->suppliers();

        if ($serialsOn && $tracked->isNotEmpty()) {
            // অনলাইন অর্ডারে বিক্রি হওয়া পিস (Shipped/Delivered) — ডেলিভারির দিন থেকে ওয়ারেন্টি
            $items = OrderItem::whereIn('order_id', DemoRecord::idsOf(Order::class))->whereIn('product_id', $tracked->keys())
                ->with('order')->get();
            $sold = [];
            foreach ($items as $it) {
                $o = $it->order;
                if (! $o || ! in_array($o->status, [Order::SHIPPED, Order::DELIVERED], true)) {
                    continue;
                }
                $p = $tracked[$it->product_id];
                for ($q = 0; $q < (int) round((float) $it->qty); $q++) {
                    $start = $o->delivered_at ? CarbonImmutable::parse($o->delivered_at)->startOfDay() : null;
                    $sold[] = ProductSerial::create([
                        'product_id' => $p->id, 'serial' => $this->serialFor($p), 'warehouse_id' => $wh, 'status' => ProductSerial::SOLD,
                        'supplier_id' => $suppliers[$p->id % count($suppliers)]->id, 'unit_cost' => $p->cost_price,
                        'supplier_warranty_until' => $p->supplier_warranty_months ? CarbonImmutable::parse($o->created_at)->subDays(10)->addMonths($p->supplier_warranty_months)->toDateString() : null,
                        'order_id' => $o->id, 'order_item_id' => $it->id, 'customer_id' => $o->customer_id, 'sold_at' => $o->shipped_at ?? $o->created_at,
                        'warranty_months' => $p->warranty_months, 'warranty_starts' => $start?->toDateString(),
                        'warranty_until' => $start && $p->warranty_months ? $start->addMonths($p->warranty_months)->toDateString() : null,
                    ]);
                }
            }
            // দোকানে থাকা পিস: স্টকের সমান
            foreach ($tracked as $p) {
                for ($q = 0; $q < (int) $p->stock; $q++) {
                    ProductSerial::create([
                        'product_id' => $p->id, 'serial' => $this->serialFor($p), 'warehouse_id' => $wh, 'status' => ProductSerial::IN_STOCK,
                        'supplier_id' => $suppliers[$p->id % count($suppliers)]->id, 'unit_cost' => $p->cost_price,
                        'supplier_warranty_until' => $p->supplier_warranty_months ? now()->subDays(mt_rand(5, 40))->addMonths($p->supplier_warranty_months)->toDateString() : null,
                        'warranty_months' => $p->warranty_months, 'created_at' => now()->subDays(mt_rand(5, 40)),
                    ]);
                }
            }
        }

        $this->posSales($tracked, $serialsOn);

        if ($serialsOn) {
            $this->claims($suppliers);
            DemoRecord::tag(ProductSerial::whereIn('product_id', $tracked->keys())->get(['id']));
        }
    }

    /** ব্র্যান্ডের মতো দেখতে সিরিয়াল (যেমন 5CG3241KQ7) — একই পণ্যে কখনো দুবার নয় */
    protected function serialFor(Product $p): string
    {
        $prefix = ['5CG', 'PF4', 'R9N', 'S1Z', 'K8M', 'NXA', 'CN0', 'TW2'][$p->id % 8];
        do {
            $code = $prefix.mt_rand(2, 4).str_pad((string) mt_rand(1, 52), 2, '0', STR_PAD_LEFT).strtoupper(Str::random(4));
            $code = strtr($code, ['O' => '0', 'I' => '1']);
        } while (ProductSerial::where('product_id', $p->id)->where('serial', $code)->exists());

        return $code;
    }

    /** @return Supplier[] */
    protected function suppliers(): array
    {
        $out = [];
        foreach (self::SUPPLIERS as $i => [$name, $contact, $address]) {
            $s = Supplier::create(['name' => $name, 'contact_person' => $contact, 'phone' => '0171100'.str_pad((string) (2001 + $i), 4, '0', STR_PAD_LEFT), 'address' => $address]);
            DemoRecord::tag($s);
            $out[] = $s;
        }

        return $out;
    }

    /** গত ১৪ দিনের শোরুমের বিক্রি — আসল PosService দিয়ে (সিরিয়ালের পণ্যে পিস স্ক্যান করা) */
    private function posSales($tracked, bool $serialsOn): void
    {
        if (! Modules::enabled('pos')) {
            return;
        }
        $pos = app(PosService::class);
        $cashier = User::create(['name' => 'Demo Cashier Arif', 'email' => 'demo.cashier@example.com', 'password' => Hash::make(Str::random(40)), 'type' => User::TYPE_ADMIN, 'is_active' => false]);
        $cashier->assignRole(User::ROLE_CASHIER);
        DemoRecord::tag($cashier);
        $terminal = PosTerminal::create(['name' => 'Counter 1 (demo)', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        DemoRecord::tag($terminal);

        $products = Product::whereIn('id', DemoRecord::idsOf(Product::class))->where('stock', '>', 1)->get();
        if ($products->isEmpty()) {
            return;
        }
        $hadWalkIn = \App\Models\Customer::where('phone', PosService::WALK_IN_PHONE)->exists();
        $auth = auth();
        $auth->setUser($cashier);
        $days = $this->n(14);
        $orderIds = [];
        for ($d = $days; $d >= 1; $d--) {
            $day = CarbonImmutable::now()->subDays($d);
            $session = $pos->openSession($terminal, $cashier, 5000);
            DemoRecord::tag($session);
            $ids = [];
            for ($k = 0, $n = $this->n(mt_rand(3, 7)); $k < $n; $k++) {
                $items = [];
                foreach ($products->random(min($products->count(), mt_rand(1, 3))) as $p) {
                    if ((float) $p->fresh()->stock < 1) {
                        continue;
                    }
                    $line = ['product_id' => $p->id, 'qty' => 1];
                    if ($serialsOn && isset($tracked[$p->id])) {
                        $code = ProductSerial::where('product_id', $p->id)->where('status', ProductSerial::IN_STOCK)->value('serial');
                        if (! $code) {
                            continue;
                        }
                        $line['serials'] = [$code];
                    }
                    $items[] = $line;
                }
                if (! $items) {
                    continue;
                }
                $quote = $pos->quote($session, $items);
                if ($quote['errors'] || ! $quote['lines']) {
                    continue;
                }
                $total = (float) $quote['total'];
                $roll = mt_rand(1, 100);
                $method = $roll <= 55 ? 'cash' : ($roll <= 80 ? 'bkash' : 'card');
                try {
                    $order = $pos->checkout($session, ['items' => $items, 'payments' => [['method' => $method, 'amount' => $total]]], $cashier);
                } catch (\Throwable) {
                    continue;
                }
                $ids[] = $order->id;
            }
            $counted = (float) $pos->summary($session)['expected'];
            $pos->closeSession($session, $counted, 'Demo shift');

            $open = $day->setTime(10, 0);
            foreach ($ids as $i => $id) {
                $at = $open->addMinutes((int) (($i + 1) * 600 / (count($ids) + 1)));
                Order::whereKey($id)->update(['created_at' => $at, 'updated_at' => $at]);
                Order::whereKey($id)->whereNotNull('confirmed_at')->update(['confirmed_at' => $at]);
                Order::whereKey($id)->whereNotNull('delivered_at')->update(['delivered_at' => $at]);
                OrderPayment::where('order_id', $id)->update(['created_at' => $at, 'updated_at' => $at]);
                DB::table('order_items')->where('order_id', $id)->update(['created_at' => $at, 'updated_at' => $at]);
                // ওয়ারেন্টি বিক্রির দিন থেকে
                ProductSerial::where('order_id', $id)->get()->each(fn (ProductSerial $s) => $s->update([
                    'sold_at' => $at, 'warranty_starts' => $at->toDateString(),
                    'warranty_until' => $s->warranty_months ? $at->startOfDay()->addMonths($s->warranty_months)->toDateString() : null,
                ]));
            }
            PosSession::whereKey($session->id)->update(['opened_at' => $open, 'closed_at' => $day->setTime(20, 30), 'created_at' => $open, 'updated_at' => $day->setTime(20, 30)]);
            $orderIds = array_merge($orderIds, $ids);
        }
        DemoRecord::tag(Order::whereIn('id', $orderIds)->get(['id']));
        $walkIn = \App\Models\Customer::where('phone', PosService::WALK_IN_PHONE)->first();
        if ($walkIn && ! $hadWalkIn) {
            DemoRecord::tag($walkIn);
        }
        $auth->forgetUser();
        $this->command?->info('POS: '.count($orderIds).' showroom sales over '.$days.' days.');
    }

    /** কয়েকটা ওয়ারেন্টি ক্লেইম — বিভিন্ন ধাপে (SMS যায় না: ডেমো কাস্টমার) */
    private function claims(array $suppliers): void
    {
        $w = app(Warranty::class);
        $admin = User::role(User::ROLE_SUPER_ADMIN)->first();
        $pieces = ProductSerial::where('status', ProductSerial::SOLD)->whereNotNull('warranty_until')
            ->whereIn('product_id', DemoRecord::idsOf(Product::class))->inRandomOrder()->limit($this->n(7))->get();
        $problems = ['Does not turn on after 2 weeks.', 'Screen has a line of dead pixels.', 'Fan makes a loud noise.', 'Keyboard: some keys not working.',
            'Restarts by itself while gaming.', 'Not detected by the computer.', 'Battery drains very fast.'];
        $ids = [];
        foreach ($pieces as $i => $s) {
            try {
                $c = $w->open($s, null, ['problem' => $problems[$i % count($problems)]], $admin);
                match ($i % 6) {
                    0 => null,
                    1 => $w->checking($c, $admin),
                    2 => $w->toSupplier($w->checking($c, $admin), $suppliers[$i % count($suppliers)]->id, $admin),
                    3 => $w->resolve($w->checking($c, $admin), 'repaired', 0, 'Replaced the faulty part.', $admin),
                    4 => $w->deliver($w->resolve($w->checking($c, $admin), 'repaired', 0, 'Cleaned and fixed the connector.', $admin), null, $admin),
                    default => $w->cancel($c, 'Customer will come later.', $admin),
                };
                $ids[] = $c->id;
            } catch (\Throwable $e) {
                $this->command?->warn('Claim skipped: '.$e->getMessage());
            }
        }
        DemoRecord::tag(WarrantyClaim::whereIn('id', $ids)->get(['id']));
    }
}
