<?php

namespace App\Filament\Support;

use App\Filament\Pages;
use App\Filament\Resources;
use App\Models\Order;
use App\Support\SalesChannels;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;

/**
 * সাইডবার — মালিকের স্যাম্পলের ক্রম (UI.md §৩.ক):
 * Dashboard · Orders · Products · Categories · Landing Pages · Customers⌄ (+ ledger) ·
 * Inventory⌄ · Couriers⌄ · Payments⌄ · Marketing⌄ · Notifications⌄ · Reports⌄ ·
 * POS⌄ (মডিউল চালু থাকলে) · প্রতিটা আইটেম রোলের পার্মিশন মেনে (App\Support\Permissions) · Purchases⌄ (Purchases · Suppliers · Supplier ledger) · Expenses⌄ · Staff & Roles⌄ · Settings
 */
class AdminNavigation
{
    /** @param class-string $resource */
    private static function res(string $resource, string $label, ?string $icon = null, int $sort = 0, ?string $url = null, array $alsoActive = []): NavigationItem
    {
        $routes = array_map(fn ($r) => $r::getRouteBaseName().'.*', [$resource, ...$alsoActive]);

        return NavigationItem::make($label)
            ->icon($icon)
            ->url($url ?? $resource::getUrl())
            ->isActiveWhen(fn () => $url ? request()->fullUrlIs($url) : request()->routeIs(...$routes))
            ->visible(fn () => ! SalesChannels::blocked($resource) && $resource::canAccess())
            ->sort($sort);
    }

    /** @param class-string $page */
    private static function page(string $page, string $label, ?string $icon = null, int $sort = 0, ?string $url = null, array $alsoActive = []): NavigationItem
    {
        return NavigationItem::make($label)
            ->icon($icon)
            ->url($url ?? $page::getUrl())
            ->isActiveWhen(fn () => $url ? request()->fullUrlIs($url) : (request()->routeIs($page::getRouteName()) || collect($alsoActive)->contains(fn ($r) => request()->routeIs($r))))
            ->visible(fn () => ! SalesChannels::blocked($page) && $page::canAccess())
            ->sort($sort);
    }

    /**
     * লগইনের পরে প্রথম পেজ: Dashboard দেখার পার্মিশন না থাকলে মেন্যুর প্রথম খোলা যায় এমন পেজ
     * (যেমন Cashier → POS)। রোলের পার্মিশন — App\Support\Permissions।
     */
    public static function homeUrl(): ?string
    {
        foreach ([Pages\Pos\PointOfSale::class, Resources\OrderResource::class, Pages\Rider\MyDeliveries::class, Pages\Field\MyRoute::class, Resources\GarageJobResource::class, Pages\Garage\MyWork::class, Resources\ProductResource::class, Pages\MisReports::class, Pages\Reports::class, Pages\StockLevels::class] as $c) {
            if (! SalesChannels::blocked($c) && $c::canAccess()) {
                return $c === Pages\MisReports::class && Pages\MisReports::ownOnly() ? Pages\MisReports::getUrl(['cat' => 'sales']) : $c::getUrl();
            }
        }

        // বাকি সব রোল (যেমন শুধু HR বা শুধু Purchases): মেনুর প্রথম লাইন যেটা সে খুলতে পারে (v1.53.0; আগে নিজের প্রোফাইলে যেত)
        $later = null;
        foreach (self::build(new NavigationBuilder)->getNavigation() as $group) {
            foreach ($group->getItems() as $item) {
                if ($item->isVisible() && ($url = $item->getUrl())) {
                    if ($item->getLabel() !== 'My HR') {
                        return $url;
                    }
                    $later ??= $url; // নিজের হাজিরা/ছুটির পেজ সবার থাকে — কাজের মেনু থাকলে সেটাই আগে
                }
            }
        }

        return $later;
    }

    /** MIS Reports⌄: প্রতিটা বিভাগ এক লাইন (Summary, Sales, Stock, ...) */
    private static function misItems(): array
    {
        $current = request()->routeIs(Pages\MisReports::getRouteName()) ? (string) request()->query('cat', 'summary') : null;

        return collect(\App\Services\Report\MisReport::CATALOG)->map(fn ($c, $cat) => NavigationItem::make($c[0])
            ->url(Pages\MisReports::getUrl(['cat' => $cat]))
            ->isActiveWhen(fn () => $current === $cat)
            ->visible(fn () => Pages\MisReports::canAccess() && ! Pages\MisReports::ownOnly())
        )->values()->all();
    }

    public static function build(NavigationBuilder $b): NavigationBuilder
    {
        $settingsRoutes = [
            Pages\GeneralSettings::getRouteName(), Pages\IntegrationSettings::getRouteName(), Pages\HomepageSettings::getRouteName(), Pages\ThemeSettings::getRouteName(), Pages\BackupSettings::getRouteName(), Pages\ModuleSettings::getRouteName(), Pages\MarketplaceSettings::getRouteName(),
            Resources\DeliveryZoneResource::getRouteBaseName().'.*', Resources\PageResource::getRouteBaseName().'.*',
            Resources\BlockedEntryResource::getRouteBaseName().'.*',
        ];

        // মেনু কাজ ধরে গোছানো (মালিক 2026-12-21, "menu gulo guchiye den" → প্রস্তাব মতো):
        // অনলাইন অর্ডার আর দোকানের বিক্রি আলাদা; ছোট গ্রুপ মিলিয়ে কম। মডিউল/পার্মিশন না থাকলে লাইন (আর খালি গ্রুপ) লুকানো।
        return $b->groups([
            NavigationGroup::make()->items([
                self::page(Pages\Dashboard::class, 'Dashboard', 'heroicon-o-home', 1),
                // শুধু নিজের বিক্রি দেখার পার্মিশন (যেমন Cashier) — MIS-এর পুরো তালিকার বদলে এক লাইন
                self::page(Pages\MisReports::class, 'My sales report', 'heroicon-o-chart-bar', 2, Pages\MisReports::getUrl(['cat' => 'sales']))
                    ->visible(fn () => Pages\MisReports::canAccess() && Pages\MisReports::ownOnly()),
                self::page(Pages\AiAssistantPage::class, 'AI assistant', 'heroicon-o-sparkles', 3),
            ]),
            // খোলা থাকে (collapsed নয়) — Orders-এর Pending সংখ্যা সবসময় চোখে পড়ে (মালিকের নির্দেশ 2026-12-15)
            // অনলাইন স্টোর বন্ধ থাকলে পুরো গ্রুপ লুকানো (মালিক 2026-12-24) — দোকানের বিক্রি "Shop sales"-এ;
            // অর্ডারের ভিউ পেজ খোলা থাকে (POS/রিটার্ন/ওয়ারেন্টির লিংক সেখানে যায়)
            NavigationGroup::make('Online orders')->icon('heroicon-o-shopping-cart')->items([
                self::res(Resources\OrderResource::class, 'Orders')
                    ->visible(fn () => SalesChannels::online() && Resources\OrderResource::canAccess())
                    ->badge(fn () => Order::where('status', Order::PENDING)->count() ?: null), // Orders পাতার Pending কার্ডের সমান
                self::res(Resources\OrderResource::class, 'Ready to ship', url: Resources\OrderResource::getUrl().'?status=ready')
                    ->visible(fn () => SalesChannels::online() && Resources\OrderResource::canAccess()),
                self::res(Resources\OrderCancellationResource::class, 'Cancellations')
                    ->badge(fn () => \App\Models\OrderCancellation::whereNull('seen_at')->count() ?: null), // দেখা হয়নি এমন নতুন বাতিল
                self::res(Resources\IncompleteOrderResource::class, 'Abandoned Carts'),
                self::res(Resources\SubscriptionResource::class, 'Subscriptions'),
            ]),
            // দোকানের বিক্রি: Sales (মডিউল store_sales) + POS
            NavigationGroup::make('Shop sales')->icon('heroicon-o-calculator')->items([
                self::res(Resources\SaleResource::class, 'New sale', url: Resources\SaleResource::getUrl('create'))
                    ->visible(fn () => ! SalesChannels::blocked(Resources\SaleResource::class) && Resources\SaleResource::canCreate()),
                self::res(Resources\SaleResource::class, 'Sales')
                    ->isActiveWhen(fn () => request()->routeIs(Resources\SaleResource::getRouteBaseName().'.index', Resources\SaleResource::getRouteBaseName().'.view')),
                self::res(Resources\ChequeResource::class, 'Cheques')
                    ->badge(fn () => \App\Models\Cheque::where('status', 'pending')->count() ?: null),
                self::page(Pages\Pos\PointOfSale::class, 'Sell (POS)'),
                self::res(Resources\PosSessionResource::class, 'Shifts'),
                self::page(Pages\Pos\PosReport::class, 'POS report'),
                self::res(Resources\PosTerminalResource::class, 'Counters'),
                self::page(Pages\Pos\PosSettings::class, 'POS settings'),
            ]),
            NavigationGroup::make('Customers')->icon('heroicon-o-user-group')->collapsed()->items([
                self::page(Pages\SocialInboxPage::class, 'Social inbox')
                    ->badge(fn () => \App\Services\Social\SocialInbox::on() ? (\App\Services\Social\SocialInbox::unreadCount() ?: null) : null),
                self::res(Resources\LeadResource::class, 'Leads')
                    ->badge(fn () => \App\Services\Crm\Crm::on() ? (\App\Services\Crm\Crm::mine(\App\Models\Lead::whereIn('stage', \App\Models\Lead::OPEN)->where('next_call_at', '<=', now()->endOfDay()), auth()->user())->count() ?: null) : null), // আজ যাদের ফোন করার কথা
                self::res(Resources\CustomerResource::class, 'Customers'),
                self::res(Resources\QuotationResource::class, 'Quotations')
                    ->badge(fn () => \App\Services\Quotation\Quotations::on() ? (\App\Models\Quotation::where('status', 'accepted')->count() ?: null) : null),
                self::res(Resources\FeedbackResource::class, 'Feedback'),
                self::res(Resources\CustomerGroupResource::class, 'Customer groups'),
                self::res(Resources\MemberResource::class, 'Members'),
                self::res(Resources\MemberTierResource::class, 'Member tiers'),
                self::page(Pages\DueBook::class, 'Due book'),
                self::res(Resources\EmiPlanResource::class, 'EMI'),
                self::page(Pages\Ledgers\CustomerLedger::class, 'Customer ledger'),
                self::res(Resources\WalletResource::class, 'Customer wallets'),
                self::res(Resources\DealerResource::class, 'Dealers')
                    ->badge(fn () => \App\Services\Wholesale\Wholesale::on() ? (\App\Models\Customer::where('dealer_status', 'pending')->count() ?: null) : null),
                self::res(Resources\TicketResource::class, 'Helpdesk')
                    ->badge(fn () => \App\Services\Helpdesk\Helpdesk::on() ? (\App\Models\Ticket::where('status', \App\Models\Ticket::OPEN)->count() ?: null) : null),
            ]),
            NavigationGroup::make('Field sales')->icon('heroicon-o-map')->collapsed()->items([
                self::page(Pages\Field\MyRoute::class, 'My route'),
                self::res(Resources\SrRouteResource::class, 'SR routes'),
                self::page(Pages\FieldSalesReport::class, 'Field sales report'),
            ]),
            NavigationGroup::make('Products')->icon('heroicon-o-cube')->collapsed()->items([
                self::res(Resources\ProductResource::class, 'Products'),
                self::res(Resources\CategoryResource::class, 'Categories'),
                self::res(Resources\BrandResource::class, 'Brands'),
                // মালিক 2026-12-23: Products ড্রপডাউনের শেষে (আগে Marketing-এ লুকানো ছিল, তারপর আলাদা লাইনে)
                self::res(Resources\LandingPageResource::class, 'Landing Pages'),
            ]),
            NavigationGroup::make('Inventory')->icon('heroicon-o-archive-box')->collapsed()->items([
                self::page(Pages\FindProduct::class, 'Find product'),
                self::page(Pages\StockLevels::class, 'Stock levels'),
                self::page(Pages\StockLevels::class, 'Low stock', url: Pages\StockLevels::getUrl().'?card=low'),
                self::res(Resources\StockMovementResource::class, 'Stock movements'),
                self::res(Resources\StockTransferResource::class, 'Transfers'),
                self::res(Resources\StockCountResource::class, 'Stock counts'),
                self::res(Resources\StockLocationResource::class, 'Rooms & shelves'),
                self::res(Resources\ProductBatchResource::class, 'Batches & expiry'),
                self::res(Resources\ProductionRunResource::class, 'Production'),
                self::res(Resources\WarehouseResource::class, 'Warehouses'),
                self::res(Resources\BranchResource::class, 'Branches'),
            ]),
            NavigationGroup::make('Serial & warranty')->icon('heroicon-o-shield-check')->collapsed()->items([
                self::res(Resources\ProductSerialResource::class, 'Serial numbers'),
                self::page(Pages\WarrantyCheck::class, 'Warranty check'),
                self::res(Resources\WarrantyClaimResource::class, 'Warranty claims')
                    ->badge(fn () => \App\Services\Serial\Serials::on() ? (\App\Models\WarrantyClaim::whereIn('status', \App\Models\WarrantyClaim::OPEN)->count() ?: null) : null),
                self::page(Pages\SerialReport::class, 'Serial report'),
            ]),
            NavigationGroup::make('Bookings')->icon('heroicon-o-calendar-days')->items([
                self::res(Resources\AppointmentResource::class, 'Appointments')
                    ->badge(fn () => \App\Services\Appointments\Appointments::on() ? (\App\Models\Appointment::where('status', 'booked')->where('starts_at', '>=', now())->count() ?: null) : null),
                self::res(Resources\AppointmentServiceResource::class, 'Booking services'),
                self::page(Pages\Appointments\AppointmentSettings::class, 'Booking settings'),
                self::res(Resources\ContractResource::class, 'Contracts'),
                self::res(Resources\RentalResource::class, 'Rentals')
                    ->badge(fn () => \App\Services\Rentals\Rentals::on() ? (\App\Models\Rental::where('status', 'out')->where('ends_at', '<', now())->count() ?: null) : null, 'danger'),
                self::page(Pages\Rentals\RentalCalendar::class, 'Rental calendar'),
                self::res(Resources\RentalItemResource::class, 'Rental items'),
            ]),
            NavigationGroup::make('Pharmacy')->icon('heroicon-o-beaker')->items([
                self::page(Pages\Pharmacy\ExpiryReturn::class, 'Expiry & returns'),
                self::res(Resources\CompanyReturnResource::class, 'Company returns')
                    ->badge(fn () => \App\Services\Pharmacy\Pharmacy::on() ? (\App\Models\CompanyReturn::where('status', 'sent')->count() ?: null) : null),
                self::res(Resources\PrescriptionResource::class, 'Prescription register'),
                self::res(Resources\RefillResource::class, 'Regular patients'),
                self::page(Pages\Pharmacy\PharmacyReport::class, 'Pharmacy report'),
                self::page(Pages\Pharmacy\ImportMedicines::class, 'Import medicines'),
                self::page(Pages\Pharmacy\PharmacySettings::class, 'Pharmacy settings'),
            ]),
            NavigationGroup::make('Garage')->icon('heroicon-o-truck')->items([
                self::res(Resources\GarageJobResource::class, 'New job card', url: Resources\GarageJobResource::getUrl('create'))
                    ->visible(fn () => Resources\GarageJobResource::canAccess() && Resources\GarageJobResource::canCreate()),
                self::res(Resources\GarageJobResource::class, 'Job cards')
                    ->isActiveWhen(fn () => request()->routeIs(Resources\GarageJobResource::getRouteBaseName().'.index', Resources\GarageJobResource::getRouteBaseName().'.view'))
                    ->badge(fn () => \App\Services\Garage\Garage::on() ? (\App\Models\GarageJob::whereNotIn('status', \App\Models\RepairJob::CLOSED)->count() ?: null) : null),
                self::page(Pages\Garage\WorkBoard::class, 'Work board'),
                self::page(Pages\Garage\MyWork::class, 'My work')
                    ->badge(fn () => \App\Services\Garage\Garage::on() && auth()->id() ? (\App\Services\Garage\Garage::worksOf((int) auth()->id())->where('status', '!=', 'done')->count() ?: null) : null),
                self::res(Resources\VehicleResource::class, 'Vehicles'),
                self::res(Resources\GarageServiceResource::class, 'Work list'),
                self::res(Resources\GaragePackageResource::class, 'Packages'),
                self::page(Pages\Garage\GarageReport::class, 'Garage report'),
                self::page(Pages\Garage\GarageSettings::class, 'Garage settings'),
            ]),
            NavigationGroup::make('Service')->icon('heroicon-o-wrench-screwdriver')->collapsed()->items([
                self::res(Resources\RepairJobResource::class, 'Repair jobs')
                    ->badge(fn () => \App\Services\Repair\Repairs::on() ? (\App\Models\RepairJob::whereNotIn('status', \App\Models\RepairJob::CLOSED)->when(\App\Services\Garage\Garage::on(), fn ($q) => $q->whereDoesntHave('card'))->count() ?: null) : null),
            ]),
            NavigationGroup::make('Returns')->icon('heroicon-o-arrow-uturn-left')->collapsed()->items([
                self::res(Resources\ReturnRequestResource::class, 'Returns')
                    ->badge(fn () => \App\Support\Modules::enabled('returns') ? (\App\Models\ReturnRequest::whereIn('status', ['requested', 'received'])->count() ?: null) : null),
                self::res(Resources\DamageRecordResource::class, 'Damaged stock'),
                self::page(Pages\ReturnsReport::class, 'Returns report'),
            ]),
            NavigationGroup::make('Delivery')->icon('heroicon-o-truck')->collapsed()->items([
                self::res(Resources\ShipmentResource::class, 'Shipments'),
                self::res(Resources\RiderResource::class, 'Riders'),
                self::page(Pages\Rider\MyDeliveries::class, 'My deliveries')
                    ->badge(fn () => \App\Services\Rider\Riders::on() && auth()->id() ? (\App\Services\Rider\Riders::active((int) auth()->id())->count() ?: null) : null),
                self::res(Resources\ShipmentResource::class, 'COD collection',
                    url: Resources\ShipmentResource::getUrl().'?tableFilters[delivered_unsettled][isActive]=true'),
            ]),
            NavigationGroup::make('Purchases')->icon('heroicon-o-shopping-bag')->collapsed()->items([
                self::res(Resources\PurchaseResource::class, 'Purchases'),
                self::res(Resources\PurchaseOrderResource::class, 'Purchase orders'),
                self::page(Pages\ReorderSuggestions::class, 'Reorder suggestions'),
                self::res(Resources\SupplierResource::class, 'Suppliers'),
                self::page(Pages\Ledgers\SupplierLedger::class, 'Supplier ledger'),
            ]),
            // টাকার হিসাব এক জায়গায়: অনলাইন পেমেন্ট + খরচ + হিসাব
            NavigationGroup::make('Accounts')->icon('heroicon-o-book-open')->collapsed()->items([
                self::res(Resources\PaymentResource::class, 'Online payments'),
                self::res(Resources\ExpenseResource::class, 'Expenses'),
                self::res(Resources\ExpenseCategoryResource::class, 'Expense categories'),
                self::res(Resources\JournalEntryResource::class, 'Vouchers'),
                self::res(Resources\AccountResource::class, 'Chart of accounts'),
                self::page(Pages\BudgetPage::class, 'Budget'),
                self::res(Resources\LoanResource::class, 'Loans'),
                self::res(Resources\OwnerMoveResource::class, "Owners' money"),
                self::res(Resources\FixedAssetResource::class, 'Fixed assets'),
                self::res(Resources\FleetVehicleResource::class, 'Own vehicles'),
                self::page(Pages\BankReconciliation::class, 'Bank reconciliation'),
                self::page(Pages\AccountingReports::class, 'Accounting reports'),
                self::page(Pages\VatMushak::class, 'VAT Mushak'),
                self::page(Pages\OpeningBalances::class, 'Opening balances'),
                self::page(Pages\AccountingSettings::class, 'Accounting settings'),
            ]),
            NavigationGroup::make('Reports')->icon('heroicon-o-presentation-chart-line')->collapsed()->items([
                self::page(Pages\Reports::class, 'Sales & profit'),
                self::page(Pages\Visitors::class, 'Visitors'),
            ]),
            NavigationGroup::make('MIS Reports')->icon('heroicon-o-document-chart-bar')->collapsed()->items(self::misItems()),
            NavigationGroup::make('Marketing')->icon('heroicon-o-megaphone')->collapsed()->items([
                self::res(Resources\CouponResource::class, 'Coupons'),
                self::res(Resources\OfferResource::class, 'Offers'),
                self::res(Resources\SmsCampaignResource::class, 'SMS campaigns'),
                self::res(Resources\GiftCardResource::class, 'Gift cards'),
                self::res(Resources\AffiliateResource::class, 'Affiliates')
                    ->badge(fn () => \App\Services\Affiliate\Affiliates::on() ? (\App\Models\Affiliate::where('status', 'pending')->count() ?: null) : null),
                self::res(Resources\AffiliatePayoutResource::class, 'Affiliate payouts')
                    ->badge(fn () => \App\Services\Affiliate\Affiliates::on() ? (\App\Models\AffiliatePayout::where('status', 'requested')->count() ?: null) : null),
                self::res(Resources\BannerResource::class, 'Banners'),
                self::res(Resources\ReviewResource::class, 'Reviews'),
                self::res(Resources\NewsletterSubscriberResource::class, 'Newsletter'),
                self::page(Pages\AppPush::class, 'App & push'),
                self::res(Resources\MessageTemplateResource::class, 'Message templates'),
                self::res(Resources\NotificationLogResource::class, 'Message log'),
            ]),
            // মাল্টি-ভেন্ডর (ফেজ ১৫) — মডিউল বন্ধ থাকলে পুরো গ্রুপ লুকানো (আইটেম canAccess)
            NavigationGroup::make('Marketplace')->icon('heroicon-o-building-storefront')->collapsed()->items([
                self::res(Resources\VendorResource::class, 'Vendors')
                    ->badge(fn () => \App\Support\Modules::enabled('multivendor') ? (\App\Models\Vendor::where('status', 'pending')->count() ?: null) : null),
                self::page(Pages\ProductApprovals::class, 'Vendor products')
                    ->badge(fn () => \App\Support\Modules::enabled('multivendor') ? (\App\Models\Product::whereNotNull('vendor_id')->where('approval_status', 'pending')->count() ?: null) : null),
                self::res(Resources\VendorEarningResource::class, 'Commission'),
                self::res(Resources\VendorPayoutResource::class, 'Payouts')
                    ->badge(fn () => \App\Support\Modules::enabled('multivendor') ? (\App\Models\VendorPayout::where('status', 'requested')->count() ?: null) : null),
                self::page(Pages\MarketplaceSettings::class, 'Marketplace settings'),
            ]),
            NavigationGroup::make('HR')->icon('heroicon-o-briefcase')->collapsed()->items([
                self::page(Pages\MyHr::class, 'My HR'),
                self::res(Resources\EmployeeResource::class, 'Employees'),
                self::page(Pages\AttendanceSheet::class, 'Attendance'),
                self::page(Pages\ShiftRosterPage::class, 'Shift roster'),
                self::res(Resources\AttendanceDeviceResource::class, 'Attendance machines'),
                self::res(Resources\LeaveRequestResource::class, 'Leave')
                    ->badge(fn () => \App\Support\Modules::enabled('hrm') ? (\App\Models\LeaveRequest::where('status', 'pending')->count() ?: null) : null),
                self::res(Resources\StaffTaskResource::class, 'Tasks')
                    ->badge(fn () => \App\Support\Modules::enabled('hrm') ? (\App\Models\StaffTask::overdue()->count() ?: null) : null, 'danger'),
                self::res(Resources\PayrollRunResource::class, 'Payroll'),
                self::page(Pages\CommissionPage::class, 'Sales commission'),
                self::res(Resources\SalaryAdvanceResource::class, 'Salary advances'),
                self::res(Resources\JobPostResource::class, 'Job posts'),
                self::res(Resources\JobApplicantResource::class, 'Applications')
                    ->badge(fn () => \App\Services\Recruitment\Recruitment::on() ? (\App\Models\JobApplicant::where('stage', 'new')->count() ?: null) : null),
                self::res(Resources\HolidayResource::class, 'Holidays'),
                self::res(Resources\ShiftResource::class, 'Shifts'),
                self::res(Resources\LeaveTypeResource::class, 'Leave types'),
                self::res(Resources\DepartmentResource::class, 'Departments'),
            ]),
            NavigationGroup::make('Staff & Roles')->icon('heroicon-o-identification')->collapsed()->items([
                self::res(Resources\UserResource::class, 'Staff'),
                self::page(Pages\Roles::class, 'Roles & permissions'),
                self::res(Resources\ActivityLogResource::class, 'Activity log'),
            ]),
            NavigationGroup::make()->items([
                self::page(Pages\SettingsHub::class, 'Settings', 'heroicon-o-cog-6-tooth', 1, alsoActive: $settingsRoutes),
            ]),
        ]);
    }

    /** টপবারের শিরোনাম + আইকন (বর্তমান পেজ/রিসোর্স থেকে) */
    public static function title(array $scopes): array
    {
        // টপবারে scope আসে না — route-এর Livewire পেজ ক্লাস থেকে বের করা
        if (! $scopes && ($class = request()->route()?->getControllerClass())) {
            $scopes = [$class];
            if (is_subclass_of($class, \Filament\Resources\Pages\Page::class)) {
                $scopes[] = $class::getResource();
            }
        }
        // সব পেজে একই টপবার (মালিক 2026-12-04): আগে তালিকা/Order Details পেজে নামের বদলে শুধু ☰ থাকত
        foreach ($scopes as $scope) {
            if (is_subclass_of($scope, \Filament\Resources\Resource::class)) {
                return [$scope::getNavigationLabel() ?: $scope::getPluralModelLabel(), $scope::getNavigationIcon() ?: 'heroicon-o-squares-2x2'];
            }
        }
        foreach ($scopes as $scope) {
            if ($scope === Pages\Dashboard::class) {
                return ['Dashboard', 'heroicon-o-squares-2x2'];
            }
            if (is_subclass_of($scope, \Filament\Pages\Page::class) && ! is_subclass_of($scope, \Filament\Resources\Pages\Page::class)) {
                return [$scope::getNavigationLabel(), $scope::getNavigationIcon() ?: 'heroicon-o-squares-2x2'];
            }
        }

        return ['', 'heroicon-o-squares-2x2'];
    }
}
