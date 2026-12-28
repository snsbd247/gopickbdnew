<?php

namespace App\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * রোলের পার্মিশন (মালিকের অনুরোধ 2026-12-04: "রোল এবং রোল পার্মিশন ঠিক করবেন")।
 *
 * - প্রতিটা মেন্যু আইটেম একটা "এরিয়া"; এরিয়ার কাজগুলো (view/create/edit/delete/export...) টিক দিয়ে রোলকে দেয়া হয়।
 * - পার্মিশনের নাম "{এরিয়া}.{কাজ}" (spatie permissions টেবিল)। Super Admin সব পারে, টিক লাগে না।
 * - কিছু পেজ শুধু Super Admin-এর (স্টাফ, রোল, API key, হিসাবের সেটিং, শুরুর ব্যালেন্স) — এগুলো টিকের বাইরে।
 * - Shareholder রোল শুধু দেখার (ReadOnlyAccess) — এডিটরে শুধু "View" টিক দেয়া যায়।
 * - আটকানো হয় সার্ভারে: Gate::before (রিসোর্সের সব CRUD), পেজের canAccess, আর কাস্টম বাটন (AppServiceProvider)।
 */
class Permissions
{
    public const ABILITIES = [
        'view' => 'View',
        'create' => 'Add',
        'edit' => 'Edit',
        'delete' => 'Delete',
        'export' => 'Export',
        'discount' => 'Any discount',
        'release' => 'Release on due',
        'all' => "See everyone's",
    ];

    /** রোলের পেজে নামের নিচে ছোট নোট: শুধু যেখানে টিকের মানে নাম দেখে বোঝা যায় না */
    public const NOTES = [
        'pos' => 'Any discount: no limit on the discount they give.',
        'pos_settings' => 'View = open and change.',
        'attendance' => 'View = open, mark attendance and see the monthly report.',
        'settings' => 'View = open and change.',
        'crm' => 'Without "See everyone\'s" they see only their own leads.',
        'emi' => 'EMI settings need Edit.',
        'garage' => 'Release on due: give the vehicle back before the bill is fully paid.',
        'garage_setup' => 'Garage settings need Edit.',
        'appointment_setup' => 'Booking settings need Edit.',
        'pharmacy_setup' => 'Settings need Edit; importing also needs Products: Add.',
        'purchase_orders' => 'Reorder suggestions need Add.',
        'bank_recon' => 'With several branches also tick "See all branches".',
    ];

    /** শুধু-দেখার রোলে (Shareholder) যে টিক দেয়া যায়: "সবারটা দেখা"-ও দেখাই */
    public const VIEW_ONLY = ['view', 'all'];

    private const CRUD = ['view', 'create', 'edit', 'delete'];

    private const VED = ['view', 'edit', 'delete'];

    /** ডিফল্ট টিক দেয়ার শর্টকাট */
    private const M = User::ROLE_MANAGER;

    private const O = User::ROLE_ORDER_STAFF;

    private const C = User::ROLE_CASHIER;

    private const S = User::ROLE_SHAREHOLDER;

    private const R = User::ROLE_RIDER;

    private const SR = User::ROLE_SR;

    private const ME = User::ROLE_MECHANIC;

    /**
     * গ্রুপ আর ক্রম সাইডবারের (AdminNavigation) মতো — রোলের পেজে খুঁজে পেতে সহজ (v1.53.0; টেস্ট মিলিয়ে দেখে)।
     * key => [লেবেল, মেন্যু গ্রুপ, মডিউল (null = সবসময়), ক্লাসগুলো, কাজগুলো, [রোল => কোন কাজগুলো ডিফল্টে]]
     * ডিফল্টগুলো পুরনো (কোডে বাঁধা) রোলের সাথে হুবহু মেলে — কারো অ্যাক্সেস হঠাৎ বদলায় না।
     */
    public static function areas(): array
    {
        $all = fn (array $a) => [self::M => $a, self::S => ['view']];

        return [
            // ---------- General (সবার উপরে)
            'dashboard' => ['Dashboard', 'General', null, [Pages\Dashboard::class], ['view'], [self::M => ['view'], self::O => ['view'], self::S => ['view']]],
            'ai_assistant' => ['AI assistant (ask about the shop)', 'General', 'ai_assistant', [Pages\AiAssistantPage::class], ['view'], [self::M => ['view']]],
            // ---------- Online orders
            'orders' => ['Orders', 'Online orders', null, [Resources\OrderResource::class], ['view', 'create', 'edit', 'export'],
                [self::M => ['view', 'create', 'edit', 'export'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            'cancellations' => ['Customer cancellations', 'Online orders', 'storefront', [Resources\OrderCancellationResource::class], ['view', 'edit'],
                [self::M => ['view', 'edit'], self::O => ['view', 'edit'], self::S => ['view']]],
            'abandoned_carts' => ['Abandoned carts', 'Online orders', 'storefront', [Resources\IncompleteOrderResource::class], self::VED,
                [self::M => self::VED, self::O => self::VED, self::S => ['view']]],
            'subscriptions' => ['Subscriptions', 'Online orders', 'preorder', [Resources\SubscriptionResource::class], ['view', 'create', 'edit'],
                [self::M => ['view', 'create', 'edit'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            // ---------- Shop sales (POS আর দোকানের ইনভয়েস)
            'sales' => ['Sales (shop invoices)', 'Shop sales', 'store_sales', [Resources\SaleResource::class], ['view', 'create', 'edit', 'export', 'discount'],
                [self::M => ['view', 'create', 'edit', 'export', 'discount'], self::O => ['view', 'create'], self::C => ['view', 'create'], self::S => ['view']]],
            'pos' => ['Sell (POS)', 'Shop sales', 'pos', [Pages\Pos\PointOfSale::class], ['view', 'discount'], [self::M => ['view', 'discount'], self::C => ['view']]],
            'pos_shifts' => ['Shifts (all cashiers)', 'Shop sales', 'pos', [Resources\PosSessionResource::class], self::VED, $all(self::VED)],
            'pos_report' => ['POS report', 'Shop sales', 'pos', [Pages\Pos\PosReport::class], ['view'], $all(['view'])],
            'my_sales' => ['My sales report (own bills only)', 'Shop sales', 'pos', [], ['view'], [self::C => ['view']]],
            'pos_counters' => ['Counters', 'Shop sales', 'pos', [Resources\PosTerminalResource::class], self::CRUD, [self::M => self::CRUD]],
            'pos_settings' => ['POS settings', 'Shop sales', 'pos', [Pages\Pos\PosSettings::class], ['view'], [self::M => ['view']]],
            // ---------- Customers
            'social_inbox' => ['Social inbox (Facebook, Instagram, WhatsApp)', 'Customers', 'social_inbox', [Pages\SocialInboxPage::class], ['view', 'edit', 'delete'],
                [self::M => ['view', 'edit', 'delete'], self::O => ['view', 'edit'], self::S => ['view']]],
            'crm' => ['Leads (possible customers)', 'Customers', 'crm', [Resources\LeadResource::class], ['view', 'create', 'edit', 'delete', 'all'], [self::M => ['view', 'create', 'edit', 'delete', 'all'], self::O => ['view', 'create', 'edit'], self::S => ['view', 'all']]],
            'customers' => ['Customers & ledger', 'Customers', null, [Resources\CustomerResource::class, Pages\Ledgers\CustomerLedger::class], ['view', 'edit', 'delete', 'export'],
                [self::M => ['view', 'edit', 'delete', 'export'], self::O => ['view', 'edit'], self::S => ['view']]],
            'quotations' => ['Quotations', 'Customers', 'quotations', [Resources\QuotationResource::class], ['view', 'create', 'edit', 'delete', 'discount'],
                [self::M => ['view', 'create', 'edit', 'delete', 'discount'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            'feedback' => ['Customer feedback', 'Customers', 'feedback', [Resources\FeedbackResource::class], ['view'], [self::M => ['view'], self::O => ['view'], self::S => ['view']]],
            'members' => ['Members and their cards', 'Customers', 'membership', [Resources\MemberResource::class], ['view', 'create', 'edit', 'delete'], [self::M => ['view', 'create', 'edit', 'delete'], self::O => ['view', 'create'], self::S => ['view'], self::C => ['view', 'create']]],
            'member_tiers' => ['Member tiers and their discount', 'Customers', 'membership', [Resources\MemberTierResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'due_book' => ['Due book', 'Customers', 'due_book', [Pages\DueBook::class], ['view', 'edit'], [self::M => ['view', 'edit'], self::S => ['view']]],
            'emi' => ['EMI (sale on instalments)', 'Customers', 'emi', [Resources\EmiPlanResource::class, Pages\Emi\EmiSettings::class], ['view', 'create', 'edit', 'delete'], [self::M => ['view', 'create', 'edit', 'delete'], self::O => ['view', 'create'], self::S => ['view']]],
            'wallets' => ['Customer wallets', 'Customers', 'wallet', [Resources\WalletResource::class], ['view', 'edit'], $all(['view', 'edit'])],
            'dealers' => ['Dealers (wholesale)', 'Customers', 'wholesale', [Resources\DealerResource::class], ['view', 'edit'], [self::M => ['view', 'edit'], self::S => ['view']]],
            'helpdesk' => ['Helpdesk', 'Customers', 'helpdesk', [Resources\TicketResource::class], ['view', 'create', 'edit'],
                [self::M => ['view', 'create', 'edit'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            // ---------- Field sales
            'my_route' => ['My route (SR\'s own shops & orders)', 'Field sales', 'field_sales', [Pages\Field\MyRoute::class], ['view'], [self::SR => ['view']]],
            'sr_routes' => ['SR routes', 'Field sales', 'field_sales', [Resources\SrRouteResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'field_sales' => ['Field sales report, targets & settings', 'Field sales', 'field_sales', [Pages\FieldSalesReport::class], ['view', 'edit'], [self::M => ['view', 'edit'], self::S => ['view']]],
            // ---------- Products
            'products' => ['Products', 'Products', null, [Resources\ProductResource::class], self::CRUD, $all(self::CRUD)],
            'categories' => ['Categories', 'Products', null, [Resources\CategoryResource::class], self::CRUD, $all(self::CRUD)],
            'brands' => ['Brands', 'Products', null, [Resources\BrandResource::class], self::CRUD, $all(self::CRUD)],
            'landing_pages' => ['Landing pages', 'Products', 'landing_pages', [Resources\LandingPageResource::class], self::CRUD, $all(self::CRUD)],
            // ---------- Inventory
            'find_product' => ['Find product (which shelf)', 'Inventory', 'locations', [Pages\FindProduct::class], ['view'], $all(['view']) + [self::C => ['view']]],
            'stock' => ['Stock levels', 'Inventory', null, [Pages\StockLevels::class], ['view'], $all(['view'])],
            'stock_movements' => ['Stock movements', 'Inventory', 'inventory', [Resources\StockMovementResource::class], self::VED, $all(self::VED)],
            'transfers' => ['Transfers', 'Inventory', 'inventory', [Resources\StockTransferResource::class], self::CRUD, $all(self::CRUD)],
            'stock_counts' => ['Stock counts', 'Inventory', 'inventory', [Resources\StockCountResource::class], self::CRUD, $all(self::CRUD)],
            'locations' => ['Rooms, racks & shelves (set up and place products)', 'Inventory', 'locations', [Resources\StockLocationResource::class], self::CRUD, [self::M => self::CRUD, self::O => ['view', 'edit'], self::S => ['view']]],
            'batches' => ['Batches & expiry', 'Inventory', 'inventory', [Resources\ProductBatchResource::class], self::VED, $all(self::VED)],
            'production' => ['Production (make products)', 'Inventory', 'production', [Resources\ProductionRunResource::class], ['view', 'create'], [self::M => ['view', 'create'], self::S => ['view']]],
            'warehouses' => ['Warehouses', 'Inventory', 'inventory', [Resources\WarehouseResource::class], self::CRUD, $all(self::CRUD)],
            'branches' => ['Branches', 'Inventory', 'branches', [Resources\BranchResource::class], ['view', 'create', 'edit'], [self::M => ['view', 'create', 'edit'], self::S => ['view']]],
            'all_branches' => ['See all branches (others see only their own)', 'Inventory', 'branches', [], ['view'], [self::M => ['view'], self::S => ['view']]],
            // ---------- Serial & warranty
            'serials' => ['Serial numbers & serial report', 'Serial & warranty', 'serials', [Resources\ProductSerialResource::class, Pages\SerialReport::class], self::VED,
                [self::M => self::VED, self::O => ['view', 'edit'], self::S => ['view'], self::C => ['view']]],
            'warranty' => ['Warranty check & claims', 'Serial & warranty', 'serials', [Pages\WarrantyCheck::class, Resources\WarrantyClaimResource::class], ['view', 'create', 'edit'],
                [self::M => ['view', 'create', 'edit'], self::O => ['view', 'create', 'edit'], self::S => ['view'], self::C => ['view', 'create']]],
            // ---------- Bookings
            'appointments' => ['Appointments', 'Bookings', 'appointments', [Resources\AppointmentResource::class], ['view', 'create', 'edit'], [self::M => ['view', 'create', 'edit'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            'appointment_setup' => ['Booking services and settings', 'Bookings', 'appointments', [Resources\AppointmentServiceResource::class, Pages\Appointments\AppointmentSettings::class], self::CRUD, [self::M => self::CRUD, self::O => ['view']]],
            'contracts' => ['Service contracts and their bills', 'Bookings', 'contracts', [Resources\ContractResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'rentals' => ['Rentals and calendar', 'Bookings', 'rentals', [Resources\RentalResource::class, Pages\Rentals\RentalCalendar::class], self::CRUD, [self::M => self::CRUD, self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            'rental_items' => ['Rental items and prices', 'Bookings', 'rentals', [Resources\RentalItemResource::class], self::CRUD, [self::M => self::CRUD, self::O => ['view'], self::S => ['view']]],
            // ---------- Pharmacy
            'pharmacy_returns' => ['Medicine expiry & returns to the company', 'Pharmacy', 'pharmacy', [Pages\Pharmacy\ExpiryReturn::class, Resources\CompanyReturnResource::class], ['view', 'create', 'edit'], [self::M => ['view', 'create', 'edit'], self::S => ['view']]],
            'prescriptions' => ['Prescription register', 'Pharmacy', 'pharmacy', [Resources\PrescriptionResource::class], ['view'], [self::M => ['view'], self::C => ['view']]],
            'refills' => ['Regular patients and refill reminders', 'Pharmacy', 'pharmacy', [Resources\RefillResource::class], self::CRUD, [self::M => self::CRUD, self::C => ['view', 'create', 'edit']]],
            'pharmacy_report' => ['Pharmacy report (sale, profit, expiry loss)', 'Pharmacy', 'pharmacy', [Pages\Pharmacy\PharmacyReport::class], ['view'], $all(['view'])],
            'pharmacy_setup' => ['Import medicines, pharmacy settings', 'Pharmacy', 'pharmacy', [Pages\Pharmacy\ImportMedicines::class, Pages\Pharmacy\PharmacySettings::class], ['view', 'edit'], [self::M => ['view', 'edit']]],
            // ---------- Garage
            'garage' => ['Garage: job cards, vehicles, work board', 'Garage', 'garage', [Resources\GarageJobResource::class, Resources\VehicleResource::class, Pages\Garage\WorkBoard::class], ['view', 'create', 'edit', 'release'],
                [self::M => ['view', 'create', 'edit', 'release'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            'garage_my_work' => ['My work (mechanic\'s own work, no prices)', 'Garage', 'garage', [Pages\Garage\MyWork::class], ['view'], [self::ME => ['view'], self::M => ['view']]],
            'garage_report' => ['Garage report (income and profit)', 'Garage', 'garage', [Pages\Garage\GarageReport::class], ['view'], $all(['view'])],
            'garage_setup' => ['Work list, packages, garage settings', 'Garage', 'garage', [Resources\GarageServiceResource::class, Resources\GaragePackageResource::class, Pages\Garage\GarageSettings::class], self::CRUD, [self::M => self::CRUD, self::O => ['view']]],
            // ---------- Service
            'repairs' => ['Repair jobs', 'Service', 'repairs', [Resources\RepairJobResource::class], ['view', 'create', 'edit'], [self::M => ['view', 'create', 'edit'], self::O => ['view', 'create', 'edit'], self::S => ['view']]],
            // ---------- Returns
            'returns' => ['Returns', 'Returns', 'returns', [Resources\ReturnRequestResource::class], self::CRUD, $all(self::CRUD)],
            'damage' => ['Damaged stock', 'Returns', 'returns', [Resources\DamageRecordResource::class], self::CRUD, $all(self::CRUD)],
            'returns_report' => ['Returns report', 'Returns', 'returns', [Pages\ReturnsReport::class], ['view'], $all(['view'])],
            // ---------- Delivery
            'shipments' => ['Shipments & COD', 'Delivery', 'storefront', [Resources\ShipmentResource::class], self::VED,
                [self::M => self::VED, self::O => self::VED, self::S => ['view']]],
            'riders' => ['Riders & cash from riders', 'Delivery', 'riders', [Resources\RiderResource::class], ['view', 'edit'],
                [self::M => ['view', 'edit'], self::O => ['view', 'edit'], self::S => ['view']]],
            'my_deliveries' => ['My deliveries (rider\'s own parcels)', 'Delivery', 'riders', [Pages\Rider\MyDeliveries::class], ['view'], [self::R => ['view']]],
            // ---------- Purchases
            'purchases' => ['Purchases', 'Purchases', 'purchases', [Resources\PurchaseResource::class], self::CRUD, $all(self::CRUD)],
            'purchase_orders' => ['Purchase orders & reorder', 'Purchases', 'purchase_orders', [Resources\PurchaseOrderResource::class, Pages\ReorderSuggestions::class], ['view', 'create', 'edit', 'delete'], [self::M => ['view', 'create', 'edit', 'delete'], self::S => ['view']]],
            'suppliers' => ['Suppliers & ledger', 'Purchases', 'purchases', [Resources\SupplierResource::class, Pages\Ledgers\SupplierLedger::class], self::CRUD, $all(self::CRUD)],
            // ---------- Accounts
            'payments' => ['Online payments', 'Accounts', 'storefront', [Resources\PaymentResource::class], ['view'], $all(['view'])],
            'expenses' => ['Expenses', 'Accounts', 'expenses', [Resources\ExpenseResource::class], self::CRUD, $all(self::CRUD)],
            'expense_categories' => ['Expense categories', 'Accounts', 'expenses', [Resources\ExpenseCategoryResource::class], self::CRUD, $all(self::CRUD)],
            'vouchers' => ['Vouchers', 'Accounts', 'accounting', [Resources\JournalEntryResource::class], self::CRUD, $all(self::CRUD)],
            'chart_of_accounts' => ['Chart of accounts', 'Accounts', 'accounting', [Resources\AccountResource::class], self::CRUD, $all(self::CRUD)],
            'budgets' => ['Budget', 'Accounts', 'budgets', [Pages\BudgetPage::class], ['view', 'edit'], [self::M => ['view', 'edit'], self::S => ['view']]],
            'loans' => ["Loans and owners' money", 'Accounts', 'loans', [Resources\LoanResource::class, Resources\OwnerMoveResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'fixed_assets' => ['Fixed assets', 'Accounts', 'fixed_assets', [Resources\FixedAssetResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'fleet' => ['Own vehicles', 'Accounts', 'fleet', [Resources\FleetVehicleResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'bank_recon' => ['Bank reconciliation', 'Accounts', 'bank_recon', [Pages\BankReconciliation::class], ['view', 'edit'], [self::M => ['view', 'edit']]],
            'accounting_reports' => ['Accounting reports', 'Accounts', 'accounting', [Pages\AccountingReports::class], ['view'], $all(['view'])],
            'vat_mushak' => ['VAT Mushak (registers & return)', 'Accounts', 'vat_mushak', [Pages\VatMushak::class], ['view'], $all(['view'])],
            // ---------- Reports
            'reports' => ['Sales & profit', 'Reports', null, [Pages\Reports::class], ['view'], $all(['view'])],
            'visitors' => ['Visitors', 'Reports', 'visitors', [Pages\Visitors::class], ['view'], $all(['view'])],
            'mis' => ['MIS reports (all)', 'Reports', null, [Pages\MisReports::class], ['view'], $all(['view'])],
            // ---------- Marketing
            'coupons' => ['Coupons', 'Marketing', null, [Resources\CouponResource::class], self::CRUD, $all(self::CRUD)],
            'offers' => ['Offers (flash sale, combo, gift)', 'Marketing', 'offers', [Resources\OfferResource::class], self::CRUD, [self::M => self::CRUD, self::S => ['view']]],
            'sms_campaigns' => ['SMS campaigns (sending costs money)', 'Marketing', 'sms_campaigns', [Resources\SmsCampaignResource::class, Resources\SmsOptOutResource::class], ['view', 'create', 'edit', 'delete'], [self::M => ['view', 'create', 'edit', 'delete'], self::S => ['view']]],
            'gift_cards' => ['Gift cards & vouchers', 'Marketing', 'gift_cards', [Resources\GiftCardResource::class], ['view', 'create', 'edit'], [self::M => ['view', 'create', 'edit'], self::S => ['view']]],
            'affiliates' => ['Affiliates & payouts', 'Marketing', 'affiliate', [Resources\AffiliateResource::class, Resources\AffiliatePayoutResource::class], ['view', 'edit'], [self::M => ['view', 'edit'], self::S => ['view']]],
            'banners' => ['Banners', 'Marketing', 'storefront', [Resources\BannerResource::class], self::CRUD, [self::M => self::CRUD]],
            'reviews' => ['Reviews', 'Marketing', 'storefront', [Resources\ReviewResource::class], self::CRUD, $all(self::CRUD)],
            'newsletter' => ['Newsletter', 'Marketing', 'storefront', [Resources\NewsletterSubscriberResource::class], self::VED, [self::M => self::VED]],
            'app_push' => ['App & push notifications', 'Marketing', 'customer_app', [Pages\AppPush::class], ['view', 'create'], [self::M => ['view', 'create'], self::O => ['view']]],
            'message_templates' => ['Message templates', 'Marketing', null, [Resources\MessageTemplateResource::class], ['view', 'edit'], [self::M => ['view', 'edit']]],
            'message_log' => ['Message log', 'Marketing', null, [Resources\NotificationLogResource::class], ['view'],
                [self::M => ['view'], self::O => ['view'], self::S => ['view']]],
            // ---------- Marketplace
            'vendors' => ['Vendors, products & payouts', 'Marketplace', 'multivendor',
                [Resources\VendorResource::class, Pages\ProductApprovals::class, Resources\VendorEarningResource::class, Resources\VendorPayoutResource::class], self::CRUD, [self::M => self::CRUD]],
            // ---------- HR
            'employees' => ['Employees', 'HR', 'hrm', [Resources\EmployeeResource::class], self::CRUD, $all(self::CRUD)],
            'attendance' => ['Attendance', 'HR', 'hrm', [Pages\AttendanceSheet::class], ['view'], $all(['view'])],
            'roster' => ['Shift roster', 'HR', 'hrm', [Pages\ShiftRosterPage::class], ['view', 'edit'], [self::M => ['view', 'edit']]],
            'attendance_devices' => ['Attendance machines', 'HR', 'biometric', [Resources\AttendanceDeviceResource::class], self::CRUD, [self::M => self::CRUD]],
            'leave' => ['Leave', 'HR', 'hrm', [Resources\LeaveRequestResource::class], self::CRUD, $all(self::CRUD)],
            'tasks' => ['Staff tasks (give and follow up)', 'HR', 'hrm', [Resources\StaffTaskResource::class], self::CRUD, [self::M => self::CRUD]],
            'payroll' => ['Payroll & salary advances', 'HR', 'hrm', [Resources\PayrollRunResource::class, Resources\SalaryAdvanceResource::class], self::CRUD, $all(self::CRUD)],
            'commission' => ['Sales commission', 'HR', 'hrm', [Pages\CommissionPage::class], ['view', 'edit'], [self::M => ['view', 'edit']]],
            'recruitment' => ['Jobs and applications', 'HR', 'recruitment', [Resources\JobPostResource::class, Resources\JobApplicantResource::class], self::CRUD, [self::M => self::CRUD]],
            'hr_setup' => ['Holidays, shifts, leave types, departments', 'HR', 'hrm',
                [Resources\HolidayResource::class, Resources\ShiftResource::class, Resources\LeaveTypeResource::class, Resources\DepartmentResource::class], self::CRUD, $all(self::CRUD)],
            // ---------- Staff & Roles (বাকিটা শুধু Super Admin)
            'activity_log' => ['Activity log (who changed what)', 'Staff & Roles', null, [Resources\ActivityLogResource::class], ['view'], []],
            // ---------- Settings (দেখা = খোলা ও সেভ)
            'settings' => ['Shop, homepage and theme settings', 'Settings', null, [Pages\SettingsHub::class, Pages\GeneralSettings::class, Pages\HomepageSettings::class, Pages\ThemeSettings::class], ['view'], [self::M => ['view']]],
            'site_setup' => ['Delivery zones, website pages, blocked list', 'Settings', 'storefront',
                [Resources\DeliveryZoneResource::class, Resources\PageResource::class, Resources\BlockedEntryResource::class], self::CRUD, [self::M => self::CRUD]],
        ];
    }

    /** শুধু Super Admin (টিকের বাইরে) — এডিটরে তালিকা হিসেবে দেখায় */
    public const SUPER_ADMIN_ONLY = [
        'Staff', 'Roles & permissions', 'API keys (payment, SMS, courier)', 'Backups', 'Offline sync', 'Accounting settings', 'Opening balances', 'Marketplace settings', 'Order refunds',
    ];

    /** সেই এরিয়াগুলো যাদের মডিউল চালু (বন্ধ মডিউলের এরিয়া এডিটরে দেখায় না) */
    public static function activeAreas(): array
    {
        return array_filter(self::areas(), fn ($a) => $a[2] === null || Modules::enabled($a[2]));
    }

    public static function keyFor(string $class): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::areas() as $key => $a) {
                foreach ($a[3] as $c) {
                    $map[$c] = $key;
                }
            }
        }

        return $map[$class] ?? null;
    }

    /** মডেল ক্লাস → এরিয়া (Gate::before-এর জন্য; রিসোর্সের মডেল থেকে) */
    public static function keyForModel(string $model): ?string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            foreach (self::areas() as $key => $a) {
                foreach ($a[3] as $c) {
                    if (is_subclass_of($c, \Filament\Resources\Resource::class)) {
                        $map[$c::getModel()] ??= $key;
                    }
                }
            }
        }

        return $map[$model] ?? null;
    }

    /** এরিয়ার মডিউল (null = সবসময় চালু) */
    public static function moduleOf(string $key): ?string
    {
        static $map = null;
        $map ??= array_map(fn ($a) => $a[2], self::areas());

        return $map[$key] ?? null;
    }

    public static function allows(?User $u, string $key, string $ability = 'view'): bool
    {
        if (! $u || ! $u->isAdmin() || ! $u->is_active) {
            return false;
        }
        // Developer মডিউল বন্ধ রাখলে সেই এরিয়া কারো জন্য নয় — Super Admin-ও না (মেনু থেকেও লুকায়; মালিক 2026-12-24)
        if (($module = self::moduleOf($key)) && ! Modules::enabled($module)) {
            return false;
        }
        if ($u->isSuperAdmin()) {
            return true;
        }

        // spatie: রোলগুলো মডেলে একবার লোড হয়, পার্মিশনের তালিকা ক্যাশে — প্রতিবার DB নয়
        return $u->checkPermissionTo("$key.$ability", 'web');
    }

    /** পেজ/রিসোর্স খোলা যাবে কিনা (canAccess থেকে) — এরিয়া না থাকলে শুধু Super Admin */
    /** তালিকার ভেতরের সুইচ/ঘর (ToggleColumn...): সেই মেন্যুর "Edit" টিক। অ্যাডমিন প্যানেলের বাইরে (ভেন্ডর) নিজের নিয়ম চলে। */
    public static function canEditInline(?string $model): bool
    {
        $u = auth()->user();
        if (! $u instanceof User || ! $u->isAdmin()) {
            return true;
        }
        if (ReadOnlyAccess::active()) {
            return false;
        }
        $key = $model ? self::keyForModel($model) : null;

        return ! $key || self::allows($u, $key, in_array('edit', self::areas()[$key][4], true) ? 'edit' : 'view');
    }

    public static function canOpen(string $class): bool
    {
        $u = auth()->user();
        $key = self::keyFor($class);

        return $key ? self::allows($u, $key, 'view') : (bool) $u?->isSuperAdmin();
    }

    public static function can(string $key, string $ability = 'view'): bool
    {
        return self::allows(auth()->user(), $key, $ability);
    }

    /** Gate ability → আমাদের কাজ */
    public static function abilityFor(string $gateAbility): ?string
    {
        return match ($gateAbility) {
            'viewAny', 'view' => 'view',
            'create', 'replicate' => 'create',
            'update', 'reorder', 'restore', 'restoreAny' => 'edit',
            'delete', 'deleteAny', 'forceDelete', 'forceDeleteAny' => 'delete',
            default => null,
        };
    }

    /** Filament-এর নিজের সাধারণ বাটনের ক্লাস — এগুলো রিসোর্সের can*() → Gate দিয়ে আগে থেকেই দেখা হয় */
    public const BUILT_IN_ACTIONS = [
        \Filament\Actions\CreateAction::class, \Filament\Actions\EditAction::class, \Filament\Actions\ViewAction::class,
        \Filament\Actions\DeleteAction::class, \Filament\Actions\ForceDeleteAction::class, \Filament\Actions\RestoreAction::class,
        \Filament\Actions\ReplicateAction::class,
        \Filament\Tables\Actions\CreateAction::class, \Filament\Tables\Actions\EditAction::class, \Filament\Tables\Actions\ViewAction::class,
        \Filament\Tables\Actions\DeleteAction::class, \Filament\Tables\Actions\ForceDeleteAction::class, \Filament\Tables\Actions\RestoreAction::class,
        \Filament\Tables\Actions\ReplicateAction::class, \Filament\Tables\Actions\AttachAction::class, \Filament\Tables\Actions\DetachAction::class,
        \Filament\Tables\Actions\AssociateAction::class, \Filament\Tables\Actions\DissociateAction::class,
        \Filament\Tables\Actions\DeleteBulkAction::class, \Filament\Tables\Actions\ForceDeleteBulkAction::class, \Filament\Tables\Actions\RestoreBulkAction::class,
        \Filament\Tables\Actions\DetachBulkAction::class, \Filament\Tables\Actions\DissociateBulkAction::class,
    ];

    /** পেজের ফর্মের বাটন (Save / Create / Create & add another / Cancel) — নিজের কোনো কাজ নেই, পেজ নিজেই canCreate/canEdit দেখে */
    private const FORM_ACTIONS = ['save', 'create', 'createAnother', 'cancel'];

    /**
     * সাধারণ বাটন কিনা — শুধু নামে নয় (নাম 'delete'/'cancel' হলেই ছাড় নয়, v1.39.7):
     * Filament-এর নিজের ক্লাস, অথবা পেজের ফর্ম-বাটন যার নিজের action ফাংশন নেই।
     */
    public static function isStandardAction(object $action): bool
    {
        if (self::isBuiltInAction($action)) {
            return true;
        }

        return ! $action instanceof \Filament\Tables\Actions\Action && ! $action instanceof \Filament\Tables\Actions\BulkAction
            && method_exists($action, 'getName') && in_array($action->getName(), self::FORM_ACTIONS, true)
            && method_exists($action, 'getActionFunction') && $action->getActionFunction() === null;
    }

    /** Filament-এর নিজের ক্লাস কিনা (বাটন তৈরির সময়েই জানা যায়) */
    public static function isBuiltInAction(object $action): bool
    {
        foreach (self::BUILT_IN_ACTIONS as $class) {
            if ($action instanceof $class) {
                return true;
            }
        }

        return false;
    }

    /**
     * রিসোর্স পেজের নিজস্ব বাটন: রপ্তানি = Export, দেখা/প্রিন্ট = View, বাকি সব (Confirm, Send, Receive...) = Edit।
     * রিসোর্সের বাইরের পেজে (POS, রিপোর্ট, সেটিংস) পেজ খুলতে পারলেই বাটনও চলে।
     */
    public static function actionAllowed(?string $name, mixed $livewire): bool
    {
        $u = auth()->user();
        if (! $u instanceof User || ! $u->isAdmin() || $u->isSuperAdmin() || ! is_object($livewire) || ! method_exists($livewire, 'getResource')) {
            return true;
        }
        $key = self::keyFor($livewire::getResource());
        if (! $key) {
            return true;
        }
        $abilities = self::areas()[$key][4];
        $what = match (true) {
            (bool) preg_match('/export|download|csv/i', (string) $name) => in_array('export', $abilities, true) ? 'export' : 'view',
            // "cancel…" নিজস্ব বাটন (পারচেজ/ট্রান্সফার বাতিল) = বদল, শুধু দেখা নয়
            ReadOnlyAccess::safeAction($name) && ! preg_match('/^cancel/i', (string) $name) => 'view',
            default => in_array('edit', $abilities, true) ? 'edit' : 'view',
        };

        return self::allows($u, $key, $what);
    }

    /** রোল এডিটরে লক থাকা রোল */
    public static function isLocked(string $role): bool
    {
        return $role === User::ROLE_SUPER_ADMIN;
    }

    /**
     * পার্মিশনের সারি তৈরি; নতুন তৈরি হলে ডিফল্ট রোলগুলোকে দেয়া (পুরনো টিক কখনো বদলায় না)।
     * মাইগ্রেশন আর RolesSeeder থেকে চলে।
     */
    public static function sync(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        // একবারে পড়ে শুধু নতুনগুলো (প্রতিটা পেজ/টেস্টে চললেও ১টা কুয়েরি)
        $existing = array_flip(\Illuminate\Support\Facades\DB::table('permissions')->where('guard_name', 'web')->pluck('name')->all());
        $missing = [];
        foreach (self::areas() as $key => [, , , , $abilities, $defaults]) {
            foreach ($abilities as $ab) {
                if (! isset($existing["$key.$ab"])) {
                    $missing["$key.$ab"] = array_keys(array_filter($defaults, fn ($abs) => in_array($ab, $abs, true)));
                }
            }
        }
        if (! $missing) {
            return;
        }
        $roles = [];
        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_MANAGER, User::ROLE_ORDER_STAFF, User::ROLE_CASHIER, User::ROLE_SHAREHOLDER, User::ROLE_RIDER, User::ROLE_SR, User::ROLE_MECHANIC] as $r) {
            $roles[$r] = Role::findOrCreate($r, 'web');
        }
        $now = now();
        \Illuminate\Support\Facades\DB::table('permissions')->insert(array_map(fn ($n) => ['name' => $n, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now], array_keys($missing)));
        $ids = \Illuminate\Support\Facades\DB::table('permissions')->where('guard_name', 'web')->whereIn('name', array_keys($missing))->pluck('id', 'name');
        $rows = [];
        foreach ($missing as $name => $roleNames) {
            foreach ($roleNames as $r) {
                $rows[] = ['permission_id' => $ids[$name], 'role_id' => $roles[$r]->id];
            }
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            \Illuminate\Support\Facades\DB::table('role_has_permissions')->insertOrIgnore($chunk);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
