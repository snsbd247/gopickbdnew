<?php

namespace Database\Seeders;

use App\Models\Banner;
use App\Models\DemoRecord;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\PosSession;
use App\Models\PosTerminal;
use App\Models\Product;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Pos\PosService;
use App\Support\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * মুদি দোকানের পুরো ডেমো (plan.md §১৪.ঙ) — LiveDemoSeeder-এর একই ব্যবস্থা, শুধু ক্যাটালগ আলাদা:
 * ৮টা মূল + ২৯টা সাব-ক্যাটাগরি, ১৭৩টা পণ্য (চাল/ডাল/সবজি/মাছ-মাংস কেজিতে), অনলাইন অর্ডার,
 * আর গত ২১ দিনের POS বিক্রি (আসল PosService দিয়ে — স্টক, হিসাব, শিফট সব মেলে)।
 *
 * - সব রেকর্ড `demo_records`-এ → `php artisan demo:purge --force` এক কমান্ডে মোছে।
 * - কোনো SMS/কুরিয়ার/বাইরের API কল হয় না।
 *
 * চালানো: php artisan db:seed --class=GroceryDemoSeeder --force
 */
class GroceryDemoSeeder extends LiveDemoSeeder
{
    /** মূল ক্যাটাগরি: [slug, en, bn, টাইল রং, (ব্যবহার হয় না), দাম, ভ্যারিয়েন্ট] */
    protected const PARENTS = [
        ['rice-dal-flour', 'Rice, Dal & Flour', 'চাল, ডাল ও আটা', '#FFF4DC', 'rice', [0, 0], null],
        ['fresh-vegetables', 'Fresh Vegetables', 'তাজা সবজি', '#E6F4E2', 'veg', [0, 0], null],
        ['fish-meat', 'Fish & Meat', 'মাছ ও মাংস', '#FCE8E6', 'fish', [0, 0], null],
        ['oil-spices', 'Oil, Spices & Salt', 'তেল, মসলা ও লবণ', '#FFEFD9', 'oil', [0, 0], null],
        ['eggs-dairy-bakery', 'Eggs, Dairy & Bakery', 'ডিম, দুধ ও বেকারি', '#FFF8E8', 'dairy', [0, 0], null],
        ['snacks-beverages', 'Snacks & Beverages', 'স্ন্যাকস ও পানীয়', '#F3E8FA', 'snacks', [0, 0], null],
        ['personal-care', 'Personal Care', 'ব্যক্তিগত যত্ন', '#E8F1FC', 'care', [0, 0], null],
        ['household-cleaning', 'Household & Cleaning', 'ঘর পরিষ্কার', '#E4F5F4', 'clean', [0, 0], null],
    ];

    /**
     * সাব-ক্যাটাগরি: parent => [[slug, en, bn, পণ্য], ...]
     * পণ্য: [en, bn, unit, ওজনে?, দাম (প্রতি একক)]; ওজনের পণ্যে ঐচ্ছিক [min, step]
     */
    protected const CHILDREN = [
        'rice-dal-flour' => [
            ['rice', 'Rice', 'চাল', [
                ['Miniket Rice', 'মিনিকেট চাল', 'kg', true, 78], ['Nazirshail Rice', 'নাজিরশাইল চাল', 'kg', true, 86], ['BR-28 Rice', 'বিআর-২৮ চাল', 'kg', true, 64],
                ['Chinigura Rice', 'চিনিগুঁড়া চাল', 'kg', true, 145], ['Basmati Rice', 'বাসমতি চাল', 'kg', true, 260], ['Atop Rice', 'আতপ চাল', 'kg', true, 70],
                ['Kalijira Rice', 'কালিজিরা চাল', 'kg', true, 150], ['Miniket Rice 25kg Bag', 'মিনিকেট চাল ২৫ কেজি বস্তা', 'pcs', false, 1890],
            ]],
            ['dal', 'Dal & Lentils', 'ডাল', [
                ['Masur Dal (Deshi)', 'দেশি মসুর ডাল', 'kg', true, 140], ['Masur Dal (Bold)', 'মোটা মসুর ডাল', 'kg', true, 110], ['Mug Dal', 'মুগ ডাল', 'kg', true, 170],
                ['Chola (Chickpeas)', 'ছোলা', 'kg', true, 120], ['Mashkalai Dal', 'মাসকলাই ডাল', 'kg', true, 165], ['Khesari Dal', 'খেসারি ডাল', 'kg', true, 95],
                ['Anchor Dal', 'অ্যাংকর ডাল', 'kg', true, 80],
            ]],
            ['atta-flour', 'Atta & Flour', 'আটা ও ময়দা', [
                ['Atta (Loose)', 'খোলা আটা', 'kg', true, 55], ['Packet Atta 2kg', 'প্যাকেট আটা ২ কেজি', 'pcs', false, 130], ['Maida 1kg', 'ময়দা ১ কেজি', 'pcs', false, 75],
                ['Suji 500g', 'সুজি ৫০০ গ্রাম', 'pcs', false, 50], ['Besan 500g', 'বেসন ৫০০ গ্রাম', 'pcs', false, 70], ['Corn Flour 250g', 'কর্ন ফ্লাওয়ার ২৫০ গ্রাম', 'pcs', false, 65],
            ]],
            ['sugar-salt', 'Sugar & Salt', 'চিনি ও লবণ', [
                ['Sugar (Loose)', 'খোলা চিনি', 'kg', true, 130], ['Packet Sugar 1kg', 'প্যাকেট চিনি ১ কেজি', 'pcs', false, 140], ['Iodised Salt 1kg', 'আয়োডিন লবণ ১ কেজি', 'pcs', false, 42],
                ['Brown Sugar 500g', 'লাল চিনি ৫০০ গ্রাম', 'pcs', false, 95], ['Rock Salt 500g', 'বিট লবণ ৫০০ গ্রাম', 'pcs', false, 60],
            ]],
        ],
        'fresh-vegetables' => [
            ['potato-onion', 'Potato, Onion & Garlic', 'আলু, পেঁয়াজ ও রসুন', [
                ['Potato (Diamond)', 'আলু (ডায়মন্ড)', 'kg', true, 45], ['Potato (Deshi)', 'দেশি আলু', 'kg', true, 60], ['Onion (Deshi)', 'দেশি পেঁয়াজ', 'kg', true, 85],
                ['Onion (Imported)', 'আমদানি পেঁয়াজ', 'kg', true, 70], ['Garlic (Deshi)', 'দেশি রসুন', 'kg', true, 220], ['Garlic (Imported)', 'আমদানি রসুন', 'kg', true, 200],
                ['Ginger', 'আদা', 'kg', true, 240],
            ]],
            ['vegetables', 'Vegetables', 'সবজি', [
                ['Tomato', 'টমেটো', 'kg', true, 80], ['Brinjal', 'বেগুন', 'kg', true, 70], ['Green Chilli', 'কাঁচা মরিচ', 'kg', true, 120, [0.1, 0.1]],
                ['Cucumber', 'শসা', 'kg', true, 60], ['Carrot', 'গাজর', 'kg', true, 90], ['Bitter Gourd', 'করলা', 'kg', true, 90],
                ['Pointed Gourd (Potol)', 'পটল', 'kg', true, 70], ['Okra (Dherosh)', 'ঢেঁড়স', 'kg', true, 75], ['Cauliflower', 'ফুলকপি', 'pcs', false, 45],
                ['Cabbage', 'বাঁধাকপি', 'pcs', false, 40], ['Bottle Gourd (Lau)', 'লাউ', 'pcs', false, 60], ['Pumpkin', 'মিষ্টি কুমড়া', 'kg', true, 50],
            ]],
            ['leafy-greens', 'Leafy Greens & Herbs', 'শাক ও ধনেপাতা', [
                ['Red Amaranth (Lal Shak)', 'লাল শাক', 'pcs', false, 20], ['Spinach (Palong)', 'পালং শাক', 'pcs', false, 25], ['Water Spinach (Kolmi)', 'কলমি শাক', 'pcs', false, 15],
                ['Coriander Leaves', 'ধনেপাতা', 'pcs', false, 20], ['Mint Leaves', 'পুদিনা পাতা', 'pcs', false, 15], ['Lemon (4 pcs)', 'লেবু (৪টা)', 'pcs', false, 40],
            ]],
            ['fruits', 'Fruits', 'ফল', [
                ['Banana (Sagor, 1 dozen)', 'সাগর কলা (১ ডজন)', 'dozen', false, 140], ['Apple (Fuji)', 'আপেল (ফুজি)', 'kg', true, 320], ['Orange (Malta)', 'মাল্টা', 'kg', true, 260],
                ['Papaya', 'পেঁপে', 'kg', true, 80], ['Guava', 'পেয়ারা', 'kg', true, 110], ['Pomegranate', 'ডালিম', 'kg', true, 450],
            ]],
        ],
        'fish-meat' => [
            ['fish', 'Fish', 'মাছ', [
                ['Rui Fish', 'রুই মাছ', 'kg', true, 380], ['Katla Fish', 'কাতলা মাছ', 'kg', true, 400], ['Hilsa (Ilish) 1kg+', 'ইলিশ মাছ (১ কেজি+)', 'kg', true, 1600],
                ['Pangas Fish', 'পাঙ্গাস মাছ', 'kg', true, 200], ['Tilapia Fish', 'তেলাপিয়া মাছ', 'kg', true, 230], ['Shing Fish', 'শিং মাছ', 'kg', true, 550],
                ['Prawn (Golda)', 'গলদা চিংড়ি', 'kg', true, 900], ['Small Shrimp', 'ছোট চিংড়ি', 'kg', true, 650],
            ]],
            ['chicken', 'Chicken', 'মুরগি', [
                ['Broiler Chicken', 'ব্রয়লার মুরগি', 'kg', true, 195], ['Sonali Chicken', 'সোনালি মুরগি', 'kg', true, 320], ['Deshi Chicken', 'দেশি মুরগি', 'kg', true, 580],
                ['Chicken Breast (Boneless)', 'চিকেন ব্রেস্ট (হাড়ছাড়া)', 'kg', true, 420], ['Chicken Drumstick', 'চিকেন ড্রামস্টিক', 'kg', true, 380],
            ]],
            ['beef-mutton', 'Beef & Mutton', 'গরু ও খাসির মাংস', [
                ['Beef (with bone)', 'গরুর মাংস (হাড়সহ)', 'kg', true, 780], ['Beef (Boneless)', 'গরুর মাংস (হাড়ছাড়া)', 'kg', true, 950], ['Mutton (Khasi)', 'খাসির মাংস', 'kg', true, 1150],
                ['Beef Liver (Kolija)', 'গরুর কলিজা', 'kg', true, 700],
            ]],
            ['dry-fish', 'Dry Fish', 'শুটকি', [
                ['Loitta Shutki', 'লইট্টা শুটকি', 'kg', true, 900, [0.25, 0.25]], ['Churi Shutki', 'ছুরি শুটকি', 'kg', true, 1100, [0.25, 0.25]], ['Chingri Shutki', 'চিংড়ি শুটকি', 'kg', true, 1400, [0.25, 0.25]],
            ]],
        ],
        'oil-spices' => [
            ['cooking-oil', 'Cooking Oil', 'ভোজ্য তেল', [
                ['Soybean Oil 1L', 'সয়াবিন তেল ১ লিটার', 'pcs', false, 190], ['Soybean Oil 5L', 'সয়াবিন তেল ৫ লিটার', 'pcs', false, 920], ['Soybean Oil (Loose)', 'খোলা সয়াবিন তেল', 'litre', true, 165],
                ['Mustard Oil 1L', 'সরিষার তেল ১ লিটার', 'pcs', false, 290], ['Mustard Oil (Loose)', 'খোলা সরিষার তেল', 'litre', true, 260], ['Rice Bran Oil 1L', 'রাইস ব্রান তেল ১ লিটার', 'pcs', false, 230],
                ['Palm Oil (Loose)', 'খোলা পাম তেল', 'litre', true, 145],
            ]],
            ['spice-powder', 'Spice Powder', 'গুঁড়া মসলা', [
                ['Turmeric Powder 200g', 'হলুদ গুঁড়া ২০০ গ্রাম', 'pcs', false, 95], ['Chilli Powder 200g', 'মরিচ গুঁড়া ২০০ গ্রাম', 'pcs', false, 110], ['Coriander Powder 200g', 'ধনিয়া গুঁড়া ২০০ গ্রাম', 'pcs', false, 75],
                ['Cumin Powder 100g', 'জিরা গুঁড়া ১০০ গ্রাম', 'pcs', false, 120], ['Garam Masala 50g', 'গরম মসলা ৫০ গ্রাম', 'pcs', false, 85], ['Meat Masala 100g', 'মাংসের মসলা ১০০ গ্রাম', 'pcs', false, 70],
                ['Biryani Masala 50g', 'বিরিয়ানি মসলা ৫০ গ্রাম', 'pcs', false, 65],
            ]],
            ['whole-spices', 'Whole Spices', 'আস্ত মসলা', [
                ['Cumin Seeds (Jira)', 'জিরা', 'kg', true, 900, [0.05, 0.05]], ['Cardamom (Elach)', 'এলাচ', 'kg', true, 4200, [0.05, 0.05]], ['Cinnamon (Daruchini)', 'দারুচিনি', 'kg', true, 550, [0.05, 0.05]],
                ['Cloves (Labongo)', 'লবঙ্গ', 'kg', true, 1800, [0.05, 0.05]], ['Black Pepper', 'গোলমরিচ', 'kg', true, 1300, [0.05, 0.05]], ['Dry Chilli', 'শুকনা মরিচ', 'kg', true, 380, [0.1, 0.1]],
                ['Bay Leaf', 'তেজপাতা', 'pcs', false, 20],
            ]],
        ],
        'eggs-dairy-bakery' => [
            ['eggs', 'Eggs', 'ডিম', [
                ['Farm Egg (Brown)', 'ফার্মের ডিম (লাল)', 'dozen', false, 150], ['Farm Egg (White)', 'ফার্মের ডিম (সাদা)', 'dozen', false, 140], ['Deshi Egg', 'দেশি ডিম', 'dozen', false, 230],
                ['Duck Egg', 'হাঁসের ডিম', 'dozen', false, 210],
            ]],
            ['milk-dairy', 'Milk & Dairy', 'দুধ ও দুগ্ধজাত', [
                ['Pasteurised Milk 1L', 'পাস্তুরিত দুধ ১ লিটার', 'pcs', false, 95], ['Pasteurised Milk 500ml', 'পাস্তুরিত দুধ ৫০০ মিলি', 'pcs', false, 50], ['Full Cream Milk Powder 500g', 'ফুল ক্রিম গুঁড়া দুধ ৫০০ গ্রাম', 'pcs', false, 450],
                ['Sweet Yogurt (Mishti Doi) 500g', 'মিষ্টি দই ৫০০ গ্রাম', 'pcs', false, 140], ['Sour Yogurt 500g', 'টক দই ৫০০ গ্রাম', 'pcs', false, 110], ['Butter 200g', 'মাখন ২০০ গ্রাম', 'pcs', false, 290],
                ['Ghee 400g', 'ঘি ৪০০ গ্রাম', 'pcs', false, 720], ['Cheese Slices 200g', 'চিজ স্লাইস ২০০ গ্রাম', 'pcs', false, 340],
            ]],
            ['bread-bakery', 'Bread & Bakery', 'রুটি ও বেকারি', [
                ['Sandwich Bread', 'স্যান্ডউইচ পাউরুটি', 'pcs', false, 80], ['Milk Bread', 'মিল্ক ব্রেড', 'pcs', false, 60], ['Bun (6 pcs)', 'বন (৬টা)', 'pcs', false, 60],
                ['Toast Biscuit 300g', 'টোস্ট বিস্কুট ৩০০ গ্রাম', 'pcs', false, 90], ['Plain Cake 300g', 'প্লেইন কেক ৩০০ গ্রাম', 'pcs', false, 150], ['Dry Cake 350g', 'ড্রাই কেক ৩৫০ গ্রাম', 'pcs', false, 160],
            ]],
        ],
        'snacks-beverages' => [
            ['biscuits-snacks', 'Biscuits & Snacks', 'বিস্কুট ও স্ন্যাকস', [
                ['Cream Biscuit', 'ক্রিম বিস্কুট', 'pcs', false, 30], ['Digestive Biscuit 250g', 'ডাইজেস্টিভ বিস্কুট ২৫০ গ্রাম', 'pcs', false, 120], ['Potato Chips 50g', 'পটেটো চিপস ৫০ গ্রাম', 'pcs', false, 40],
                ['Chanachur 300g', 'চানাচুর ৩০০ গ্রাম', 'pcs', false, 90], ['Muri (Puffed Rice) 500g', 'মুড়ি ৫০০ গ্রাম', 'pcs', false, 60], ['Chira (Flattened Rice)', 'চিড়া', 'kg', true, 85],
                ['Peanuts (Badam)', 'চিনাবাদাম', 'kg', true, 220, [0.25, 0.25]],
            ]],
            ['noodles-pasta', 'Noodles & Pasta', 'নুডলস ও পাস্তা', [
                ['Instant Noodles (Single)', 'ইনস্ট্যান্ট নুডলস (একটা)', 'pcs', false, 25], ['Instant Noodles (8 pack)', 'ইনস্ট্যান্ট নুডলস (৮টার প্যাক)', 'pack', false, 190], ['Vermicelli (Semai) 200g', 'সেমাই ২০০ গ্রাম', 'pcs', false, 45],
                ['Macaroni 500g', 'ম্যাকারনি ৫০০ গ্রাম', 'pcs', false, 110], ['Pasta 400g', 'পাস্তা ৪০০ গ্রাম', 'pcs', false, 150],
            ]],
            ['tea-coffee', 'Tea & Coffee', 'চা ও কফি', [
                ['Black Tea 400g', 'চা পাতা ৪০০ গ্রাম', 'pcs', false, 240], ['Tea Bags (50 pcs)', 'টি ব্যাগ (৫০টা)', 'pcs', false, 180], ['Green Tea (25 bags)', 'গ্রিন টি (২৫ ব্যাগ)', 'pcs', false, 220],
                ['Instant Coffee 50g', 'ইনস্ট্যান্ট কফি ৫০ গ্রাম', 'pcs', false, 290], ['Condensed Milk 397g', 'কনডেন্সড মিল্ক ৩৯৭ গ্রাম', 'pcs', false, 160],
            ]],
            ['drinks', 'Soft Drinks & Juice', 'কোমল পানীয় ও জুস', [
                ['Drinking Water 1.5L', 'খাবার পানি ১.৫ লিটার', 'pcs', false, 30], ['Drinking Water 5L', 'খাবার পানি ৫ লিটার', 'pcs', false, 85], ['Cola 1L', 'কোলা ১ লিটার', 'pcs', false, 85],
                ['Lemon Soda 500ml', 'লেমন সোডা ৫০০ মিলি', 'pcs', false, 40], ['Mango Juice 1L', 'ম্যাঙ্গো জুস ১ লিটার', 'pcs', false, 130], ['Orange Drink 250ml', 'অরেঞ্জ ড্রিংক ২৫০ মিলি', 'pcs', false, 25],
                ['Energy Drink 250ml', 'এনার্জি ড্রিংক ২৫০ মিলি', 'pcs', false, 50],
            ]],
        ],
        'personal-care' => [
            ['soap-bodywash', 'Soap & Body Wash', 'সাবান ও বডি ওয়াশ', [
                ['Beauty Soap 100g', 'বিউটি সাবান ১০০ গ্রাম', 'pcs', false, 55], ['Antibacterial Soap 100g', 'অ্যান্টিব্যাকটেরিয়াল সাবান ১০০ গ্রাম', 'pcs', false, 60], ['Body Wash 250ml', 'বডি ওয়াশ ২৫০ মিলি', 'pcs', false, 320],
                ['Hand Wash Refill 200ml', 'হ্যান্ড ওয়াশ রিফিল ২০০ মিলি', 'pcs', false, 95],
            ]],
            ['hair-care', 'Hair Care', 'চুলের যত্ন', [
                ['Shampoo 180ml', 'শ্যাম্পু ১৮০ মিলি', 'pcs', false, 260], ['Shampoo Sachet (Mini)', 'শ্যাম্পু মিনি প্যাক', 'pcs', false, 5], ['Coconut Oil 200ml', 'নারিকেল তেল ২০০ মিলি', 'pcs', false, 150],
                ['Hair Conditioner 180ml', 'হেয়ার কন্ডিশনার ১৮০ মিলি', 'pcs', false, 280],
            ]],
            ['oral-care', 'Oral Care', 'দাঁতের যত্ন', [
                ['Toothpaste 150g', 'টুথপেস্ট ১৫০ গ্রাম', 'pcs', false, 140], ['Toothbrush (Medium)', 'টুথব্রাশ (মিডিয়াম)', 'pcs', false, 45], ['Mouthwash 250ml', 'মাউথওয়াশ ২৫০ মিলি', 'pcs', false, 240],
            ]],
            ['baby-care', 'Baby Care', 'শিশুর যত্ন', [
                ['Baby Diaper (M, 20 pcs)', 'বেবি ডায়াপার (M, ২০টা)', 'pack', false, 650], ['Baby Wipes (80 pcs)', 'বেবি ওয়াইপস (৮০টা)', 'pcs', false, 220], ['Baby Lotion 200ml', 'বেবি লোশন ২০০ মিলি', 'pcs', false, 310],
                ['Baby Powder 200g', 'বেবি পাউডার ২০০ গ্রাম', 'pcs', false, 190],
            ]],
        ],
        'household-cleaning' => [
            ['laundry', 'Laundry', 'কাপড় ধোয়া', [
                ['Detergent Powder 1kg', 'ডিটারজেন্ট পাউডার ১ কেজি', 'pcs', false, 180], ['Detergent Powder 500g', 'ডিটারজেন্ট পাউডার ৫০০ গ্রাম', 'pcs', false, 95], ['Laundry Soap Bar', 'কাপড় কাচার সাবান', 'pcs', false, 30],
                ['Liquid Detergent 1L', 'লিকুইড ডিটারজেন্ট ১ লিটার', 'pcs', false, 350],
            ]],
            ['dishwash-cleaners', 'Dishwash & Cleaners', 'থালাবাসন ও ক্লিনার', [
                ['Dishwash Bar', 'ডিশওয়াশ বার', 'pcs', false, 35], ['Dishwash Liquid 500ml', 'ডিশওয়াশ লিকুইড ৫০০ মিলি', 'pcs', false, 130], ['Floor Cleaner 1L', 'ফ্লোর ক্লিনার ১ লিটার', 'pcs', false, 220],
                ['Toilet Cleaner 500ml', 'টয়লেট ক্লিনার ৫০০ মিলি', 'pcs', false, 140], ['Glass Cleaner 500ml', 'গ্লাস ক্লিনার ৫০০ মিলি', 'pcs', false, 160], ['Steel Scrubber', 'স্টিল স্ক্রাবার', 'pcs', false, 25],
            ]],
            ['paper-household', 'Tissue & Household', 'টিস্যু ও গৃহস্থালি', [
                ['Toilet Tissue (4 rolls)', 'টয়লেট টিস্যু (৪ রোল)', 'pack', false, 150], ['Facial Tissue Box', 'ফেসিয়াল টিস্যু বক্স', 'pcs', false, 110], ['Kitchen Towel (2 rolls)', 'কিচেন টাওয়েল (২ রোল)', 'pack', false, 160],
                ['Aluminium Foil', 'অ্যালুমিনিয়াম ফয়েল', 'pcs', false, 180], ['Garbage Bags (30 pcs)', 'ময়লার ব্যাগ (৩০টা)', 'pcs', false, 120], ['Mosquito Coil (10 pcs)', 'মশার কয়েল (১০টা)', 'pcs', false, 70],
                ['Matchbox (10 pcs)', 'দিয়াশলাই (১০টা)', 'pack', false, 20], ['Candle (6 pcs)', 'মোমবাতি (৬টা)', 'pcs', false, 60],
            ]],
        ],
    ];

    protected const REVIEWS = [
        [5, 'Fresh vegetables and correct weight. Delivered within an hour!'], [5, 'মাছ একদম তাজা ছিল, ওজনও ঠিক।'],
        [4, 'Good price compared to the market.'], [5, 'বাসায় বসে বাজার — খুব সুবিধা হলো।'],
        [4, 'চাল ভালো, তবে ডেলিভারি একটু দেরি হয়েছে।'], [5, 'Always fresh. My regular shop now.'],
        [3, 'Okay, one item was missing but they sent it later.'], [5, 'দাম ন্যায্য, ব্যবহারও ভালো।'],
    ];

    /**
     * ছবি: database/seeders/demo/grocery/<slug>.jpg — ক্যাটাগরির নাম-কার্ড (ছবি না থাকলে বিকল্প);
     * demo/grocery/products/<পণ্যের-নাম>.jpg — আসল ছবি (CC0/পাবলিক ডোমেইন, উৎস CREDITS.json-এ);
     * products/banner-*.jpg — স্লাইডারের চওড়া ছবি।
     */
    private const IMG_DIR = 'seeders/demo/grocery';

    /** @var array<string, string> পণ্যের key => public ডিস্কের পাথ */
    private array $photos = [];

    private int $sku = 0;

    protected function homeSections(): array
    {
        return ['rice-dal-flour', 'fresh-vegetables', 'fish-meat', 'oil-spices', 'eggs-dairy-bakery'];
    }

    protected function makeImages(): void
    {
        $disk = Storage::disk('public');
        foreach (File::files(database_path(self::IMG_DIR)) as $f) {
            $path = self::DIR.'/grocery-'.$f->getFilename();
            $disk->put($path, File::get($f->getPathname()));
            $this->pics[$f->getFilenameWithoutExtension()][] = $path;
        }
        foreach (File::files(database_path(self::IMG_DIR.'/products')) as $f) {
            if ($f->getExtension() !== 'jpg') {
                continue;
            }
            $path = self::DIR.'/p-'.$f->getFilename();
            $disk->put($path, File::get($f->getPathname()));
            $this->photos[$f->getFilenameWithoutExtension()] = $path;
        }
        foreach (['a1.jpg', 'a2.jpg', 'a3.jpg'] as $a) {
            $disk->put(self::DIR.'/avatar-'.$a, File::get(database_path('seeders/demo/'.$a)));
            $this->pics['avatar'][] = self::DIR.'/avatar-'.$a;
        }
    }

    /** পণ্যের নাম → ছবির key (ডাউনলোড স্ক্রিপ্টের মতো: ছোট হাতের, অক্ষর-সংখ্যা ছাড়া সব '-') */
    private static function key(string $name): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($name)), '-');
    }

    /** আসল ছবি থাকলে সেটা, নইলে ক্যাটাগরির কার্ড */
    private function photo(string $name, string $fallbackGroup): string
    {
        return $this->photos[self::key($name)] ?? $this->pic($fallbackGroup, 0);
    }

    /** সাব-ক্যাটাগরির প্রথম যে পণ্যের আসল ছবি আছে */
    private function firstPhoto(array $items, string $fallbackGroup): string
    {
        foreach ($items as $it) {
            if (isset($this->photos[self::key($it[0])])) {
                return $this->photos[self::key($it[0])];
            }
        }

        return $this->pic($fallbackGroup, 0);
    }

    /** ক্যাটাগরির ছবি: মূল → নিজের ছবি, সাব → নিজের slug-এর ছবি */
    protected function categories(): array
    {
        $parents = [];
        $children = [];
        foreach (static::PARENTS as $i => [$slug, $en, $bn, $color]) {
            [, , , $firstItems] = static::CHILDREN[$slug][0];
            $p = \App\Models\Category::where('slug', $slug)->first() ?? \App\Models\Category::create([
                'slug' => $slug, 'name' => ['en' => $en, 'bn' => $bn], 'image' => $this->firstPhoto($firstItems, $slug),
                'tile_color' => $color, 'sort' => $i, 'is_active' => true, 'show_on_home' => true,
            ]);
            if ($p->wasRecentlyCreated) {
                DemoRecord::tag($p);
            }
            $parents[$slug] = $p;
            foreach (static::CHILDREN[$slug] as $j => [$cslug, $cen, $cbn, $items]) {
                // আগের (আসল অর্ডারে থাকা) ক্যাটাগরি থাকলে সেটাই, নতুন হলে ডেমো হিসেবে চিহ্ন
                $c = \App\Models\Category::where('slug', $cslug)->first() ?? \App\Models\Category::create([
                    'parent_id' => $p->id, 'slug' => $cslug, 'name' => ['en' => $cen, 'bn' => $cbn],
                    'image' => $this->firstPhoto($items, $cslug), 'tile_color' => $color, 'sort' => $j, 'is_active' => true, 'show_on_home' => false,
                ]);
                if ($c->wasRecentlyCreated) {
                    DemoRecord::tag($c);
                }
                $children[] = ['model' => $c, 'items' => $items, 'slug' => $cslug];
            }
        }

        return [$parents, $children];
    }

    protected function products(array $children): array
    {
        $all = [];
        foreach ($children as $c) {
            foreach ($c['items'] as $i => $item) {
                [$en, $bn, $unit, $weighed, $price] = $item;
                [$min, $step] = $item[5] ?? ($weighed ? [0.5, 0.5] : [null, null]);
                if ($weighed && $unit === 'litre') {
                    [$min, $step] = [0.5, 0.5];
                }
                $sale = mt_rand(1, 100) <= 20 ? round($price * mt_rand(90, 96) / 100) : null;
                $roll = mt_rand(1, 100);
                $stock = $weighed
                    ? ($roll <= 4 ? 0 : round(mt_rand(80, 1200) / 10, 1))  // ৮–১২০ কেজি
                    : ($roll <= 4 ? 0 : ($roll <= 10 ? mt_rand(1, 4) : mt_rand(12, 120)));
                $sku = 'GR-'.str_pad((string) ++$this->sku, 4, '0', STR_PAD_LEFT);
                // demo:purge আসল অর্ডারে থাকা ডেমো পণ্য রেখে দেয় — আবার বানালে সেটাই ব্যবহার
                if ($old = Product::where('sku', $sku)->first()) {
                    $old->images()->exists() || $old->images()->create(['path' => $this->photo($en, $c['slug']), 'alt' => $en, 'sort' => 0]);
                    $old->images()->orderBy('sort')->first()?->update(['path' => $this->photo($en, $c['slug'])]);
                    continue;
                }
                $per = $weighed ? ' per '.$unit : '';
                $perBn = $weighed ? ' (প্রতি '.($unit === 'kg' ? 'কেজি' : 'লিটার').')' : '';

                $p = Product::create([
                    'category_id' => $c['model']->id,
                    'name' => ['en' => $en, 'bn' => $bn],
                    'slug' => Str::slug($en).'-'.Str::lower(Str::random(4)),
                    'sku' => $sku,
                    'barcode' => '2'.str_pad((string) (100000000000 + $this->sku), 12, '0', STR_PAD_LEFT),
                    'short_description' => [
                        'en' => "Fresh {$en}{$per} — home delivery or pick up from the shop.",
                        'bn' => "তাজা {$bn}{$perBn} — হোম ডেলিভারি বা দোকান থেকে নিন।",
                    ],
                    'description' => [
                        'en' => "<p><strong>{$en}</strong> from {$this->shop()}.</p><ul><li>Checked for quality every morning</li><li>".($weighed ? 'Weighed in front of you — pay only for the real weight' : 'Sealed pack, check the expiry date on delivery').'</li><li>Cash on delivery</li></ul>',
                        'bn' => "<p>{$this->shop()}-এর <strong>{$bn}</strong>।</p><ul><li>প্রতিদিন সকালে মান যাচাই</li><li>".($weighed ? 'সামনে ওজন করে দেয়া হয় — আসল ওজনের দাম' : 'সিল করা প্যাক, মেয়াদ দেখে নিন').'</li><li>ক্যাশ অন ডেলিভারি</li></ul>',
                    ],
                    'price' => $price,
                    'sale_price' => $sale,
                    'cost_price' => round(($sale ?? $price) * 0.86, 2),
                    'stock' => $stock,
                    'reorder_level' => $weighed ? 10 : 6,
                    'unit' => $unit,
                    'sold_by_weight' => $weighed,
                    'qty_min' => $weighed ? $min : null,
                    'qty_step' => $weighed ? $step : null,
                    'scale_code' => $weighed ? (string) (100 + $this->sku) : null,
                    'has_variants' => false,
                    'weight_grams' => $weighed ? 1000 : mt_rand(100, 1500),
                    'is_featured' => mt_rand(1, 100) <= 10,
                    'status' => Product::STATUS_ACTIVE,
                    'sort' => $i,
                    'created_at' => now()->subDays(mt_rand(1, 90)),
                ]);
                $p->images()->create(['path' => $this->photo($en, $c['slug']), 'alt' => $en, 'sort' => 0]);
                $all[] = $p;
            }
        }
        DemoRecord::tag($all);

        return $all;
    }

    protected function banners(): void
    {
        $rows = [
            [Banner::POSITION_HERO, 0, null, ['Fresh every morning', 'প্রতিদিন সকালের তাজা'], ["Fresh Vegetables\nat Your Door", "তাজা সবজি\nআপনার দরজায়"], ["Order online — we weigh, pack\nand deliver within hours", "অনলাইনে অর্ডার করুন — ওজন করে, প্যাক করে\nকয়েক ঘণ্টায় পৌঁছে দিই"], ['Shop Now', 'এখনই কিনুন'], null, '/category/fresh-vegetables', 'banner-vegetables'],
            [Banner::POSITION_HERO, 1, null, ['Monthly grocery', 'মাসের বাজার'], ["Rice, Dal & Oil\nin One Order", "চাল, ডাল, তেল\nএক অর্ডারেই"], ["Best market price, correct weight", "বাজারের সেরা দাম, সঠিক ওজন"], ['Order Now', 'অর্ডার করুন'], null, '/category/rice-dal-flour', 'banner-rice'],
            [Banner::POSITION_HERO, 2, null, ['From the river', 'নদীর মাছ'], ["Fresh Fish\n& Meat", "তাজা মাছ\nও মাংস"], ["Cut and cleaned the way you like", "আপনার পছন্দমতো কেটে-ধুয়ে দেয়া হয়"], ['Shop Now', 'এখনই কিনুন'], null, '/category/fish-meat', 'banner-fish'],
            [Banner::POSITION_PROMO, 0, '#E6F4E2', ['Daily essentials', 'নিত্যপ্রয়োজনীয়'], ["Eggs, Milk\n& Bread", "ডিম, দুধ\nও পাউরুটি"], null, ['Shop Now', 'এখনই কিনুন'], null, '/category/eggs-dairy-bakery', 'pasteurised-milk-1l'],
            [Banner::POSITION_PROMO, 1, '#FFEFD9', ['Kitchen', 'রান্নাঘর'], ['Oil & Spices', 'তেল ও মসলা'], null, ['Shop Now', 'এখনই কিনুন'], ["Save\nup to 10%", "সাশ্রয়\n১০% পর্যন্ত"], '/category/oil-spices', 'banner-spices'],
        ];
        $t = fn (?array $v) => $v ? ['en' => $v[0], 'bn' => $v[1]] : null;
        foreach ($rows as [$pos, $sort, $bg, $kicker, $title, $sub, $btn, $badge, $link, $img]) {
            DemoRecord::tag(Banner::create([
                'position' => $pos, 'sort' => $sort, 'is_active' => true, 'bg_color' => $bg,
                'kicker' => $t($kicker), 'title' => $t($title), 'subtitle' => $t($sub), 'button_text' => $t($btn), 'badge_text' => $t($badge),
                'link' => $link, 'image' => $this->photos[$img] ?? $this->photos[self::key($img)] ?? $this->pic($img, 0),
            ]));
        }
    }

    /** মুদি দোকানে ল্যান্ডিং পেজের ডেমো নেই */
    protected function landingPages(array $products): array
    {
        return [];
    }

    protected function coupons(): array
    {
        $out = [];
        foreach ([['FRESH5', 'percent', 5, 800, 100], ['BAZAR50', 'fixed', 50, 1500, null]] as [$code, $type, $value, $min, $max]) {
            $c = \App\Models\Coupon::create(['code' => $code, 'type' => $type, 'value' => $value, 'min_order' => $min, 'max_discount' => $max, 'is_active' => true]);
            DemoRecord::tag($c);
            $out[] = $c;
        }

        return $out;
    }

    protected function lineCount(): int
    {
        return mt_rand(3, 8);
    }

    protected function lineQty(Product $p): float|int
    {
        if ($p->isWeighed()) {
            $step = (float) ($p->qty_step ?: 0.5);
            $min = (float) ($p->qty_min ?: $step);

            return round(max($min, $step * mt_rand(1, (int) ceil(3 / $step))), 3);
        }

        return mt_rand(1, 100) <= 70 ? 1 : mt_rand(2, 4);
    }

    /** গত ২১ দিনের দোকানের বিক্রি — আসল PosService দিয়ে (স্টক, হিসাব, শিফটের ক্যাশ সব মেলে) */
    protected function afterSeed(): void
    {
        if (! Modules::enabled('pos')) {
            return;
        }
        $pos = app(PosService::class);
        $cashier = User::create(['name' => 'Demo Cashier Rafi', 'email' => 'demo.cashier@example.com', 'password' => Hash::make(Str::random(40)), 'type' => User::TYPE_ADMIN, 'is_active' => false]);
        $cashier->assignRole(User::ROLE_CASHIER);
        DemoRecord::tag($cashier);
        $terminal = PosTerminal::create(['name' => 'Counter 1 (demo)', 'warehouse_id' => app(StockService::class)->defaultWarehouse()->id]);
        DemoRecord::tag($terminal);

        $products = Product::whereIn('id', DemoRecord::idsOf(Product::class))->where('stock', '>', 5)->get();
        if ($products->isEmpty()) {
            return;
        }
        $hadWalkIn = \App\Models\Customer::where('phone', PosService::WALK_IN_PHONE)->exists();
        $auth = auth();
        $auth->setUser($cashier);
        $days = $this->n(21);
        $orderIds = [];
        for ($d = $days; $d >= 1; $d--) {
            $day = CarbonImmutable::now()->subDays($d);
            $session = $pos->openSession($terminal, $cashier, 2000);
            DemoRecord::tag($session);
            $ids = [];
            for ($k = 0, $n = $this->n(mt_rand(8, 16)); $k < $n; $k++) {
                $items = [];
                foreach ($products->random(min($products->count(), mt_rand(1, 6))) as $p) {
                    $qty = $p->isWeighed() ? $this->lineQty($p) : mt_rand(1, 3);
                    if ((float) $p->fresh()->stock < $qty) {
                        continue;
                    }
                    $items[] = ['product_id' => $p->id, 'qty' => $qty];
                }
                if (! $items) {
                    continue;
                }
                $quote = $pos->quote($session, $items);
                if ($quote['errors'] || ! $quote['lines']) {
                    continue;
                }
                $total = (float) $quote['total'];
                $method = mt_rand(1, 100) <= 80 ? 'cash' : 'bkash';
                try {
                    $order = $pos->checkout($session, ['items' => $items, 'payments' => [['method' => $method, 'amount' => $total]]], $cashier);
                } catch (\Throwable) {
                    continue;
                }
                $ids[] = $order->id;
            }
            $counted = (float) $pos->summary($session)['expected'];
            $pos->closeSession($session, $counted, 'Demo shift');

            // তারিখ পেছনে নেয়া: সকাল ৯টা থেকে রাত ৯টা
            $open = $day->setTime(9, 0);
            foreach ($ids as $i => $id) {
                $at = $open->addMinutes((int) (($i + 1) * 700 / (count($ids) + 1)));
                Order::whereKey($id)->update(['created_at' => $at, 'updated_at' => $at]);
                Order::whereKey($id)->whereNotNull('confirmed_at')->update(['confirmed_at' => $at]);
                Order::whereKey($id)->whereNotNull('delivered_at')->update(['delivered_at' => $at]);
                OrderPayment::where('order_id', $id)->update(['created_at' => $at, 'updated_at' => $at]);
                DB::table('order_items')->where('order_id', $id)->update(['created_at' => $at, 'updated_at' => $at]);
            }
            PosSession::whereKey($session->id)->update(['opened_at' => $open, 'closed_at' => $day->setTime(21, 15), 'created_at' => $open, 'updated_at' => $day->setTime(21, 15)]);
            $orderIds = array_merge($orderIds, $ids);
        }
        DemoRecord::tag(Order::whereIn('id', $orderIds)->get(['id']));
        $walkIn = \App\Models\Customer::where('phone', PosService::WALK_IN_PHONE)->first();
        if ($walkIn && ! $hadWalkIn) {
            DemoRecord::tag($walkIn);
        }
        $auth->forgetUser();
        $this->command?->info('POS: '.count($orderIds).' shop sales over '.$days.' days.');
    }
}
