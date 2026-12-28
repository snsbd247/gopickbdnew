# database_schema.md — ডাটাবেজ স্কিমা

> **শেষ আপডেট:** 2026-12-27 (v1.52.0: `leads`, `lead_notes`, `budgets`, `loans`, `loan_instalments`, `owner_moves`, `fleet_vehicles`, `fleet_logs`, `job_posts`, `job_applicants`, `rental_items`, `rentals`, `rental_lines`। v1.51.0: `medicines`, `prescriptions`, `refills`, `company_returns`, `member_tiers`, `emi_plans`, `emi_fines`, `sms_campaigns`, `sms_campaign_people`, `sms_opt_outs`। v1.50.0: গ্যারেজের ১০টা টেবিল, `appointment_services`, `appointment_service_user`, `appointments`, `contracts`, `contract_bills`; `orders.service_kind`। v1.49.0: নতুন `batch_movements`, `stock_locations`, `product_locations`, `two_factor_secrets`, `activity_logs`, `backup_uploads`। v1.48.0: নতুন `social_conversations`, `social_messages`, `canned_replies`, `ai_requests`; সেটিং `social.*`, `ai.*`। v1.47.0: নতুন `shifts`, `shift_rosters`, `commission_rules`, `salary_changes`; `payslips`-এ ৪টা কলাম; সেটিং `general.roster_on`, `commission_on`, `late_cut_every`, `payslip_sms`। v1.46.0: নতুন `fixed_assets`, `fixed_asset_depreciations`, `fixed_asset_payments`, `bank_statements`, `bank_statement_lines`, `bank_line_matches`; ৭টা নতুন সিস্টেম হিসাব; সেটিং `bank_recon.map.{account_id}`। v1.45.0: নতুন `quotations`, `order_feedback`, `purchase_orders`, `purchase_order_items`, `purchase_order_receipts`, `repair_jobs`, `repair_parts`, `repair_payments`, `repair_events`; সেটিং `quotation.*`, `feedback.*`, `purchase_orders.stock_days`, `repairs.*`। v1.44.0: নতুন `affiliates`, `affiliate_referrals`, `affiliate_payouts`, `offers`; orders.`affiliate_id`/`offer_discount`/`offers`; order_items.`offer_id`/`is_gift`; categories.`affiliate_rate`; সেটিং `affiliate.*`, `owner_report.*`। v1.43.0: payslips.`paid_amount`/`paid_at`/`bonus_note`; নতুন `salary_payments`, `staff_tasks`, `staff_task_events`; সেটিং `general.overtime_auto`/`overtime_min`। v1.42.0: নতুন টেবিল `attendance_devices`, `attendance_punches`; employees.`device_user_id`; attendances.source-এ `device`; সেটিং `general.office_end`, `late_grace`, `early_grace`। নিরাপত্তা অডিট: orders.`wallet_customer_id`। v1.39.3: নতুন সেটিং key `brand.admin_name_mode`, `brand.admin_name` — টেবিল বদলায়নি। v1.39.1: মাইগ্রেশন `abandoned_cart_sms_template` — শুধু ডেটা। v1.39.0: মাইগ্রেশন `english_only` — শুধু ডেটা, টেবিল বদল নেই। v1.38.0: users.`is_developer`; সাবস্ক্রিপশনের সেটিং `platform.sub_*`। v1.37.0: orders.`sale_type`; customers.`customer_group_id`; নতুন `customer_groups`, `product_group_prices`, `cheques`; order_payments.method-এ `cheque`। v1.36.0: order_payments/supplier_payments.`receipt_no`,`note`; purchases.`returned_amount`; নতুন `purchase_returns`, `purchase_return_items`; product_serials.status `returned_supplier`; wallet_transactions.type `advance`। v1.34.0: ENUM-এ নতুন মান — shipments.courier `redx/paperfly/ecourier`, orders.payment_method `sslcommerz/nagad`, payments.method `sslcommerz/nagad`, orders.source `store`। আগে: v1.33.0: নতুন টেবিল `product_serials`, `serial_events`, `warranty_claims`; products.`track_serial`, `warranty_months`, `warranty_type`, `supplier_warranty_months`; purchase_items.`serials`, `auto_serial`; stock_transfer_items.`serials`; v1.32.0: নতুন টেবিল `sr_routes`, `sr_route_customers`, `sr_visits`, `sr_targets`; customers.`address`; orders.source-এ `field`; রোল `sr`; v1.31.0: নতুন টেবিল `push_subscriptions`, `push_campaigns`, `push_messages`; v1.30.0: customers.`bin`, suppliers.`bin`, purchases.`supplier_invoice`, `vat_amount`; v1.29.0: নতুন টেবিল `bom_items`, `production_runs`, `production_run_items`; stock_movements.type-এ `production`, `production_use`; v1.28.0: shipments.courier-এ `rider`, shipments.`rider_id`, `attempts`, `rider_note`, `rider_deposit_id`; নতুন টেবিল `rider_deposits`; রোল `rider`; v1.27.0: customers.`dealer_status`, `business_name`, `dealer_note`, `credit_limit`, `dealer_applied_at`, `dealer_approved_at`; products.`wholesale_price`, `wholesale_min_qty`; product_variants.`wholesale_price`; orders.`is_wholesale`; v1.26.0: নতুন টেবিল `tickets`, `ticket_messages`; v1.25.0: নতুন টেবিল `subscriptions`; products.`preorder`, `preorder_ships_on`; orders.`is_preorder`, `subscription_id`, source-এ `subscription`; v1.24.0: নতুন টেবিল `gift_cards`, wallet_transactions.type-এ `gift_card`; v1.23.0: নতুন টেবিল `due_instalments` (Due book); v1.22.0: নতুন টেবিল `auto_calls`; v1.21.0: নতুন কলাম নেই — `orders.status` processing = shipped-এর পরে; `landing_pages.sections` hero-তে `image` → `images[]`, নতুন `videos[]`; অফলাইন সিংক: `sync_*` টেবিল, `stock_movements.affects_total`; Multi-branch: `branches`, `branch_user`, ৮টা টেবিলে `branch_id`, ট্রান্সফারের `in_transit`; ডেটা মাইগ্রেশন: Steadfast শিপমেন্টের ভুল `tracking_url` ঠিক; order_cancellations.seen_at; otp_codes.purpose-এ cancel; order_cancellations; customers.loyalty_points; সেটিং general.points_taka_per_point/points_min_convert, homepage.show_popular_categories/show_popular_products; নতুন টেবিল legacy_imports; সেটিং theme.admin_style; pos_cash_movements.purpose/expense_id; রোলের ডিফল্ট পার্মিশন; চার্ট: cash_over_short, ডুপ্লিকেট খরচের হিসাব মেলানো; ওজনে বিক্রি: পরিমাণ/স্টক decimal(12,3), products.unit/sold_by_weight/qty_min/qty_step/scale_code, order_items.unit; users.avatar; products/product_variants.barcode §১৭; POS টেবিল §১৭) · **স্ট্যাটাস:** সব মাইগ্রেশন লেখা হয়েছে (ফেজ ১–৮ + v3)
> **নিয়ম:**
> - কোনো মাইগ্রেশন যোগ বা পরিবর্তন করলে এই ফাইল আপডেট করতে হবে।
> - নিচের "পরিবর্তনের লগ"-এ এন্ট্রি দিতে হবে।
>
> **কনভেনশন:**
> - সব টেবিলে `id` BIGINT UNSIGNED PK আর `created_at`/`updated_at` থাকবে (আলাদা করে না বললে)।
> - টাকা: `DECIMAL(10,2)`।
> - charset: `utf8mb4`।
> - **বহুভাষা:** `(T)` চিহ্নিত কলাম = JSON, spatie/laravel-translatable দিয়ে `{"en": "...", "bn": "..."}`। ইংরেজি বাধ্যতামূলক, বাংলা ঐচ্ছিক (না থাকলে ইংরেজি দেখাবে)।

## ১. ইউজার ও কাস্টমার

### users
| কলাম | টাইপ | নোট |
|---|---|---|
| name | VARCHAR(120) | |
| email | VARCHAR(191) NULL UNIQUE | ইমেইল বা ফোন, অন্তত একটা লাগবে |
| phone | VARCHAR(15) NULL UNIQUE | `01XXXXXXXXX` ফরম্যাটে নরমালাইজ করা |
| password | VARCHAR(255) NULL | শুধু OTP-লগইন ইউজারের NULL |
| email_verified_at, phone_verified_at | TIMESTAMP NULL | |
| type | ENUM('admin','customer') | স্টাফরাও `admin` টাইপ, রোল spatie দিয়ে |
| is_active | BOOLEAN default 1 | |
| is_platform_owner | BOOLEAN default 0 | সফটওয়্যারের মালিক (ফেজ ৯) — Staff তালিকায় লুকানো। শুধু `app:platform-owner` দিয়ে, fillable নয়। v1.38.0 থেকে মডিউল/মেয়াদ বদলাতে পারে না |
| is_developer | BOOLEAN default 0 | **Developer** (v1.38.0) — সবার উপরে: মডিউল চালু/বন্ধ, সাবস্ক্রিপশনের মেয়াদ, মেয়াদ শেষেও ঢুকতে পারে; Developer ছাড়া কেউ দেখে না/বদলায় না। শুধু `app:developer` দিয়ে, fillable নয় |
| remember_token | | |

**roles, permissions, model_has_roles …:** spatie/laravel-permission-এর ডিফল্ট টেবিল।

### customers
একজন ফোন নম্বর = একজন কাস্টমার। গেস্ট অর্ডারেও কাস্টমার রেকর্ড তৈরি হবে।
| কলাম | টাইপ | নোট |
|---|---|---|
| user_id | FK users NULL | অ্যাকাউন্ট খুললে লিংক হবে |
| name | VARCHAR(120) | |
| phone | VARCHAR(15) UNIQUE | |
| email | VARCHAR(191) NULL | |
| whatsapp_status | ENUM('unknown','yes','no') default 'unknown' | নোটিফিকেশনের চ্যানেল ঠিক করতে |
| preferred_locale | ENUM('en','bn') NULL | মেসেজ আর ইমেইলের ভাষা (NULL = সেটিংসের ডিফল্ট) |
| whatsapp_checked_at | TIMESTAMP NULL | |
| is_blocked | BOOLEAN default 0 | |
| block_reason | VARCHAR(255) NULL | |
| last_risk_score | TINYINT UNSIGNED NULL | শেষ ফ্রড চেকের স্কোর |
| last_risk_level | ENUM('new','safe','caution','risky') NULL | |
| total_orders, delivered_orders, returned_orders, cancelled_orders | INT default 0 | নিজস্ব হিস্ট্রি (কাউন্টার) |
| total_spent | DECIMAL(12,2) default 0 | |
| notes | TEXT NULL | স্টাফ নোট |
| bin | VARCHAR(20) NULL | v1.30.0 VAT Mushak: ক্রেতার BIN (Mushak 6.3) |
| address | VARCHAR(255) NULL | v1.32.0 Field sales: দোকানের ঠিকানা (SR-এর অর্ডার এখানে যায়; না থাকলে শেষ অর্ডারের ঠিকানা) |
| dealer_status | VARCHAR(10) NULL INDEX | v1.27.0 Wholesale: pending / approved / rejected (NULL = ডিলার নয়) |
| business_name | VARCHAR(150) NULL | ডিলারের দোকান/ব্যবসা |
| dealer_note | VARCHAR(255) NULL | ঠিকানা, ট্রেড লাইসেন্স |
| credit_limit | DECIMAL(12,2) NULL | POS বাকির সীমা (NULL = সীমা নেই) |
| dealer_applied_at, dealer_approved_at | TIMESTAMP NULL | |

### addresses
| কলাম | টাইপ | নোট |
|---|---|---|
| customer_id | FK | |
| label | VARCHAR(50) NULL | বাসা, অফিস |
| name, phone | | |
| address | TEXT | |
| district, thana | VARCHAR(100) NULL | |
| area_type | ENUM('inside_dhaka','outside_dhaka','sub_dhaka') | ডেলিভারি চার্জ হিসাবের জন্য |
| pathao_city_id, pathao_zone_id, pathao_area_id | INT NULL | |
| is_default | BOOLEAN | |

### otp_codes
| phone | VARCHAR(15) INDEX | purpose ENUM('register','login','reset','cancel') | code_hash | expires_at | attempts TINYINT | used_at NULL |

### blocked_entries
| type ENUM('phone','ip') | value VARCHAR(64) INDEX | reason | blocked_by FK users |

## ২. ক্যাটালগ

### categories
| parent_id FK NULL | name (T) | slug UNIQUE | image NULL | sort INT | status BOOLEAN | seo_title (T), seo_description (T) NULL |

### brands
| name | slug UNIQUE | logo NULL | status |

### products
| কলাম | টাইপ | নোট |
|---|---|---|
| category_id | FK | |
| brand_id | FK NULL | মূলত কসমেটিক্সের জন্য |
| name | JSON (T) | |
| slug | VARCHAR(255) UNIQUE | ইংরেজি নাম থেকে |
| sku | VARCHAR(64) UNIQUE NULL | |
| short_description | JSON (T) NULL | |
| description | JSON (T) NULL | |
| price | DECIMAL(10,2) | |
| sale_price | DECIMAL(10,2) NULL | |
| cost_price | DECIMAL(10,2) NULL | লাভ হিসাবের জন্য (অ্যাডমিনে দেখাবে) |
| stock | INT default 0 | ভ্যারিয়েন্ট না থাকলে এটা ব্যবহার হবে |
| has_variants | BOOLEAN | |
| weight_grams | INT NULL | কুরিয়ারের জন্য |
| is_featured | BOOLEAN | |
| require_advance | BOOLEAN default 0 | ডেলিভারি চার্জ অগ্রিম লাগবে কিনা |
| status | ENUM('draft','active','archived') | |
| seo_title (T), seo_description (T), og_image | NULL | |
| deleted_at | SoftDeletes | |

### product_images
| product_id FK | path | alt NULL | sort |

> আলাদা attributes টেবিল নেই — ভ্যারিয়েন্টের অপশন `product_variants.options` JSON-এ (`{"size":"XL","color":"Red"}`)।

### product_variants
| কলাম | টাইপ | নোট |
|---|---|---|
| product_id | FK | |
| sku | VARCHAR(64) UNIQUE NULL | |
| options | JSON | `{"size":"XL","color":"লাল"}` |
| price | DECIMAL NULL | NULL হলে প্রোডাক্টের দাম |
| sale_price | DECIMAL NULL | |
| stock | INT | |
| image_id | FK product_images NULL | |

### reviews
| product_id | customer_id NULL | name | rating TINYINT | comment | images JSON NULL | status ENUM('pending','approved','rejected') |

## ৩. ল্যান্ডিং পেজ (প্রোডাক্ট থেকে আলাদা)

### landing_pages
| কলাম | টাইপ | নোট |
|---|---|---|
| product_id | FK | কোন প্রোডাক্টের পেজ |
| title | VARCHAR(255) | অ্যাডমিনের জন্য নাম |
| slug | VARCHAR(255) UNIQUE | `/lp/{slug}` |
| locale | ENUM('en','bn') default 'bn' | পেজটা কোন ভাষায় (অ্যাড ক্যাম্পেইন সাধারণত বাংলায়) |
| sections | JSON | সেকশনের ক্রম আর কনটেন্ট `[{"type":"hero","data":{...}}, ...]`, `locale`-এর ভাষায় লেখা |
| theme | JSON | রং, ফন্ট |
| packages | JSON NULL | `[{"label":"২টি","qty":2,"price":...,"free_delivery":true}]` |
| offer_price | DECIMAL NULL | |
| free_delivery | BOOLEAN | |
| require_advance | BOOLEAN | |
| countdown_ends_at | TIMESTAMP NULL | |
| pixel_id | VARCHAR(32) NULL | |
| seo_title, seo_description, og_image | NULL | |
| status | ENUM('draft','published') | |
| published_at | TIMESTAMP NULL | |
| deleted_at | SoftDeletes | |

### landing_page_visits
| landing_page_id FK | date DATE | visits INT | unique_visitors INT | UNIQUE(landing_page_id, date) |

## ৪. অর্ডার

### orders ✅ (ফেজ ২-এ তৈরি)
| কলাম | টাইপ | নোট |
|---|---|---|
| order_no | VARCHAR(20) UNIQUE | `NR-YYMMDD-XXXX` |
| customer_id | FK | |
| user_id | FK NULL | লগইন করা অবস্থায় অর্ডার করলে |
| **source** | ENUM('website','landing_page','whatsapp','facebook','phone') INDEX | |
| landing_page_id | BIGINT NULL INDEX | source=landing_page হলে (FK যোগ হবে ফেজ ৩-এ) |
| created_by | FK users NULL | ম্যানুয়াল অর্ডারে স্টাফ |
| assigned_to | FK users NULL | কনফার্মেশন কলের দায়িত্বে থাকা স্টাফ |
| name, phone, email | | অর্ডারের সময়ের কপি (snapshot); phone নরমালাইজড `01XXXXXXXXX` |
| delivery_zone_id | FK delivery_zones NULL | |
| address | TEXT | |
| area_type | ENUM | |
| pathao_city_id, pathao_zone_id, pathao_area_id | INT NULL | |
| subtotal, delivery_charge, discount, total | DECIMAL | |
| advance_paid | DECIMAL default 0 | |
| cod_amount | DECIMAL | total − advance_paid |
| payment_method | ENUM('cod','bkash') | |
| payment_status | ENUM('unpaid','partial','paid','refunded') | |
| status | ENUM('pending','on_hold','confirmed','processing','shipped','delivered','partial_delivered','returned','cancelled') INDEX | |
| coupon_id | FK NULL | |
| coupon_code | VARCHAR(40) NULL | স্ন্যাপশট |
| stock_released | BOOLEAN default 0 | ক্যানসেল/রিটার্নে স্টক একবারই ফেরত যায় |
| customer_note, admin_note | TEXT NULL | |
| **risk_score** | TINYINT UNSIGNED NULL | |
| **risk_level** | ENUM('new','safe','caution','risky') NULL INDEX | |
| **fraud_check_id** | FK fraud_checks NULL | ফেজ ৬-এ FK যোগ হয়েছে |
| is_duplicate_suspect | BOOLEAN default 0 | |
| ip | VARCHAR(45) | |
| user_agent | VARCHAR(255) | |
| utm_source, utm_medium, utm_campaign | VARCHAR(100) NULL | |
| fbclid | VARCHAR(255) NULL | |
| fbp, fbc | VARCHAR(255) NULL | Facebook Pixel কুকি (`_fbp`, `_fbc`) — CAPI ম্যাচিংয়ের জন্য (ফেজ ৭) |
| capi_sent_at | DATETIME NULL | Conversions API-তে Purchase পাঠানোর সময় (একবারই যায়) |
| locale | VARCHAR(5) | অর্ডারের সময়ের ভাষা (মেসেজের ভাষার জন্য) |
| confirmed_at, shipped_at, delivered_at, cancelled_at | TIMESTAMP NULL | |
| deleted_at | SoftDeletes | |

**ইনডেক্স:** (phone), (status, created_at), (source, created_at), (risk_level)

### order_items ✅
| order_id FK | product_id FK NULL | product_variant_id FK NULL | product_name (snapshot) | variant_label (snapshot) | sku | unit_price | qty | line_total |

### order_status_histories ✅
| order_id FK | from_status NULL | to_status | note NULL | changed_by FK users NULL | source ENUM('admin','system','courier_webhook','customer') | created_at |

VAT Mushak (v1.30.0): suppliers.`bin` VARCHAR(20) NULL; purchases.`supplier_invoice` VARCHAR(50) NULL (সাপ্লায়ারের চালান/6.3 নম্বর), purchases.`vat_amount` DECIMAL(12,2) default 0 (বিলের ভেতরের input VAT — `total` বদলায় না)। সেটিং `mushak.bin` (নিজের BIN)।

### product_serials ✅ (v1.33.0, Serial numbers & warranty — plan.md §১৪.ঝ; সিংক BRANCH, গুদাম দিয়ে)
| কলাম | টাইপ | নোট |
|---|---|---|
| product_id | FK cascade | |
| product_variant_id | FK NULL | |
| serial | VARCHAR(100) | UNIQUE(product_id, serial), INDEX(serial) |
| warehouse_id | FK NULL | কোন গুদামে (বিক্রির পরে যেখান থেকে গেল) |
| status | VARCHAR(20) INDEX | in_stock, in_transit, sold, claim, at_supplier, damaged, lost, replaced |
| purchase_id, supplier_id | FK NULL | কোন পারচেজে কেনা |
| unit_cost | DECIMAL(12,2) NULL | landed cost |
| supplier_warranty_until | DATE NULL | কেনার দিন + প্রোডাক্টের supplier_warranty_months |
| order_id, order_item_id, customer_id | FK NULL | বিক্রি হলে |
| sold_at | TIMESTAMP NULL | |
| warranty_months | SMALLINT NULL | বিক্রির সময়ের মান |
| warranty_starts, warranty_until | DATE NULL | অনলাইনে ডেলিভারির দিন, POS-এ বিক্রির দিন থেকে; INDEX(warranty_until) |
| generated | BOOL | দোকানের বানানো নম্বর (স্টিকার) |
| note | VARCHAR(255) NULL | |

### serial_events ✅ (v1.33.0; সিংক SHARED, শাখার ট্যাগ সিরিয়াল থেকে)
| product_serial_id FK cascade | event VARCHAR(30) (received, added, sold, released, returned, warranty_start, transfer_out/in, claim, claim_status, replaced, replacement, to_supplier, from_supplier, damaged, lost, found) | note VARCHAR(255) NULL | reference_type/id NULL | user_id FK NULL |

### warranty_claims ✅ (v1.33.0; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| claim_no | VARCHAR(30) UNIQUE | WC-00001 |
| product_serial_id | FK NULL | সিরিয়ালের পণ্য |
| order_id, order_item_id, product_id, customer_id | FK NULL | সিরিয়াল ছাড়া পণ্যে ইনভয়েসের লাইন |
| name, phone | VARCHAR | |
| problem | TEXT | |
| photos | JSON NULL | public ডিস্ক `warranty/` |
| status | VARCHAR(20) INDEX | received, checking, at_supplier, ready, delivered, cancelled |
| in_warranty | BOOL | ক্লেইমের দিন ওয়ারেন্টি ছিল কিনা |
| resolution | VARCHAR(20) NULL | repaired, replaced, rejected |
| replacement_serial_id | FK product_serials NULL | বদলে দেয়া নতুন পিস |
| supplier_id, sent_to_supplier_at, back_from_supplier_at | NULL | |
| charge | DECIMAL(12,2) | ওয়ারেন্টির বাইরে মেরামতের চার্জ |
| charge_paid, charge_method | | টাকা নিলে হিসাবে Dr ক্যাশ/বিকাশ/ব্যাংক, Cr Other income |
| ready_at, closed_at | TIMESTAMP NULL | |
| staff_note | TEXT NULL | প্রতিটা ধাপের লাইন |
| created_by | FK users NULL | |

products (v1.33.0): `track_serial` BOOL, `warranty_months` SMALLINT NULL, `warranty_type` VARCHAR(20) NULL (shop/brand), `supplier_warranty_months` SMALLINT NULL। purchase_items: `serials` TEXT NULL (প্রতি লাইনে একটা), `auto_serial` BOOL। stock_transfer_items: `serials` TEXT NULL। stock_movements.type-এ `warranty` (বদলে দেয়া পিস — হিসাবে Damage & write-off)। সেটিং: `serial.prefix`, `warranty.sms_on`, `warranty.sms_received`, `warranty.sms_ready`, `warranty.public_check`।

### sr_routes ✅ (v1.32.0, Field sales — plan.md §১৪.জ-১০; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| name | VARCHAR(100) | |
| sr_id | FK users NULL | রোল `sr` |
| days | JSON NULL | ['sat','sun',…]; খালি = যেকোনো দিন |
| note | VARCHAR(255) NULL | |
| is_active | BOOL | |

### sr_route_customers ✅ (v1.32.0)
| sr_route_id FK cascade | customer_id FK cascade | sort SMALLINT | UNIQUE(sr_route_id, customer_id) |

### sr_visits ✅ (v1.32.0)
| কলাম | টাইপ | নোট |
|---|---|---|
| sr_id | FK users cascade | |
| customer_id | FK customers cascade | দোকান |
| sr_route_id | FK NULL | |
| result | ENUM(ordered, no_order, closed) | |
| reason | VARCHAR(255) NULL | কেন অর্ডার নেই / অর্ডারের নোট |
| order_id | FK orders NULL | |
| lat, lng | DECIMAL(10,7) NULL | (ভবিষ্যতের জন্য) |
| visited_at | TIMESTAMP INDEX | INDEX(sr_id, visited_at) |

### sr_targets ✅ (v1.32.0)
| sr_id FK cascade | month CHAR(7) (2026-12) | amount DECIMAL(12,2) | UNIQUE(sr_id, month) |

orders (v1.32.0): source ENUM-এ `field` (SR-এর অর্ডার; `created_by` = SR)। সেটিং `field.zone_id`, `field.free_delivery`।

### push_subscriptions ✅ (v1.31.0, Customer app / PWA — plan.md §১৪.জ-৯; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| endpoint | TEXT | ব্রাউজারের push সার্ভিসের ঠিকানা (মডেলে hidden; শুধু অনুমোদিত হোস্ট: FCM, Mozilla, Apple, Windows) |
| endpoint_hash | CHAR(64) UNIQUE | sha256(endpoint) — service worker এটা দিয়ে বার্তা আনে |
| p256dh, auth | VARCHAR NULL | ব্রাউজারের key (এখন payload ছাড়া push, ভবিষ্যতের জন্য রাখা) |
| user_id | FK users NULL | লগইন করা কাস্টমার → অর্ডারের খবর |
| customer_id | FK customers NULL | |
| locale | VARCHAR(5) NULL | en / bn |
| user_agent | VARCHAR(255) NULL | |
| failures | TINYINT | পাঠাতে ব্যর্থ; ৫ হলে মুছে যায়; 404/410 হলে সাথে সাথে মুছে যায় |
| last_push_at | TIMESTAMP NULL | |

### push_campaigns ✅ (v1.31.0)
| title VARCHAR(80) | body VARCHAR(200) | url VARCHAR(255) NULL (নিজের সাইটের পাতা, `/` দিয়ে শুরু) | sent INT | opened INT (ফোনে দেখানো) | created_by FK users NULL |

### push_messages ✅ (v1.31.0)
| push_subscription_id FK cascade | push_campaign_id FK NULL (null = অর্ডারের খবর) | title, body, url | delivered_at NULL (service worker আনল) | created_at INDEX (৩ দিনের পুরনো আর আনা হয় না) |

সেটিং: `push.vapid_public` (সাধারণ), `push.vapid_private` (encrypted) — প্রথমবার দরকার হলে তৈরি।

### bom_items ✅ (v1.29.0, Production — plan.md §১৪.জ-৭)
| কলাম | টাইপ | নোট |
|---|---|---|
| product_id | FK products cascade | যে পণ্য বানানো হয় |
| material_id | FK products cascade | কাঁচামাল |
| material_variant_id | FK product_variants NULL | |
| qty | DECIMAL(12,3) | ১টা বানাতে কতটুকু |
| sort | SMALLINT | |

### production_runs ✅ (v1.29.0; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| no | VARCHAR(20) UNIQUE | PR-{id+1000} |
| product_id, product_variant_id | FK | তৈরি পণ্য |
| qty | DECIMAL(12,3) | |
| warehouse_id | FK | |
| material_cost, labour_cost, other_cost, total_cost, unit_cost | DECIMAL | unit_cost = total ÷ qty → পণ্যের cost_price-এ গড় |
| paid_from | VARCHAR(20) NULL | cash / bkash / nagad / bank / unpaid (Salaries payable) |
| worker, note | | |
| made_on | DATE INDEX | |
| created_by | FK users NULL | |

### production_run_items ✅ (v1.29.0)
| production_run_id FK cascade | product_id, product_variant_id NULL | name (snapshot) | qty | unit_cost | line_cost |

stock_movements.type (v1.29.0): `production` (তৈরি পণ্য ঢুকল), `production_use` (কাঁচামাল খরচ), reference = production_runs।

### rider_deposits ✅ (v1.28.0, Own delivery riders — plan.md §১৪.জ-৬; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| no | VARCHAR(20) UNIQUE | RD-{id+1000} |
| rider_id | FK users (restrict) | রোল `rider` |
| amount | DECIMAL(12,2) | জমা = COD − রাইডারের ফি |
| shipments | INT | কয়টা ডেলিভারির টাকা |
| method | VARCHAR(20) | cash / bkash / nagad / bank (হিসাবে কোন খাতে) |
| note | VARCHAR(255) NULL | |
| received_by | FK users NULL | |

shipments (v1.28.0): courier ENUM-এ `rider`; `rider_id` FK users NULL, `attempts` TINYINT (পৌঁছানো যায়নি কতবার), `rider_note`, `rider_deposit_id` (কোন জমায় টাকা এলো)। রাইডারের শিপমেন্টে `delivery_fee` = প্রতি ডেলিভারির ফি (সেটিং `riders.fee`)।

### tickets ✅ (v1.26.0, Helpdesk — plan.md §১৪.জ-৪; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| no | VARCHAR(20) UNIQUE | TK-{id+1000} |
| customer_id | FK customers NULL | ফোন মিললে |
| user_id | FK users NULL | কাস্টমারের অ্যাকাউন্ট (স্টাফ খুললে NULL) |
| order_id | FK orders NULL | |
| name, phone | | phone INDEX |
| subject | VARCHAR(160) | |
| category | VARCHAR(20) | order / delivery / product / return / payment / other |
| priority | VARCHAR(10) | low / normal / high |
| status | VARCHAR(10) INDEX | open (স্টাফের উত্তর বাকি) / pending (কাস্টমারের) / solved / closed |
| source | VARCHAR(10) | website / phone / admin |
| assigned_to, created_by | FK users NULL | |
| first_response_at, solved_at | TIMESTAMP NULL | সময়ের হিসাব |
| last_message_at | TIMESTAMP NULL INDEX | |

### ticket_messages ✅ (v1.26.0)
| কলাম | টাইপ | নোট |
|---|---|---|
| ticket_id | FK cascade | |
| author | VARCHAR(10) | customer / staff / note (ভেতরের, কাস্টমার দেখে না) / system |
| user_id | FK users NULL | |
| body | TEXT | ৫০০০ অক্ষর পর্যন্ত |
| sms_sent | BOOL | উত্তরের খবর SMS-এ গেছে |

SMS লগ `notification_logs` (template_key `helpdesk_reply`)।

### subscriptions ✅ (v1.25.0, Pre-order & subscription — plan.md §১৪.জ-৩; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| customer_id | FK cascade | |
| user_id | FK users NULL | কাস্টমারের অ্যাকাউন্ট (স্টাফ ফোনের কাস্টমারের জন্য বানালে NULL) |
| name, phone, address | | আগের অর্ডার থেকে |
| delivery_zone_id | FK restrict | |
| items | JSON | [{product_id, variant_id, qty}] — দাম প্রতিবার এখনকার |
| every | VARCHAR(10) | week / 2weeks / month |
| next_on | DATE INDEX | পরের অর্ডারের দিন |
| status | VARCHAR(10) INDEX | active / paused / cancelled |
| orders_count | INT | |
| from_order_id, last_order_id | FK orders NULL | |
| last_error | VARCHAR(255) NULL | শেষবার অর্ডার না হওয়ার কারণ (হলে NULL) |
| last_run_at | TIMESTAMP NULL | একই দিনে দুবার ঠেকাতে |
| note | VARCHAR(255) NULL | |
| locale | VARCHAR(5) | |
| created_by | FK users NULL | |

নতুন কলাম: `products.preorder` (BOOL), `products.preorder_ships_on` (DATE NULL); `orders.is_preorder` (BOOL INDEX), `orders.subscription_id` (BIGINT NULL INDEX, **FK নয়** — অর্ডার শাখার PC-তে সিংক হয়, সাবস্ক্রিপশন শুধু মূল সাইটে); `orders.source` ENUM-এ `subscription`। সেটিং `preorder.advance` ('0' = বন্ধ)।

### gift_cards ✅ (v1.24.0, Gift cards & vouchers — plan.md §১৪.জ-২; শুধু মূল সাইট, সিংক ONLINE_ONLY)
| কলাম | টাইপ | নোট |
|---|---|---|
| code | VARCHAR(20) UNIQUE | ১২ অক্ষর, বড় হাতের, ড্যাশ ছাড়া (0/O/1/I/L নেই); দেখানো হয় XXXX-XXXX-XXXX |
| amount | DECIMAL(12,2) | পুরোটা একবারে Wallet-এ |
| is_paid | BOOL | true = বিক্রি (টাকা নেওয়া), false = ফ্রি প্রোমো ভাউচার |
| payment_method | VARCHAR(20) NULL | cash / bkash / nagad / bank |
| payment_ref | VARCHAR(100) NULL | TrxID |
| recipient_name, recipient_phone | NULL | কার জন্য |
| note | VARCHAR(255) NULL | |
| expires_at | DATE NULL | NULL = মেয়াদ নেই |
| status | VARCHAR(12) INDEX | active / redeemed / disabled (expired = active + তারিখ পার, হিসাব করে) |
| redeemed_at | TIMESTAMP NULL | |
| redeemed_customer_id | FK customers NULL | |
| redeemed_by, created_by | FK users NULL | |

ব্যবহারে `wallet_transactions` (type `gift_card`, reference = কার্ড)। হিসাবের নতুন খাত `2070 Gift cards sold (not used yet)` (key `gift_card_liability`)।

### due_instalments ✅ (v1.23.0, Due book — plan.md §১৪.জ; শাখার PC-তে সিংক হয়, বিলের শাখা)
| কলাম | টাইপ | নোট |
|---|---|---|
| order_id | FK cascade | বাকি POS বিল |
| seq | TINYINT | ১, ২, ৩… · UNIQUE(order_id, seq) |
| due_date | DATE | INDEX |
| amount | DECIMAL(12,2) | কিস্তির টাকা (শেষটায় বাকি পয়সা) |
| base_paid | DECIMAL(12,2) | কিস্তি করার সময় বিলের যতটা শোধ ছিল — এর পরের পেমেন্ট দিয়ে কোন কিস্তি শোধ হলো তা হিসাব হয় (আদায়ে এই টেবিল বদলায় না) |
| created_by | FK users NULL | |

রিমাইন্ডারের লগ আলাদা টেবিলে নয়: `notification_logs` (template_key `due_reminder`, order_id NULL)। সেটিং: `due.auto_remind`, `due.overdue_days`, `due.remind_every`, `due.reminder_message`।

### auto_calls ✅ (v1.22.0, অটো কনফার্মেশন কল — plan.md §৯.ক; শুধু মূল সাইটে, সিংক হয় না)
| কলাম | টাইপ | নোট |
|---|---|---|
| order_id | FK cascade | |
| attempt | TINYINT | ১ = প্রথম কল, তারপর আবার কল |
| status | VARCHAR(12) | queued, calling, done, skipped, failed · INDEX(status, scheduled_at) |
| outcome | VARCHAR(16) NULL | confirmed, cancel, callback, no_answer, busy, failed |
| digit | VARCHAR(4) NULL | কাস্টমার যা চেপেছেন |
| provider / provider_ref | VARCHAR NULL | কল সার্ভিস আর তাদের call id (INDEX) |
| message | TEXT NULL | কাস্টমার যা শুনেছেন |
| note | VARCHAR(255) NULL | বাদ পড়ার কারণ / ভুলের বার্তা |
| scheduled_at, called_at, finished_at | TIMESTAMP NULL | |

ফল `order_calls`-এও লেখা হয় (`staff_id` NULL = "Auto call")।

### order_calls (কনফার্মেশন কল কিউ)
| order_id FK | staff_id FK | result ENUM('confirmed','no_answer','busy','cancelled','wrong_number','callback') | note | callback_at NULL | created_at |

### incomplete_orders
| phone INDEX | name NULL | address NULL | cart JSON | source | landing_page_id NULL | ip | converted_order_id FK NULL | contacted_by NULL | status ENUM('new','contacted','converted','ignored') |

### coupons ✅
| code UNIQUE (বড় হাতের) | type ENUM('percent','fixed') | value | min_order | max_discount NULL | usage_limit NULL | per_customer_limit NULL | used_count | starts_at, ends_at NULL | is_active |

### delivery_zones ✅
| name (T) | area_type | charge DECIMAL | free_above DECIMAL NULL | sort | is_active |

> **মালিকের সিদ্ধান্ত:** ডেলিভারি চার্জ (ঢাকার ভিতরে/বাইরে) অ্যাডমিন Filament থেকে ইনপুট দেবে। seeder-এ শুধু দুটো খালি zone (`inside_dhaka`, `outside_dhaka`) থাকবে, কোনো নির্দিষ্ট পরিমাণ লেখা থাকবে না।

## ৫. পেমেন্ট

### payments
| কলাম | টাইপ | নোট |
|---|---|---|
| order_id | FK | |
| method | ENUM('bkash_pgw','cod') | ম্যানুয়াল বিকাশ নেই (মালিকের সিদ্ধান্ত) |
| purpose | ENUM('full','advance','delivery_charge') | |
| amount | DECIMAL | |
| gateway_payment_id | VARCHAR(100) NULL UNIQUE | বিকাশের paymentID |
| trx_id | VARCHAR(64) NULL UNIQUE | বিকাশের trxID (execute-এর পর) |
| payer_reference | VARCHAR(20) NULL | |
| status | ENUM('initiated','completed','failed','cancelled','refunded') | |
| refund_trx_id | VARCHAR(64) NULL | |
| refunded_by | FK users NULL | |
| raw | JSON NULL | create/execute/query রেসপন্স |

## ৬. কুরিয়ার ও ফ্রড চেক

### shipments
| কলাম | টাইপ | নোট |
|---|---|---|
| order_id | FK | |
| courier | ENUM('pathao','steadfast','manual') | |
| courier_name | VARCHAR(50) NULL | manual হলে কুরিয়ারের নাম |
| consignment_id | VARCHAR(64) NULL INDEX | |
| tracking_code | VARCHAR(64) NULL INDEX | |
| tracking_url | VARCHAR(255) NULL | |
| cod_amount | DECIMAL | |
| delivery_fee | DECIMAL NULL | কুরিয়ার যে চার্জ কাটবে |
| courier_status | VARCHAR(50) NULL | কুরিয়ারের দেয়া raw স্ট্যাটাস |
| is_final | BOOLEAN default 0 INDEX | ডেলিভারড/রিটার্ন হলে আর সিঙ্ক হয় না |
| sent_by | FK users NULL | |
| sent_at | DATETIME | |
| last_synced_at | DATETIME NULL | |
| cod_settled | BOOLEAN default 0 | COD রিকনসিলিয়েশন |
| cod_settled_at | DATETIME NULL | |
| settlement_ref | VARCHAR(100) NULL | |

### courier_logs
| shipment_id FK NULL | order_id FK NULL | courier | action (create/status/webhook/token/fraud) | request JSON | response JSON | http_status | created_at |

### pathao_locations
| type ENUM('city','zone','area') | pathao_id INT | parent_pathao_id INT NULL | name | UNIQUE(type, pathao_id) |

### fraud_checks *(v2-এ নতুন)*
| কলাম | টাইপ | নোট |
|---|---|---|
| phone | VARCHAR(15) INDEX | |
| total_parcels | INT | সব সোর্স মিলিয়ে |
| delivered | INT | |
| returned | INT | cancelled + returned |
| success_ratio | DECIMAL(5,2) NULL | ডাটা না থাকলে NULL |
| breakdown | JSON | `{"steadfast":{"total":..,"delivered":..,"returned":..},"pathao":{...},"internal":{...}}` (শুধু অফিসিয়াল সোর্স, থার্ড-পার্টি নেই) |
| sources_ok | JSON | কোন driver সফল হয়েছে, কোনটা ব্যর্থ |
| risk_score | TINYINT UNSIGNED | ০–১০০ |
| risk_level | ENUM('new','safe','caution','risky') | |
| checked_by | FK users NULL | NULL হলে অটো চেক |
| expires_at | DATETIME INDEX | ২৪ ঘণ্টার ক্যাশ |

## ৭. নোটিফিকেশন

### notification_logs
| order_id FK NULL | customer_id NULL | phone | channel ENUM('whatsapp','sms','email') | template_key | message TEXT | status ENUM('queued','sent','delivered','read','failed') | provider_message_id NULL INDEX | error NULL | fallback_of FK notification_logs NULL | cost DECIMAL NULL |

### message_templates
| key (order_placed, order_confirmed, order_shipped, order_delivered, otp …) | channel | locale ENUM('en','bn') | whatsapp_template_name NULL | body TEXT | is_active | UNIQUE(key, channel, locale) |

## ৮. কনটেন্ট ও সেটিংস

| টেবিল | কলাম |
|---|---|
| banners | title, image, link, position, sort, status |
| pages | title, slug UNIQUE, content LONGTEXT, status |
| settings | key UNIQUE, value TEXT, is_encrypted BOOLEAN, group |
| carts | customer_id/user_id, items JSON |
| wishlists | user_id, product_id, UNIQUE |
| activity_log | spatie/laravel-activitylog |
| jobs, failed_jobs, job_batches, cache, sessions | Laravel ডিফল্ট |

## ৯. সম্পর্ক (সংক্ষেপে)

```
users 1─0..1 customers 1─* orders *─1 landing_pages *─1 products
orders 1─* order_items      orders 1─* order_status_histories   orders 1─* payments
orders 1─* shipments 1─* courier_logs                         orders *─0..1 fraud_checks
orders 1─* notification_logs   orders 1─* order_calls          products 1─* product_variants
```

## ১১. হিসাব (ফেজ ১০ — Accounting)

### accounts (Chart of Accounts)
| কলাম | টাইপ | নোট |
|---|---|---|
| code | VARCHAR(20) UNIQUE | যেমন 1010 |
| name | VARCHAR(120) | |
| type | ENUM(asset, liability, equity, income, expense) | asset/expense ডেবিট-স্বভাব |
| parent_id | FK accounts NULL | গ্রুপ |
| is_group | BOOL | গ্রুপে সরাসরি এন্ট্রি হয় না |
| is_cash_bank | BOOL | ক্যাশ/বিকাশ/ব্যাংক — Cash book, "Paid from" |
| system_key | VARCHAR(60) NULL UNIQUE | অটো-এন্ট্রির জন্য: cash, bkash, bank, courier_receivable, customer_receivable, inventory, supplier_payable, customer_advance, vat_payable, sales, delivery_income, sales_discount, cogs, courier_fees … আর খরচের ক্যাটাগরি `expcat:{id}` |
| is_active | BOOL | |

### journal_entries
| কলাম | টাইপ | নোট |
|---|---|---|
| entry_no | VARCHAR(30) UNIQUE | JV/PV/RV/CV/AJ/OB/CL-YYMM-0001 |
| entry_date | DATE | |
| type | ENUM(journal, payment, receipt, contra, auto, opening, closing) | |
| source_type, source_id | morph NULL | Order, Payment, Shipment, Purchase, SupplierPayment, Expense |
| source_event | VARCHAR(40) NULL | order.delivered, cod.settled … ; (source, event) UNIQUE — একই ঘটনায় একবার |
| narration, total | | |
| reversal_of_id | FK NULL | উল্টো এন্ট্রি কোনটার |
| is_reversed | BOOL | |
| created_by | FK users NULL | |

### journal_lines
journal_entry_id (cascade), account_id (restrict), debit, credit, memo, supplier_id NULL, customer_id NULL। প্রতিটা এন্ট্রিতে মোট ডেবিট = মোট ক্রেডিট।

### supplier_payments
supplier_id, purchase_id NULL, paid_on, amount, account_id (কোথা থেকে), reference, created_by। `purchases.paid` = এগুলোর যোগফল।

**অন্যান্য:** expenses.account_id NULL (কোথা থেকে দেয়া), order_items.unit_cost NULL (অর্ডারের সময়ের কেনা দাম), orders.vat_amount। সেটিং: accounting.lock_date, accounting.fy_start_month (৭), accounting.cod_account, tax.vat_enabled / vat_rate / vat_inclusive।

## ১২. ইনভেন্টরি (ফেজ ১১)

- **products.stock / product_variants.stock** = সব গুদামের মোট (স্টোরফ্রন্ট এটাই দেখে)। সব বদল `StockService` দিয়ে; প্রোডাক্ট ফর্ম/CSV থেকে সরাসরি বদল `StockObserver` লেজারে "manual" হিসেবে লেখে।
- **warehouses:** name, code UNIQUE, address, phone, is_default (অনলাইন অর্ডার আগে এখান থেকে), is_active।
- **warehouse_stocks:** warehouse_id, product_id, product_variant_id NULL, vkey (ভ্যারিয়েন্ট id বা 0), qty; UNIQUE (warehouse_id, product_id, vkey)।
- **stock_movements:** product_id, product_variant_id, warehouse_id, qty (±), stock_after, type (opening, purchase, sale, sale_cancel, transfer_in/out, adjustment, count, manual, return, damage, supplier_return), reference (morph), unit_cost, note, created_by, created_at। শুধু যোগ হয়।
- **stock_transfers** (transfer_no, from/to warehouse, transfer_date, status draft/completed/cancelled) + **stock_transfer_items** (product, variant, qty)।
- **stock_counts** (count_no, warehouse, count_date, status draft/completed) + **stock_count_items** (system_qty, counted_qty NULL)।
- **product_batches:** product, variant, warehouse, batch_no, expiry_date, qty_received, qty_left, unit_cost, purchase_id। বিক্রিতে আগে-মেয়াদ-শেষ আগে কমে।
- **products.reorder_level** NULL (খালি = ৫), **products.track_batches**; **purchases.warehouse_id**; **purchase_items.batch_no, expiry_date**।

## ১৩. রিটার্ন ও ড্যামেজ (ফেজ ১২)

- **return_requests:** return_no UNIQUE, order_id, customer_id, type (customer / courier_rto), status (requested → approved → received → completed; rejected, cancelled), reason, reason_note, photos JSON, requested_via (customer / admin / system), warehouse_id (কোথায় গ্রহণ), refund_method (none, cash, bkash, bank, wallet, exchange), refund_amount, refund_account_id, refund_reference, exchange_order_id, revenue_recognized (গ্রহণের সময় বিক্রি বইয়ে ছিল কিনা — হিসাবের পথ), admin_note, approved/received/completed সময় ও ব্যক্তি।
- **return_items:** return_request_id, order_item_id, product_id, product_variant_id, product_name, qty, unit_price, unit_cost, condition (pending, restock, damaged, repair, supplier)।
- **damage_records:** damage_no UNIQUE, product, variant, warehouse, qty, unit_cost, source (warehouse / return), return_item_id, reason, note, photo, status (written_off, repair, to_supplier, returned_to_supplier, sold_clearance, repaired), supplier_id, recovered, resolved_at, created_by।
- সেটিং: `general.returns_window` (দিন, খালি = ৭, ০ = কাস্টমার নিজে অনুরোধ করতে পারবে না)।

## ১৪. ওয়ালেট (ফেজ ১৩)

- **wallets:** owner (morph — Customer; ফেজ ১৫-এ Vendor) UNIQUE, balance (লেনদেনের যোগফল, একই DB লেনদেনে আপডেট), is_active।
- **wallet_transactions:** wallet_id, amount (±), balance_after, type (refund, cashback, cashback_reversal, admin_credit, admin_debit, order_payment, order_refund, earning, commission, payout, payout_reversal), reference (morph), note, created_by, created_at। শুধু যোগ হয়।
- **orders.wallet_used:** ওয়ালেট থেকে দেয়া টাকা (advance_paid-এর ভেতরেই ধরা)।
- **orders.wallet_customer_id:** nullable FK → customers (null on delete) — যার ওয়ালেট থেকে কাটা হয়েছে (লগইন করা ক্রেতা; চেকআউটের ফোনের কাস্টমার নাও হতে পারে)। বাতিলের ওয়ালেট-ফেরত, রিটার্নের ওয়ালেট-রিফান্ড আর ক্যাশব্যাক এই কাস্টমারের ওয়ালেটে; null (পুরনো অর্ডার) = আগের মতো `customer_id`।
- সেটিং: `general.cashback_percent` (০ = বন্ধ)।

## ১৫. HRM (ফেজ ১৪)

- **departments** (name UNIQUE, is_active) · **designations** (name, department_id)।
- **employees:** employee_code UNIQUE (EMP-0001), name, phone, email, nid, address, photo, department_id, designation_id, user_id UNIQUE NULL (অ্যাডমিন লগইন — My HR), joining_date, employment_type, status (active/resigned/terminated), exit_date, basic_salary, house_rent, medical, conveyance, other_allowance, salary_method, salary_account, emergency_contact, documents JSON, notes।
- **holidays** (date UNIQUE, name) · **leave_types** (name, days_per_year — ০ = সীমা নেই, is_paid, is_active)।
- **leave_requests:** employee, leave_type, from_date, to_date, days (কাজের দিন), reason, status (pending/approved/rejected/cancelled), decided_by/at। অনুমোদন হলে ওই দিনগুলো attendances-এ "leave"।
- **attendances:** employee_id + date UNIQUE, check_in, check_out, status (present, late, half_day, absent, leave, holiday), source (manual/import/self/device), note। Late in / Early out সময় থেকে হিসাব (`HrService::lateMinutes/earlyMinutes`), কলাম নয়।
- **employees.device_user_id** (v1.42.0): string(30) nullable UNIQUE — হাজিরা মেশিনে কর্মীর User ID।
- **attendance_devices** (v1.42.0, মডিউল biometric): branch_id (nullable FK), name, serial_no UNIQUE, is_active, mode (`push` = মেশিন পাঠায় ADMS / `pull` = সার্ভার পড়ে ZK TCP), host, port (4370), comm_key (encrypted), attlog_stamp, last_seen_at, last_ip, info, last_pull_at, last_error। সিংক হয় না (শুধু ক্লাউড)।
- **attendance_punches** (v1.42.0): attendance_device_id (FK cascade), device_user_id, punched_at, punch_state, verify_type, employee_id (nullable FK null on delete), source (adms/usb/pull); UNIQUE (device, device_user_id, punched_at)। দিনের প্রথম = check_in, শেষ = check_out → attendances (source device); manual/leave/holiday বদলায় না। সিংক হয় না।
- **salary_advances:** employee, given_on, amount, installment, remaining, account_id, status (open/closed)।
- **payroll_runs:** month UNIQUE (YYYY-MM), status (draft/approved/paid), working_days, total_net, paid_from_account_id, approved_at, paid_at।
- **payslips:** payroll_run_id + employee_id UNIQUE, basic, allowances, working_days, present_days, paid_leave_days, absent_days, overtime_hours/amount, bonus, absence_deduction, advance_deduction, other_deduction, gross, net, note; **v1.43.0:** bonus_note varchar(120) (যেমন "Eid bonus (50% of basic)"), paid_amount decimal(12,2) default 0, paid_at datetime (পুরো দেয়া শেষ)।
- **salary_payments (v1.43.0):** payslip_id (FK cascade), employee_id (FK restrict), amount, paid_on date, method varchar(20) `cash|bkash|bank`, account_id (FK accounts null), reference varchar(100), note, created_by, timestamps; index (employee_id, paid_on)। প্রতিটা সারি ledger-এ `salary.paid`।
- **staff_tasks (v1.43.0):** title, description, employee_id (FK cascade), assigned_by (FK users null), priority `low|normal|high`, status `todo|in_progress|done|cancelled`, due_date, completed_at, attachments json, timestamps; index (employee_id, status)।
- **staff_task_events (v1.43.0):** staff_task_id (FK cascade), user_id (FK null), type `created|status|comment|reassigned|edited`, from_status, to_status, body text, created_at।
- সেটিং: `general.weekly_off` (কমা দিয়ে দিন, ডিফল্ট friday), `general.office_start` (ডিফল্ট 10:00)।

## ১৬. মাল্টি-ভেন্ডর ও কমিশন (ফেজ ১৫)

- **users.type:** `admin`, `customer`, `vendor` (ভেন্ডর লগইন — শুধু `/vendor` প্যানেল)।
- **vendors:** user_id UNIQUE, shop_name, slug UNIQUE, phone, email, address, logo, description, nid, trade_license, status (pending/approved/suspended/rejected), commission_type (percent/fixed, NULL = ক্যাটাগরি/ডিফল্ট), commission_value, payout_method (bkash/nagad/bank), payout_account, payout_details, admin_note, approved_at, approved_by। ওয়ালেট: `wallets` (owner = Vendor)।
- **products:** + vendor_id NULL (NULL = দোকানের নিজের), approval_status (ডিফল্ট approved; ভেন্ডরের প্রোডাক্ট pending → approved/rejected), approval_note, commission_type, commission_value। সাইটে দেখায় শুধু approved, ভেন্ডর approved আর মডিউল চালু থাকলে।
- **categories:** + commission_type, commission_value।
- **order_items:** + vendor_id (অর্ডারের সময়ের স্ন্যাপশট)।
- **vendor_earnings:** vendor, order, order_item, type (sale/reversal), qty, sale_amount, commission_type, commission_rate, commission_source (product/category/vendor/default), commission, earning (= বিক্রি − কমিশন; reversal-এ সব −), status (pending/settled), settled_at, wallet_transaction_id। এক আইটেমে একটাই `sale`; ফেরত যতটা বিক্রি হয়েছিল তার বেশি নয়।
- **vendor_payouts:** payout_no UNIQUE (VP-00001), vendor, amount, method, account, status (requested/paid/rejected), paid_from_account_id, reference (TrxID), note, decided_at, decided_by। অনুরোধেই ওয়ালেট থেকে টাকা আটকানো হয়; Reject হলে ফেরত।
- সেটিং: `marketplace.commission_type`, `marketplace.commission_value` (ডিফল্ট কমিশন, কোডে কোনো হার নেই), `marketplace.settle_after_days` (ডিফল্ট ৭), `marketplace.min_payout`, `marketplace.registration_open`।
- হিসাব: 2060 Vendor payable (`vendor_payable`), 5040 Vendors' share of sales (`vendor_cost`)।

## ১৭. POS (ফেজ ১১-এর সম্প্রসারণ, 2026-12-03)

- **orders:**
  - `source`-এ `pos`, `payment_method`-এ `pos`।
  - `area_type` এখন NULL হতে পারে (দোকানের বিক্রিতে ডেলিভারি নেই)।
  - নতুন কলাম: `pos_session_id`, `warehouse_id` (স্টক এই গুদাম থেকে কমে; NULL = অনলাইন, ডিফল্ট গুদাম আগে)।
  - Walk-in কাস্টমারের ফোন `00000000000`।
- **pos_terminals:** name, warehouse_id (কোন দোকানের স্টক), is_active।
- **pos_sessions:** pos_terminal_id, user_id (ক্যাশিয়ার), opened_at, opening_cash, closed_at, expected_cash, closing_cash (গোনা), difference, note। একজনের একসাথে একটাই খোলা শিফট, একটা কাউন্টারে একটাই।
- **pos_cash_movements:** pos_session_id, type (in/out), amount, purpose (nullable — in: bank/owner/income, out: expense/bank/owner; পুরনো সারিতে null), expense_id (nullable FK → expenses, খরচ হলে), reason (nullable নোট), user_id।
- **permissions / role_has_permissions (spatie):** নাম `{মেন্যু}.{কাজ}` (যেমন `orders.view`, `products.create`, `pos.discount`)। তালিকা `App\Support\Permissions::areas()`; তৈরি থাকা রোলের ডিফল্ট টিক মাইগ্রেশনে। কাস্টম রোল `roles` টেবিলে (নাম যেমন লেখা)।
- **pos_holds:** pos_terminal_id, user_id, label, cart (JSON)।
- **order_payments:** order_id, pos_session_id, method (cash/card/bkash/nagad/bank/wallet), amount, tendered (ক্যাশে কাস্টমার কত দিল), reference, is_due_collection, received_by। অনলাইনের বিকাশ PGW আগের মতো `payments`-এ। ওয়ালেট থেকে দেয়া টাকা `orders.wallet_used`-এও থাকে।
- **রোল:** `cashier` (spatie)।
- **সেটিং:**
  - `pos.paper` (80/58, ডিফল্ট 80), `pos.receipt_footer`, `pos.max_discount_percent` (ডিফল্ট ১০), `pos.allow_due` (ডিফল্ট চালু)।
  - `pos.auto_print` (ডিফল্ট চালু), `pos.copies` (1/2), `pos.receipt_logo` (ডিফল্ট চালু), `pos.scan_sound` (ডিফল্ট চালু)।
- **products.barcode, product_variants.barcode** (v1.10.0):
  - string(64), nullable, unique। প্যাকেটের EAN-13/UPC।
  - দুই টেবিল মিলিয়েও একই কোড দেয়া যায় না (`App\Rules\UniqueBarcode`)।
  - POS স্ক্যানে SKU-র আগে দেখা হয়।
- **হিসাব:** 1040 Nagad (`nagad`)। POS বিক্রি → Customer receivable; প্রতিটা `order_payments` → পদ্ধতির হিসাব ডেবিট, receivable ক্রেডিট।

## ১৮. কাস্টমারের নিজে বাতিল (v1.15.0)

### order_cancellations
- `order_id` → orders (cascade), `user_id` → users (nullable, অ্যাকাউন্ট থেকে হলে)
- `channel` string(10): guest | account
- `seen_at` timestamp NULL INDEX: অ্যাডমিন Cancellations পেজ খুললে বসে (মেন্যুর লাল ব্যাজ = null-এর সংখ্যা)
- `reason` string(30): changed_mind, ordered_by_mistake, better_price, delivery_time, change_order, other (`OrderCancellation::REASONS`, লেবেল `lang/*/cancel.php`)
- `note` text nullable (other হলে বাধ্যতামূলক), `ip`
- `follow_up` string(15) ডিফল্ট new: new | contacted | recovered | closed
- `contacts` json: [{at, by, method (call/sms/whatsapp), note}]; `last_contacted_at`
- index (follow_up, created_at), (created_at)

## ১৯. শাখা — Multi-branch (v1.19.0, plan.md §১৪.ছ)

### branches
- `name`, `code` string(8) UNIQUE (বড় হাতের, অর্ডার নম্বরে: `SP-MRP-261213-5`), `address`, `phone`
- `invoice_note` — শাখার POS রসিদ/ইনভয়েসে মূল ঠিকানার বদলে
- `is_head_office` bool (একটাই; অনলাইন অর্ডার এখানে), `is_active`, `sort`
- `cash_account_id` → accounts (nullable): শাখার ক্যাশ ("Cash – Mirpur", system_key `branch_cash:{id}`), প্রথম নগদ লেনদেনে তৈরি; HO = মূল Cash in hand

### branch_user (pivot)
- `branch_id`, `user_id` (PK দুটো মিলে) — স্টাফ কোন শাখার। না থাকলে Head office।

### `branch_id` (nullable FK → branches, restrict) যোগ হলো
- `warehouses`, `orders`, `pos_terminals`, `pos_sessions`, `expenses`, `journal_entries`, `employees`, `purchases`
- মাইগ্রেশনে এখনকার সব রেকর্ড → Head office (HO); মডিউল বন্ধ থাকলেও নতুন রেকর্ড HO পায়।
- হাজিরা/ছুটি/অগ্রিম/পে-স্লিপ কর্মীর শাখা দিয়ে; স্টক নড়াচড়া/গণনা/ব্যাচ/ট্রান্সফার গুদামের শাখা দিয়ে।

### stock_transfers
- `status` ENUM-এ `in_transit` যোগ (draft → in_transit → completed); `sent_at` datetime NULL, `received_by` → users NULL
- দুই শাখার মধ্যে: Send (পাঠানো গুদাম থেকে বের) → Receive (পাওয়া গুদামে ঢোকে)। একই শাখায় আগের মতো এক ধাপ।

## ২০. অফলাইন সিংক (v1.20.0, plan.md §১৪.ছ)
| টেবিল | কলাম | কাজ |
|---|---|---|
| `sync_changes` | id, tbl, row_id, op (u/d/m), branch_id, branch2_id, origin_device_id, created_at | প্রতিটা নোডের পরিবর্তনের নোট (outbox); ক্লাউডে PC-গুলো এখান থেকে টানে; ৬০ দিন পরে মোছে |
| `sync_devices` | id, name, branch_id (FK), slot (unique ২..৯৯), token_hash, pair_code_hash, pair_expires_at, paired_at, last_seen_at, last_push_seq, pending, app_version, last_ip, is_active, created_by, timestamps | ক্লাউডে: শাখার কম্পিউটার (প্রতি শাখায় একটা) |
| `sync_aliases` | id, tbl, from_id, to_id, created_at; unique(tbl, from_id) | একই ফোনের কাস্টমার এক হলে পুরনো id → আসল id |
| `sync_issues` | id, device_id, tbl, row_id, kind, message, payload, resolved_at, timestamps | মেলানো যায়নি এমন সারি (Settings → Offline sync) |
| `sync_state` | key (PK), value, updated_at | শাখার PC-র cursor, শেষ সিংক, snapshot checksum |
| `stock_movements` | + `affects_total` bool (ডিফল্ট 1; ট্রান্সফারে 0) | অন্য নোডে একই হিসাব (মোট স্টক বদলায় কিনা) |

নোডের পরিচয় DB-তে নয়, `storage/app/sync/node.json`-এ (role, slot, টোকেন — gitignored)। সিংক চালু নোডে `auto_increment_increment=100`, offset = slot।

## ২১. টাকার রসিদ আর সাপ্লায়ারকে মাল ফেরত (v1.36.0)

### order_payments / supplier_payments (নতুন কলাম)
| কলাম | টাইপ | নোট |
|---|---|---|
| receipt_no | varchar(30) null, index | এক পেমেন্টের সব লাইনে একই — কাস্টমার `MR-{শাখা}{yymm}-0001`, সাপ্লায়ার `PV-…` |
| note | varchar(255) null | |

### purchases.returned_amount
decimal(12,2) default 0 — সাপ্লায়ারকে ফেরত দেয়া মালের দাম। বাকি = `greatest(total − paid − returned_amount, 0)` (`Purchase::DUE_SQL`)।

### purchase_returns
| কলাম | টাইপ | নোট |
|---|---|---|
| id | bigint PK | |
| return_no | varchar(30) unique | `PR-{শাখা}{yymm}-0001` |
| purchase_id | FK purchases (restrict) | |
| supplier_id | FK suppliers (restrict) | |
| warehouse_id | FK warehouses null | যে গুদাম থেকে বের হলো |
| return_date | date | |
| amount | decimal(12,2) | ফেরত মালের দাম (কেনা দামে) |
| refund_amount | decimal(12,2) default 0 | বিল আগে শোধ থাকলে সাপ্লায়ারের ফেরত দেয়া টাকা |
| refund_account_id | FK accounts null | টাকা কোন হিসাবে ঢুকল |
| reason | varchar(255) null | |
| created_by | FK users null | |

### purchase_return_items
purchase_return_id (FK, cascade), purchase_item_id (FK null), product_id, product_variant_id, description, qty decimal(12,3), unit_cost, line_total, serials (json — ফেরত যাওয়া সিরিয়াল)।

সিংক: দুটোই BRANCH (পারচেজের শাখা ধরে)। সিরিয়ালের স্ট্যাটাস `returned_supplier`; ওয়ালেট লেনদেন `advance` (বাকির বেশি দেয়া টাকা)।

## ২২. বিক্রির ধরন, চেক, কাস্টমার গ্রুপ (v1.37.0)

- **orders.sale_type** varchar(10) null — দোকানের বিক্রির ধরন: cash, credit, cheque, card, bank, mixed (`Order::SALE_TYPES`)। POS আর অনলাইনে null।
- **order_payments.method**-এ নতুন মান `cheque` (চেক পাস হলে; হিসাবে ব্যাংক)।

### customer_groups
id, name varchar(80) unique, price_basis varchar(12) (`retail` | `wholesale` | `discount`), discount_percent decimal(5,2) default 0, is_default bool, timestamps।

### customers.customer_group_id
FK customer_groups null (nullOnDelete) — null = সাধারণ দাম।

### product_group_prices
id, product_id (FK cascade), product_variant_id (FK null cascade), vkey (0 = পুরো প্রোডাক্ট), customer_group_id (FK cascade), price decimal(12,2); unique(product_id, vkey, customer_group_id)।

### cheques
id, order_id (FK cascade), customer_id (FK null), cheque_no varchar(50), bank_name varchar(100), cheque_date date, amount decimal(12,2), status varchar(10) `pending|cleared|bounced` (index), settled_at, receipt_no (Cleared হলে মানি রিসিট), note, created_by, settled_by, timestamps।

সিংক: customer_groups, product_group_prices = MASTER; cheques = BRANCH (অর্ডারের শাখা)।

## ২৩. Affiliate, অফার, মালিকের রিপোর্ট (v1.44.0, plan.md §১৪.ট-১/২/৩)

### affiliates
id, customer_id (FK unique cascade), code varchar(16) unique (লিংকের `?ref=`), status varchar(12) `pending|approved|rejected|suspended` (index), rate decimal(5,2) null (null = ক্যাটাগরি/ডিফল্ট %), payout_method varchar(10) `bkash|nagad|bank`, payout_account varchar(150), note, clicks uint, applied_at, approved_at, approved_by (FK users null), timestamps।

### affiliate_referrals
id, affiliate_id (FK cascade), order_id (FK unique cascade), base_amount decimal(12,2) (subtotal − ছাড়, ডেলিভারি বাদ), amount decimal(12,2), status varchar(12) `pending|earned|available|cancelled`, earned_at, available_at, timestamps; index(affiliate_id, status)।

### affiliate_payouts
id, affiliate_id (FK cascade), amount, method varchar(10) `bkash|nagad|bank|cash|wallet`, account_no, status `requested|paid|rejected`, reference, note, paid_at, paid_by (FK users null), timestamps।

- **orders.affiliate_id** FK null (nullOnDelete) — কোন affiliate-এর লিংক থেকে অর্ডার। **categories.affiliate_rate** decimal(5,2) null।
- wallet_transactions.type-এ `affiliate`; হিসাবের খাত `2080 affiliate_payable`, `6060 affiliate_commission`।

### offers
id, name varchar(120), type varchar(10) `flash|bogo|combo|gift`, is_active, starts_at, ends_at, channels json (`["web","pos"]`, null = web), allow_coupon bool, product_id / product_variant_id / reward_product_id (FK null cascade), buy_qty, get_qty, percent decimal(5,2), price decimal(12,2), min_amount, items json (combo: `[{product_id, qty}]`), limit_qty, sold_qty, orders_count, discount_given, created_by, timestamps; index(type, is_active)।

- **orders.offer_discount** decimal(12,2) default 0 (মোট `discount`-এর ভেতরের অফারের অংশ), **orders.offers** json `[{id, name, type, saving}]`।
- **order_items.offer_id** (flash দাম বা গিফট কোন অফারের), **order_items.is_gift** bool (৳০ লাইন, স্টক কমে)।

সিংক: চারটা affiliate/offers টেবিল ONLINE_ONLY (শাখার PC-তে অফার চলে না)।

**সেটিং key (মাইগ্রেশন নয়):** `affiliate.rate` (৫), `affiliate.cookie_days` (৩০), `affiliate.hold_days` (৭), `affiliate.min_payout` (৫০০), `affiliate.auto_approve`; `owner_report.time` (21:30), `owner_report.phones` (সর্বোচ্চ ৩টা, কমা দিয়ে), `owner_report.email`, `owner_report.wa_template`, `owner_report.last_sent` (তারিখ, দিনে একবার)। মালিকের রিপোর্টের লগ `notification_logs`-এ `template_key = owner_report`, `order_id = null`।

## ২৪. Quotation, ফিডব্যাক, Purchase order, Repair (v1.45.0, plan.md §১৪.ট-৪/৫/৬/৭)

### quotations
id, quote_no varchar unique (`QT-00001`), token varchar unique (`/q/{token}`), customer_id (FK null), name, phone, email, address, items json (`[{product_id, variant_id, name, variant_label, sku, unit, unit_price, qty, line_total}]`), subtotal, discount, vat, vat_inclusive, total, valid_until date, status `draft|sent|accepted|rejected|converted` (Expired তারিখ দেখে হিসাব), terms, note (ভেতরের), sent_at, answered_at, order_id (FK null), created_by, timestamps।

### order_feedback
id, order_id (FK unique cascade), customer_id (FK null), phone varchar(15) index, token varchar(20) unique (`/r/{token}`), rating tinyint null (null = উত্তর দেয়নি), comment text, sent_at, answered_at, ticket_id (FK null), timestamps।

### purchase_orders
id, order_no varchar(20) unique (`SO-00001`), token varchar(40) unique (`/po/{token}`), supplier_id (FK restrict), warehouse_id (FK null), order_date, expected_on, status varchar(15) `draft|sent|partial|received|cancelled`, total decimal(14,2), note, sent_at, created_by, timestamps।

### purchase_order_items
id, purchase_order_id (FK cascade), product_id (FK cascade), product_variant_id (FK null), description, qty decimal(12,3), received_qty decimal(12,3), unit_cost decimal(12,2)। (timestamps নেই)

### purchase_order_receipts
id, purchase_order_id (FK cascade), purchase_id (FK cascade), created_at — কোন Receive থেকে কোন `purchases` সারি হলো (`purchases` টেবিল বদলায়নি, কারণ সেটা শাখার PC-র সাথে সিংক হয়)।

### repair_jobs
id, job_no varchar(20) unique (`JC-00001`), token varchar(20) unique (`/job/{token}`), customer_id (FK null), name, phone index, address, device_type, brand, model, serial index, product_serial_id (FK null, নিজের বিক্রি করা পিস), in_warranty bool, problem text, accessories, estimate, service_charge, technician_id (FK users), warehouse_id (FK null), promised_on, status `received|diagnosing|approval|parts|repairing|ready|delivered|cancelled`, note, order_id (FK null, বিল), ready_at, closed_at, created_by, timestamps।

### repair_parts / repair_payments / repair_events
- **repair_parts:** repair_job_id, product_id (restrict), product_variant_id, name, qty decimal(12,3), unit, unit_price, unit_cost, created_by, timestamps।
- **repair_payments:** repair_job_id, method, amount (অগ্রিম; ফেরত হলে ঋণাত্মক), reference, received_by, timestamps।
- **repair_events:** repair_job_id, from_status, to_status, note, user_id, created_at।

- stock_movements.type-এ `repair`; order_payments.method-এ `advance` (মেরামতের অগ্রিম, Dr Customer advances); হিসাবের খাত `4050 repair_income`।
- সব টেবিল ONLINE_ONLY (শাখার PC-তে সিংক হয় না)। চারটা মাইগ্রেশনই `Permissions::sync()` ডাকে।

**সেটিং key:** `quotation.valid_days` (৭), `quotation.terms`; `feedback.hours` (২৪), `feedback.daily_max` (৫০), `feedback.shop_sales`; `purchase_orders.stock_days` (১৫); `repairs.terms`, `repairs.ready_sms` (১)। SMS-এর লগ `notification_logs.template_key`: `quotation`, `feedback`, `purchase_order`, `repair`।

## ২৫. Fixed assets, Bank reconciliation (v1.46.0, plan.md §১৪.ট-৮/৯)

### fixed_assets
id, asset_no varchar(20) unique (`FA-00001`), name, category varchar(30), serial, branch_id (FK null), employee_id (FK null, কার কাছে), purchase_date, book_date (খাতায় ওঠার তারিখ), cost, salvage, life_years decimal(5,2) (0 = অবচয় নেই), opening_depreciation, accumulated (আগেরটা + পোস্ট করা সব মাস), bought_with `money|supplier|opening`, account_id (FK null), supplier_id (FK restrict), supplier_paid, status `active|sold|written_off`, disposed_on, disposal_amount, note, created_by, timestamps। টাকার কলাম decimal(14,2)।

### fixed_asset_depreciations
id, fixed_asset_id (FK cascade), month date (মাসের ১ তারিখ), amount, created_at। **unique (fixed_asset_id, month)** — এক মাস দুবার বসে না।

### fixed_asset_payments
id, fixed_asset_id (FK cascade), paid_on, amount, account_id (FK null), reference, created_by, timestamps — বাকিতে কেনা সম্পদের টাকা (`supplier_payments` নয়, কারণ সেটা purchase-এর সাথে বাঁধা আর শাখার PC-র সাথে সিংক হয়)।

### bank_statements
id, account_id (FK cascade), date_from, date_to, closing_balance (null = ফাইলে ছিল না), file_name, created_by, timestamps। ফাইলটা রাখা হয় না, শুধু লাইনগুলো।

### bank_statement_lines
id, bank_statement_id (FK cascade), account_id (FK cascade), line_date, description varchar(500), amount decimal(14,2) (+ = ঢুকেছে, − = বেরিয়েছে)। index (account_id, line_date)।

### bank_line_matches
id, bank_statement_line_id (FK cascade), journal_line_id (FK cascade, **unique**), is_auto, created_by, created_at। এক স্টেটমেন্ট লাইন ↔ খাতার এক বা একাধিক লাইন।

- নতুন সিস্টেম হিসাব: `1500 fixed_assets`, `1510 accumulated_depreciation` (asset, ক্রেডিট ব্যালান্স), `4060 bank_interest`, `4070 asset_gain`, `6070 bank_charges`, `6080 depreciation`, `6090 asset_loss`।
- জার্নালের `source_event`: `asset.bought`, `asset.depreciation`, `asset.supplier_paid`, `asset.disposed`।
- সব টেবিল ONLINE_ONLY। সেটিং `bank_recon.map.{account_id}` (JSON): শেষবার বাছা কলাম + শিরোনামের সারি।

## ২৬. শিফট রোস্টার, কমিশন, বেতনের ইতিহাস (v1.47.0, plan.md §১৪.ট-১০/১১/১২)

### shifts
id, name varchar(60), start_time, end_time (শুরুর আগে বা সমান = পরদিন শেষ), late_grace smallint (15), early_grace smallint (0), is_active, timestamps।

### shift_rosters
id, employee_id (FK cascade), date, shift_id (FK null, restrict; **null = Off**), timestamps। **unique (employee_id, date)**, index (date)। সারি না থাকা = সাধারণ অফিস সময় আর সাপ্তাহিক ছুটি।

### commission_rules
id, name, type `percent|target`, percent decimal(6,2), steps json `[{from, amount}]`, sources json (`pos|store|field`, null = সব), employee_ids json (null = লগইন যুক্ত সব কর্মী), is_active, timestamps।

### salary_changes
id, employee_id (FK cascade), changed_on, old_basic, new_basic, old_gross, new_gross, reason varchar(200), created_by, timestamps। `Employee`-এর বেতনের ঘর বদলালে মডেল নিজে লেখে।

### payslips (নতুন কলাম)
commission decimal(12,2), commission_note varchar(200), late_count smallint, late_deduction decimal(12,2)। `gross` = বেসিক + ভাতা + ওভারটাইম + বোনাস + কমিশন; `net` = gross − অনুপস্থিতি − লেট − অগ্রিম − অন্য।

- সিংক: `shifts`, `shift_rosters` MASTER (মূল সাইটে বদলায়, শাখার PC পায়); `commission_rules`, `salary_changes` ONLINE_ONLY।
- `notification_logs.template_key`: `payslip`।

## ২৭. Social inbox, AI assistant (v1.48.0, plan.md §১৪.ট-১৩/১৪)

### social_conversations
id, channel `messenger|instagram|whatsapp`, contact_id varchar(64) (PSID / IGSID / WhatsApp নম্বর বা user id), alt_id (WhatsApp-এর business-scoped id), name, phone varchar(15), customer_id (FK null), assigned_to (FK users null), status `open|done`, unread, last_message varchar(160), last_message_at, last_inbound_at (২৪ ঘণ্টার নিয়ম), timestamps। **unique (channel, contact_id)**, index (status, last_message_at)।

### social_messages
id, conversation_id (FK cascade), direction `in|out|note|system`, external_id varchar(255) **unique** (Meta-র id; দুবার এলে বাদ), body, attachments json `[{type, url|media_id, path, mime}]`, status `received|queued|sending|sent|delivered|read|failed|note`, error, user_id (FK null), sent_at, timestamps। index (conversation_id, sent_at)।

### canned_replies
id, title varchar(60), body, sort, timestamps।

### ai_requests
id, user_id (FK null), feature `product|reply|ask`, model, input_tokens, output_tokens, cost_usd decimal(10,6) (আনুমানিক), status (stop reason বা `failed`), error, timestamps। index (created_at)। প্রশ্ন আর উত্তর রাখা হয় না।

- চারটাই ONLINE_ONLY।
- সেটিং (গোপনগুলো encrypted): `social.page_token`, `social.app_secret`, `social.verify_token` (গোপন), `social.page_id`, `page_name`, `instagram_id`, `instagram_name`, `connect_error`, `human_agent`; `ai.api_key` (গোপন), `ai.model`, `ai.monthly_requests`, `ai.monthly_usd`।

## ২৮. ব্যাচের নড়াচড়া, তাক, নিরাপত্তা, বাইরের ব্যাকআপ (v1.49.0, plan.md §১৪.ঠ ধাপ ১)

### batch_movements
id, product_batch_id (FK cascade), stock_movement_id (null = হাতে সংশোধন), qty decimal(12,3) (− = বের হলো), note, created_by, created_at। কোন স্টক লাইনে কোন ব্যাচ গেল; বাতিল বা ফেরতে ঠিক সেই ব্যাচে ফেরে। `product_batches.qty_left` এখন সব নড়াচড়ায় মেলে।

### stock_locations
id, warehouse_id (FK cascade), room, rack, shelf (varchar 40, room আর shelf null হতে পারে), code varchar(60), note, sort (হাঁটার ক্রম), timestamps। **unique (warehouse_id, code)**।

### product_locations
id, stock_location_id (FK cascade), product_id, product_variant_id (null), vkey (ভ্যারিয়েন্ট id বা 0), is_main, timestamps। **unique (stock_location_id, product_id, vkey)**। তাকে কয়টা আছে তা রাখা হয় না।

### two_factor_secrets
id, user_id **unique** (FK cascade), secret (encrypted), recovery (encrypted, কোডের hash), last_step (একই কোড দুবার নয়), confirmed_at, timestamps।

### activity_logs
id, user_id (FK নেই, স্টাফ মুছলেও হিসাব থাকে), user_name, action `created|updated|deleted|login|security`, area, subject_type, subject_id, subject, changes json `{ঘর: [আগে, পরে]}`, ip, created_at। ৩৬৫ দিন পর মোছে।

### backup_uploads
id, kind `db|uploads`, file **unique**, size, sent, status `pending|sending|done|failed`, session_url (encrypted), drive_id, tries, error, done_at, timestamps।

- সিংক: `batch_movements`, `stock_locations`, `product_locations` শাখা ধরে সিংক হয়; বাকি তিনটা সিংক হয় না।
- সেটিং: `inventory.block_expired`, `security.two_factor_roles` (json); `backup.google.client_id`, `folder_id`, `account`, `keep_days`; গোপন: `backup.google.client_secret`, `backup.google.refresh_token`, `backup.password`।

## ২৯. গ্যারেজ, অ্যাপয়েন্টমেন্ট, চুক্তি (v1.50.0, plan.md §১৪.ঠ ধাপ ২)

| টেবিল | কলাম |
|---|---|
| vehicles | plate, plate_key **unique** (স্পেস-ড্যাশ ছাড়া), customer_id, contract_id, kind, brand, model, year, color, engine_no, chassis_no, last_km, last_km_on, km_per_day, next_service_on, next_service_km, service_due_on (দুটোর যেটা আগে), fitness_until, tax_until, insurance_until, no_reminders, note |
| garage_cards | repair_job_id **unique**, vehicle_id, contract_id, km_in, fuel (০–৮), items json, checked_in_at/by, inspection, bay, comeback_of, final_check json, final_checked_at/by, gate_pass_no **unique**, gate_out_at/by, gate_note |
| garage_services | name, price, commission_percent, is_active |
| garage_works | repair_job_id, garage_service_id, name, price, mechanic_id, status `todo|doing|done`, started_at, done_at, note, supplier_id, outside_cost, purchase_id, commission_percent, created_by |
| garage_parts | repair_job_id, product_id, product_variant_id, name, qty, unit, unit_price, repair_part_id (স্টক থেকে নেয়া হলে), created_by |
| garage_approvals | repair_job_id, lines json, total, status `waiting|approved|rejected|replaced`, via `link|phone|counter`, answered_name, answered_at, note, ip, created_by |
| garage_photos | repair_job_id, path (`local` ডিস্ক, পাবলিক নয়), note, created_by |
| garage_packages | name, works json, parts json, is_active |
| product_fitments | product_id, brand, model, year_from, year_to |
| vehicle_reminders | vehicle_id, kind, due_on, sent_at (একই তারিখে একবার) |
| appointment_services | name, description, minutes, price, is_online, is_active, sort |
| appointment_service_user | appointment_service_id, user_id (PK) |
| appointments | token **unique**, appointment_service_id, service_name, staff_id, customer_id, name, phone, plate, starts_at, ends_at, status `booked|confirmed|arrived|done|no_show|cancelled`, source `online|staff`, note, staff_note, repair_job_id, reminded_at, created_by |
| contracts | contract_no **unique**, customer_id, kind `fixed|garage`, title, amount, every_months, bill_day (১–২৮), starts_on, ends_on, next_bill_on, status `active|paused|ended`, sms_bill, terms, note, warehouse_id, warned_for, created_by |
| contract_bills | contract_id, bill_no **unique**, period_from, period_to, amount, order_ids json; **unique** (contract_id, period_from) |

- `orders.service_kind` (nullable): পণ্য ছাড়া বিল — `contract`, `membership`, `rental`। `otp_codes.purpose` enum থেকে string(30)।
- সবগুলো `ONLINE_ONLY` (শাখার PC-তে সিংক হয় না)।
- সেটিং: `garage.*` (need_approval, received_items, final_checklist, bays, commission_percent, next_service_km, next_service_days, reminders_on, remind_days_before), `appointments.*` (hours, closed_days, slot_minutes, places, days_ahead, notice_hours, online, auto_confirm, otp, sms_booked, remind_hours, page_text)।

## ৩০. ফার্মেসি, মেম্বারশিপ, কিস্তি, SMS ক্যাম্পেইন (v1.51.0, plan.md §১৪.ঠ ধাপ ৩)

| টেবিল | কলাম |
|---|---|
| medicines | product_id **unique**, generic, strength, form, company, supplier_id, strip_size (পাতায় কয় পিস), box_strips (বক্সে কয় পাতা), rx |
| prescriptions | order_id **unique**, customer_id, doctor, patient, patient_age, photo (`local` ডিস্ক), note, created_by |
| refills | customer_id, product_id, per_day, runs_out_on, remind (রোগীর সম্মতি), reminded_for, created_by; **unique** (customer_id, product_id) |
| company_returns | return_no **unique**, supplier_id, warehouse_id, status `sent|settled`, value (কেনা দামে), received, settled_as `money|bill`, account_id, sent_on, settled_on, note, created_by |
| member_tiers | name **unique**, min_spent, discount_percent |
| emi_plans | plan_no **unique**, order_id **unique**, customer_id, down_payment, financed, months, customer_nid আর guarantor_nid (এনক্রিপ্ট করা), guarantor_name, guarantor_phone, guarantor_relation, guarantor_address, photos json (`local` ডিস্কের `emi/`), late_fee, grace_days, note, reminded_for, closed_at, created_by |
| emi_fines | emi_plan_id, seq, amount, status `due|paid|waived`, order_id (জরিমানার রসিদ), settled_by, settled_at; **unique** (emi_plan_id, seq) |
| sms_campaigns | name, message, filters json, status `draft|sending|done|stopped`, send_at, people, parts, finished_at, created_by |
| sms_campaign_people | sms_campaign_id, customer_id, phone, code **unique** (বন্ধ করার লিংক), status `pending|queued|sent|failed|skipped`, sent_at; **unique** (sms_campaign_id, phone) |
| sms_opt_outs | phone **unique**, source `staff|link`, note, created_by |

- নতুন কলাম: `product_batches.mrp` (এক পিসের), `purchase_items.mrp` আর `pack` json (বক্স/পাতা ধরে লেখা হিসাব), `purchases.discount`, `damage_records.company_return_id`/`batch_no`/`expiry_date`, `customers.member_no` **unique**/`member_tier_id`/`member_tier_fixed`/`member_since`, `orders.member_discount` (`discount`-এর ভেতরের অংশ)।
- সিংক: `emi_*` আর `sms_*` শুধু মূল সাইটে (`ONLINE_ONLY`); `member_tiers` আর মেম্বারের কলাম মূল সাইট থেকে শাখায় যায়।
- সেটিং: `pharmacy.*` (licence, need_rx, add_as, return_days, refill_sms, refill_days), `membership.period_days`, `emi.*` (late_fee, grace_days, remind, remind_days, terms), `sms_campaigns.*` (price, from_hour, to_hour)।

## ৩১. লিড, বাজেট, ঋণ, নিজেদের গাড়ি, নিয়োগ, ভাড়া (v1.52.0, plan.md §১৪.ঠ ধাপ ৪)

| টেবিল | কলাম |
|---|---|
| leads | name, company, phone, email, address, source, interest, value, stage `new|talked|offer|won|lost`, next_call_at, reminded_on, owner_id, customer_id, quotation_id, lost_reason, note, closed_at, created_by |
| lead_notes | lead_id, kind `call|note|stage`, body, created_by |
| budgets | month (মাসের ১ তারিখ), account_id, amount, warned `0|80|100`, created_by; **unique** (month, account_id) |
| loans | loan_no **unique**, kind `bank|person`, lender, reference, principal, rate (বছরে %), method `reducing|flat`, months, starts_on, first_due_on, is_opening, account_id, fee, note, closed_at, created_by |
| loan_instalments | loan_id, seq, due_on, principal, interest, extra, paid_on, account_id, paid_by, reminded; **unique** (loan_id, seq) |
| owner_moves | name, kind `in|out`, amount, moved_on, account_id, note, created_by |
| fleet_vehicles | name, plate **unique**, kind, driver, driver_phone, start_km, fitness_until, tax_until, insurance_until, permit_until, papers_warned json, is_active, note, created_by |
| fleet_logs | fleet_vehicle_id, kind `fuel|repair|paper|toll|other|km`, logged_on, km, litres, expense_id (টাকা থাকে `expenses`-এ), note, created_by |
| job_posts | slug **unique**, title, department_id, designation_id, employment_type, place, salary, vacancies, description, closes_on, status `draft|open|closed`, created_by |
| job_applicants | job_post_id, name, phone, email, address, experience, expected_salary, about, cv (`local` ডিস্কের `recruitment/`), stage, interview_at, interview_place, staff_note, rating, employee_id; **unique** (job_post_id, phone) |
| rental_items | name, code **unique**, qty, day_price, hour_price, deposit, is_active, note, created_by |
| rentals | rental_no **unique**, customer_id, starts_at, ends_at, unit `day|hour`, units, status `booked|out|returned|cancelled`, discount, amount, deposit, deposit_paid, deposit_method, deposit_back, order_id (ভাড়ার বিল), extra_order_id (দেরি আর ক্ষতির বিল), note, out_at, returned_at, reminded, created_by |
| rental_lines | rental_id, rental_item_id, name, qty, price |

- হিসাবের নতুন খাত: `2090 loans_payable`, `2100 rental_deposit`, `6100 loan_interest`। জার্নালের ঘটনা: `loan.received`, `loan.paid`, `owner.moved`, `rental.deposit`, `rental.deposit_back`।
- `orders.service_kind`-এ `rental`। সিংক: ১৩টা টেবিলই শুধু মূল সাইটে (`ONLINE_ONLY`)।

## ১০. পরিবর্তনের লগ

| তারিখ | পরিবর্তন |
|---|---|
| 2026-12-28 | v1.56.0 — মাইগ্রেশন `2027_01_08_100000_flow_check_fixes`: `return_requests.pos_session_id` (nullable, index; ক্যাশ ফেরত কোন শিফটের ড্রয়ার থেকে), `orders.request_key` (string 64, nullable UNIQUE; একই চেকআউট দুবার এলে একটাই অর্ডার)। `pos_sessions.opened_at` আর `sr_visits.visited_at` থেকে MariaDB-র ON UPDATE বাদ, ভুল হওয়া সময় `created_at` থেকে ফেরত। নিয়ম: not-null `timestamp` কলামে সবসময় `useCurrent()` দিতে হবে। চলমান stock count-এর গোনা লাইনে `system_qty` নতুন করে। কর্মীর কাগজ (`employees.documents`, path একই) `public` ডিস্ক থেকে `local`-এ সরে। |
| 2026-12-27 | v1.52.0 — মাইগ্রেশন `2027_01_07_100000_create_crm_money_fleet_hiring_rental_tables`: ১৩টা নতুন টেবিল (§৩১)। |
| 2026-12-27 | v1.51.0 — মাইগ্রেশন `2027_01_03_100000_create_pharmacy_tables`, `2027_01_04_100000_create_membership_tables`, `2027_01_05_100000_create_emi_tables`, `2027_01_06_100000_create_sms_campaign_tables`: ১০টা নতুন টেবিল (§৩০)। |
| 2026-12-27 | v1.50.0 — মাইগ্রেশন `2027_01_02_100000_create_garage_tables`, `2027_01_02_110000_create_appointments_and_contracts`: ১৫টা নতুন টেবিল (§২৯)। |
| 2026-12-27 | v1.49.0 — মাইগ্রেশন `2027_01_01_100000_create_batch_movements`, `2027_01_01_110000_create_stock_locations`, `2027_01_01_120000_create_security_tables`: ৬টা নতুন টেবিল (§২৮)। |
| 2026-12-27 | v1.48.0 — মাইগ্রেশন `2026_12_31_100000_create_social_inbox`, `2026_12_31_110000_create_ai_requests`: ৪টা নতুন টেবিল (§২৭)। |
| 2026-12-27 | v1.47.0 — মাইগ্রেশন `2026_12_30_100000_hr_roster_commission_salary_history`: ৪টা নতুন টেবিল (§২৬), `payslips`-এ ৪টা কলাম (ডিফল্ট ০/null)। |
| 2026-12-27 | v1.46.0 — মাইগ্রেশন `2026_12_29_100000_create_fixed_assets`, `2026_12_29_110000_create_bank_reconciliation`: ৬টা নতুন টেবিল (§২৫); পুরনো কোনো টেবিল বদলায়নি। |
| 2026-12-27 | v1.45.0 — মাইগ্রেশন `2026_12_28_100000_create_quotations`, `2026_12_28_110000_create_order_feedback`, `2026_12_28_120000_create_purchase_orders`, `2026_12_28_130000_create_repairs`: ৯টা নতুন টেবিল (§২৪); পুরনো কোনো টেবিল বদলায়নি। |
| 2026-12-27 | v1.44.0 — মাইগ্রেশন `2026_12_27_100000_create_affiliate_tables`: নতুন `affiliates`, `affiliate_referrals`, `affiliate_payouts`; orders.`affiliate_id`; categories.`affiliate_rate`। `2026_12_27_110000_create_offers`: নতুন `offers`; orders.`offer_discount`, `offers`; order_items.`offer_id`, `is_gift`। নতুন সেটিং key `affiliate.*`, `owner_report.*` (§২৩)। |
| 2026-12-26 | v1.43.0 — মাইগ্রেশন `2026_12_26_100000_create_salary_payments_and_staff_tasks`: payslips-এ `paid_amount`, `paid_at`, `bonus_note`; নতুন `salary_payments`, `staff_tasks`, `staff_task_events`। ডেটা: আগে Paid মাসের স্লিপে paid_amount = net আর একটা করে salary_payments সারি (ledger বদলায় না)। নতুন সেটিং key `general.overtime_auto`, `general.overtime_min`। |
| 2026-12-24 | v1.42.0 — মাইগ্রেশন `2026_12_24_100000_create_attendance_devices`: নতুন `attendance_devices`, `attendance_punches`; employees.`device_user_id` (UNIQUE nullable); attendances.source ENUM-এ `device`। নতুন সেটিং key (মাইগ্রেশন নয়): `general.office_end` (ডিফল্ট 18:00), `general.late_grace` (১৫), `general.early_grace` (০)। |
| 2026-12-23 | নিরাপত্তা অডিট — মাইগ্রেশন `2026_12_23_140000_add_wallet_customer_id_to_orders`: orders.`wallet_customer_id` (nullable FK → customers, null on delete) — ওয়ালেট কার থেকে কাটা; ফেরত/ক্যাশব্যাক তাকেই। |
| 2026-12-23 | v1.39.3 — নতুন সেটিং key (টেবিল বদলায়নি, মাইগ্রেশন নেই): `brand.admin_name_mode` (`custom`, খালি = কোম্পানির নাম), `brand.admin_name` (কাস্টম নাম, ২৪ অক্ষর) — অ্যাডমিন মেনুর লোগোর পাশের নাম। |
| 2026-12-23 | মাইগ্রেশন `2026_12_23_120000_abandoned_cart_sms_template` (শুধু ডেটা): `message_templates`-এ `abandoned_cart` / sms / en সারি (না থাকলে)। Abandoned carts-এর SMS `notification_logs`-এ `order_id = null`, `template_key = abandoned_cart` (v1.39.1)। |
| 2026-12-23 | মাইগ্রেশন `2026_12_23_100000_english_only` (শুধু ডেটা, কলাম বদল নেই): `message_templates`-এর `locale=bn` সারি মুছে ফেলা; সব `landing_pages.locale` = `en`; `autocall.message` / `due.reminder_message`-এ বাংলা থাকলে null (ইংরেজি ডিফল্ট খাটে); `general.default_locale` `bn` হলে `en`। `down()` কিছু করে না। translatable JSON কলামে (`{en, bn}`) পুরনো `bn` মান থেকে যায়, শুধু দেখানো হয় না (v1.39.0)। |
| 2026-12-22 | মাইগ্রেশন `2026_12_23_090000_add_developer_to_users`: users.`is_developer` (আগের Platform owner-রা শুরুতে Developer-ও)। সেটিং: `platform.sub_plan` (lifetime/monthly/yearly), `sub_expires`, `sub_grace_days`, `sub_amount`, `sub_pay_to`, `sub_phone`, `sub_note`, `sub_log` (JSON) — v1.38.0। |
| 2026-12-22 | মাইগ্রেশন `2026_12_22_200000_sale_types_cheques_customer_groups`: orders.`sale_type`; নতুন `customer_groups`, `product_group_prices`, `cheques`; customers.`customer_group_id` (v1.37.0)। |
| 2026-12-22 | মাইগ্রেশন `2026_12_22_100000_party_payments_and_purchase_returns`: order_payments/supplier_payments-এ `receipt_no`, `note`; purchases.`returned_amount`; নতুন টেবিল `purchase_returns`, `purchase_return_items` (v1.36.0)। |
| 2026-12-21 | মাইগ্রেশন `2026_12_21_100000_more_couriers_and_gateways`: shipments.courier-এ `redx`, `paperfly`, `ecourier`; orders.payment_method-এ `sslcommerz`, `nagad`; payments.method-এ `sslcommerz`, `nagad` (More couriers / gateways, v1.34.0)। `2026_12_21_120000_add_store_sales_source`: orders.source-এ `store` (Sales মডিউল) + পার্মিশন sync। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_200000_create_serial_warranty_tables`: নতুন টেবিল `product_serials`, `serial_events`, `warranty_claims`; products, purchase_items, stock_transfer_items-এ সিরিয়াল/ওয়ারেন্টির কলাম (Serial numbers & warranty, v1.33.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_190000_create_field_sales_tables`: নতুন টেবিল `sr_routes`, `sr_route_customers`, `sr_visits`, `sr_targets`; customers.`address`; orders.source-এ `field`; রোল `sr` (Field sales, v1.32.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_180000_create_push_tables`: নতুন টেবিল `push_subscriptions`, `push_campaigns`, `push_messages` (Customer app / PWA, v1.31.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_170000_create_vat_mushak_columns`: customers.`bin`, suppliers.`bin`, purchases.`supplier_invoice`, `vat_amount` (VAT Mushak, v1.30.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_160000_create_production_tables`: নতুন টেবিল `bom_items`, `production_runs`, `production_run_items` (Production / BOM, v1.29.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_150000_create_rider_tables`: shipments.courier-এ `rider` + `rider_id`, `attempts`, `rider_note`, `rider_deposit_id`; নতুন টেবিল `rider_deposits`; রোল `rider` (Own delivery riders, v1.28.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_140000_create_wholesale_columns`: customers-এ ডিলারের কলাম (`dealer_status`, `business_name`, `dealer_note`, `credit_limit`, `dealer_applied_at`, `dealer_approved_at`), products.`wholesale_price`/`wholesale_min_qty`, product_variants.`wholesale_price`, orders.`is_wholesale` (Wholesale & dealer, v1.27.0)। ডিলারের কলাম সিংকে CLOUD_AUTHORITY। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_130000_create_helpdesk_tables`: নতুন টেবিল `tickets`, `ticket_messages` (Helpdesk, v1.26.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_120000_create_preorder_subscription_tables`: নতুন টেবিল `subscriptions`; products-এ `preorder`, `preorder_ships_on`; orders-এ `is_preorder`, `subscription_id`, source ENUM-এ `subscription` (v1.25.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_110000_create_gift_cards_table`: নতুন টেবিল `gift_cards` (Gift cards & vouchers, v1.24.0)। |
| 2026-12-20 | মাইগ্রেশন `2026_12_20_100000_create_due_instalments_table`: নতুন টেবিল `due_instalments` (Due book, v1.23.0)। |
| 2026-12-19 | মাইগ্রেশন `2026_12_19_100000_create_auto_calls_table`: নতুন টেবিল `auto_calls` (অটো কনফার্মেশন কল, v1.22.0)। সেটিং `general.order_list_products` (v1.21.4, কলাম নয়)। |
| 2026-12-14 | মাইগ্রেশন `2026_12_14_100000_create_sync_tables`: `sync_changes`, `sync_devices`, `sync_aliases`, `sync_issues`, `sync_state`; `stock_movements.affects_total` — §২০ |
| 2026-12-13 | মাইগ্রেশন `2026_12_13_100000_create_branches`: নতুন টেবিল `branches`, `branch_user`; ৮টা টেবিলে `branch_id`; `stock_transfers.status`-এ `in_transit`, `sent_at`, `received_by`; সব পুরনো রেকর্ড → Head office; `Permissions::sync()` (Branches, See all branches) — §১৯ |
| 2026-12-12 | ডেটা মাইগ্রেশন `2026_12_12_100000_fix_steadfast_tracking_links`: Steadfast শিপমেন্টের `tracking_url` (`steadfast.com.bd/t/<code>`, কাজ করে না) → `courier_logs` (action create)-এর `consignment.tracking_link`; না পেলে NULL। টেবিল বদলায়নি। |
| 2026-12-10 | মাইগ্রেশন `2026_12_10_120000_add_seen_at_to_order_cancellations`: `order_cancellations.seen_at` TIMESTAMP NULL INDEX — অ্যাডমিন Cancellations পেজ খুললে বসে; মেন্যুর ব্যাজ = null-এর সংখ্যা। |
| 2026-12-10 | মাইগ্রেশন `2026_12_10_100000_add_cancel_purpose_to_otp_codes`: `otp_codes.purpose` ENUM-এ `cancel` (কাস্টমারের অর্ডার বাতিলে OTP)। |
| 2026-12-09 | মাইগ্রেশন `2026_12_09_120000_create_order_cancellations_table`: নতুন টেবিল `order_cancellations` (§১৮) + `Permissions::sync()` (মেন্যু Customer cancellations)। মাইগ্রেশন `2026_12_09_100000_add_otp_message_templates`: `message_templates`-এ key `otp` (SMS, en/bn)। |
| 2026-12-08 | মাইগ্রেশন `2026_12_08_110000_add_loyalty_points_to_customers`: `customers.loyalty_points` (unsigned int, ডিফল্ট 0)। ওয়ালেটের নতুন লেনদেন টাইপ `points_conversion`। নতুন সেটিং `general.points_taka_per_point` (0 = বন্ধ), `general.points_min_convert`, `homepage.show_popular_categories`, `homepage.show_popular_products` (ডিফল্ট চালু)। `legacy_imports`-এ source `customer_points` (পয়েন্ট একবারই আনা)। v1.14.1। |
| 2026-12-08 | মাইগ্রেশন `2026_12_08_100000_create_legacy_imports_table`: নতুন টেবিল `legacy_imports` (`source` পুরনো টেবিলের নাম, `legacy_id` পুরনো id, `target_id` নতুন id; unique source+legacy_id) — পুরনো সাইট থেকে ডেটা আনার মানচিত্র (`import:legacy-shop`), v1.14.0। |
| 2026-12-04 | মাইগ্রেশন নেই — নতুন সেটিং `theme.admin_style` (`mono` = অ্যাডমিন মনোক্রোম; খালি = ব্র্যান্ডের রং), v1.13.12। |
| 2026-12-04 | `add_purpose_to_pos_cash_movements` (purpose, expense_id, reason nullable) আর `create_default_role_permissions` (প্রতিটা মেন্যুর পার্মিশন + তৈরি থাকা রোলের ডিফল্ট টিক) — v1.13.11। |
| 2026-12-04 | `merge_duplicate_expense_accounts` (শুধু ডাটা, টেবিল বদলায়নি): নতুন সিস্টেম হিসাব `cash_over_short` (6050)। খরচের ক্যাটাগরির ডুপ্লিকেট হিসাব (`expcat:*`, যেমন Courier & Delivery) সিস্টেম হিসাবের সাথে মেলে কিনা দেখে, ব্যালেন্স reclassification ভাউচারে সরায় আর description-এ "Same as …" লেখে। Accounting কখনো চালু না থাকলে কিছু করে না। |
| 2026-12-03 | `weighed_items_decimal_qty` (মুদি দোকান, ওজনে বিক্রি §১৪.ঙ):
- **decimal(12,3)-এ বদলানো:**
  - products.stock, products.reorder_level, product_variants.stock
  - order_items.qty, purchase_items.qty
  - warehouse_stocks.qty, stock_movements.qty/stock_after
  - stock_transfer_items.qty, stock_count_items.system_qty/counted_qty
  - product_batches.qty_received/qty_left
  - return_items.qty, damage_records.qty, vendor_earnings.qty
- **নতুন কলাম:**
  - products.unit (string 10, ডিফল্ট 'pcs'), sold_by_weight (bool), qty_min/qty_step (decimal 10,3, nullable), scale_code (string 10, nullable, index)।
  - order_items.unit (string 10, nullable — বিক্রির সময়ের একক)। |
| 2026-12-03 | `add_avatar_to_users` (My profile): users.avatar (string, nullable) — public disk-এ `avatars/`। |
| 2026-12-03 | `add_barcode_to_products` (POS স্ক্যান): products.barcode আর product_variants.barcode (nullable, unique)। নতুন সেটিং pos.auto_print, pos.copies, pos.receipt_logo, pos.scan_sound। |
| 2026-12-03 | `create_pos_tables` (POS): pos_terminals, pos_sessions, pos_cash_movements, pos_holds, order_payments; orders-এ pos_session_id, warehouse_id, source/payment_method-এ `pos`, area_type NULL হতে পারে; রোল `cashier`; নতুন হিসাব 1040 Nagad। |
| 2026-12-03 | `security_hardening` (নিরাপত্তা অডিট): vendors.nid/payout_account/payout_details আর employees.nid/salary_account → text + encrypted (মডেলে `encrypted` cast, পুরনো মান encrypt); অ্যাকাউন্টের যাচাই করা ফোনের সাথে না মেলা customers.user_id মুছে ফেলা। |
| 2026-12-03 | `create_multivendor_tables` (ফেজ ১৫): vendors, vendor_earnings, vendor_payouts; products/categories-এ কমিশন আর অনুমোদন, order_items.vendor_id, users.type-এ vendor। নতুন হিসাব 2060, 5040। |
| 2026-12-03 | `create_hrm_tables` (ফেজ ১৪): departments, designations, employees, holidays, leave_types (+৪ ডিফল্ট), leave_requests, attendances, salary_advances, payroll_runs, payslips। নতুন হিসাব 1300 Staff advances & loans। |
| 2026-12-03 | `create_wallet_tables` (ফেজ ১৩): wallets, wallet_transactions, orders.wallet_used। নতুন হিসাব 6040 Cashback & rewards। |
| 2026-12-03 | `create_returns_damage_tables` (ফেজ ১২): return_requests, return_items, damage_records। |
| 2026-12-03 | `create_inventory_tables` (ফেজ ১১): warehouses, warehouse_stocks, stock_movements, stock_transfers(+items), stock_counts(+items), product_batches; products.reorder_level/track_batches, purchases.warehouse_id, purchase_items.batch_no/expiry_date। এখনকার স্টক Main warehouse-এ (+ opening লেজার)। |
| 2026-12-03 | `create_accounting_tables` (ফেজ ১০): accounts, journal_entries, journal_lines, supplier_payments; expenses.account_id, order_items.unit_cost, orders.vat_amount। |
| 2026-12-03 | `add_platform_owner_to_users`: users.is_platform_owner (ফেজ ৯)। নতুন সেটিং key (টেবিল বদলায়নি): `brand.logo`, `brand.logo_round`, `brand.favicon`, `general.about_en/bn`, `platform.modules`, `platform.installed_at`, `platform.installed_version`, `theme.colors`। |
| 2026-12-02 | `add_ip_to_page_views`: page_views.ip (45, index), referrer (255), browser (40), os (40) — সব NULL। Visitors লগের জন্য (মালিকের নির্দেশ); IP আগের মতোই ১৮০ দিন পর মুছে যায়। |
| 2026-12-02 | `add_address_parts_to_orders`: orders.district (80), upazila (80), area (120) — সব NULL, Order Details-এ দেখানোর জন্য। |
| 2026-12-02 | `create_demo_records_table`: demo_records (record_type, record_id; unique) — ডেমো ডাটার তালিকা। `create_notifications_table` (Filament database notifications)। `create_purchase_expense_visitor_tables`: orders.source-এ `admin`; suppliers (name, contact_person, phone, email, address, notes, is_active); purchases (purchase_no unique, supplier_id → restrict, purchase_date, status draft/ordered/received/cancelled, subtotal, other_cost, total, paid, note, received_at, received_by, created_by); purchase_items (purchase_id cascade, product_id, product_variant_id, description, qty, unit_cost, line_total); expense_categories (name unique, is_active; ৮টা ডিফল্ট); expenses (expense_category_id → restrict, expense_date, amount, method cash/bkash/bank/card/other, reference, note, created_by); page_views (visitor_id ও session_id = HMAC হ্যাশ, path, page_type, referrer_host, source, utm_campaign, device, locale, created_at — পরে যোগ: ip, referrer, browser, os; ১৮০ দিন পর মোছে)। |
| 2026-12-01 | **ফেজ ৭** (`add_marketing_to_orders`): orders.fbp, orders.fbc (VARCHAR 255 NULL), orders.capi_sent_at (DATETIME NULL)। |
| 2026-12-01 | **ফেজ ৬** (`create_courier_fraud_tables`): shipments (order_id, courier pathao/steadfast/manual, courier_name, consignment_id, tracking_code, tracking_url, cod_amount, delivery_fee, courier_status, **is_final**, sent_by, sent_at, last_synced_at, cod_settled, cod_settled_at, settlement_ref), courier_logs (shipment_id, order_id, courier, action, request, response, http_status, created_at), pathao_locations (type, pathao_id, parent_pathao_id, name; unique type+pathao_id), fraud_checks (phone, total_parcels, delivered, returned, success_ratio, breakdown, sources_ok, risk_score, risk_level, checked_by, expires_at); orders.fraud_check_id → FK (nullOnDelete)। *ডিজাইনের থেকে পার্থক্য:* fraud_checks.raw বাদ (API লগ courier_logs-এ), সময়ের কলাম DATETIME। breakdown-এ এখন শুধু `pathao` আর `internal` (Steadfast-এর অফিসিয়াল ফ্রড API নেই)। |
| 2026-12-01 | **ফেজ ৫** (`create_payment_notification_tables`, `add_requires_advance_to_orders`): payments (order_id, method bkash_pgw/cod, purpose full/advance/delivery_charge, amount, gateway_payment_id unique, trx_id unique, payer_reference, status initiated/completed/failed/cancelled/refunded, refund_trx_id, refunded_by, raw JSON), notification_logs (order_id, customer_id, phone, channel whatsapp/sms/email, provider, template_key, message, status queued/sent/delivered/read/failed, provider_message_id, error, fallback_of → self), message_templates (key, channel, locale, whatsapp_template_name, body, is_active; unique key+channel+locale); orders.requires_advance BOOLEAN। |
| 2026-12-01 | **ফেজ ৪** (`create_account_tables`): addresses (user_id, label, name, phone, address, delivery_zone_id, is_default), otp_codes (phone, purpose register/login/reset, code_hash, **expires_at DATETIME**, attempts, used_at, ip), order_calls (order_id, staff_id, result, note, callback_at), wishlists (user_id+product_id unique); reviews.customer_id → FK। ⚠️ MariaDB-তে NOT NULL TIMESTAMP-এর বদলে DATETIME ব্যবহার করতে হবে (নিজে থেকে ON UPDATE হয়ে যাওয়া এড়াতে)। |
| 2026-12-01 | **ফেজ ৩** (`create_landing_tables`): landing_pages (title, slug, locale, sections JSON = Filament Builder `[{type,data}]`, theme JSON, packages JSON `[{label,note,qty,price,free_delivery}]`, offer_price, free_delivery, require_advance, countdown_ends_at, pixel_id, seo_title, seo_description, og_image, status, published_at, softDeletes), landing_page_visits (landing_page_id+date unique, visits), incomplete_orders (phone, name, address, cart JSON, source website/landing_page, landing_page_id, ip, converted_order_id, contacted_by, status, note); orders.landing_page_id → FK। *ডিজাইনের থেকে পার্থক্য:* landing_pages.seo_* সাধারণ string (পেজ এক ভাষার), unique_visitors কলাম বাদ (সেশনভিত্তিক গণনা ক্লায়েন্টে)। |
| 2026-12-01 | **ফেজ ২ মাইগ্রেশন** (`create_order_tables`): customers, delivery_zones, coupons, orders, order_items, order_status_histories, blocked_entries। orders-এ যোগ: `stock_released`, `cancelled_at`, `coupon_code`, `email`, `delivery_zone_id`, `locale`। landing_page_id ও fraud_check_id আপাতত FK ছাড়া (টেবিল পরের ফেজে)। DeliveryZoneSeeder দুটো জোন **বন্ধ অবস্থায়, চার্জ ০** তৈরি করে — মালিক চার্জ দিয়ে চালু করবেন। |
| 2026-12-01 | **ফেজ ১ মাইগ্রেশন**: users (phone/type/is_active), settings, categories (tile_color, show_on_home), brands, products, product_images, product_variants, reviews (show_on_home), banners, pages, newsletter_subscribers |
| 2026-12-01 | প্রথম স্কিমা ডিজাইন। যোগ হয়েছে: `fraud_checks`, `order_calls`, `orders.risk_*`, `shipments.cod_settled*`, `customers` ফ্রড কাউন্টার |
| 2026-12-01 | মালিকের সিদ্ধান্ত অনুযায়ী: প্রোডাক্ট/ক্যাটাগরি/ডেলিভারি জোনের টেক্সট কলাম translatable JSON (EN ডিফল্ট + BN); `landing_pages.locale`; `customers.preferred_locale`; `message_templates.locale`; `payments` শুধু বিকাশ PGW (ম্যানুয়াল কলাম বাদ, refund কলাম যোগ); `fraud_checks.breakdown` থেকে থার্ড-পার্টি বাদ; ডেলিভারি চার্জ seed-এ কোনো পরিমাণ নেই |
