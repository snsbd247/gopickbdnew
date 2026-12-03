<?php

namespace App\Filament\Pages;

use App\Models\User;
use Filament\Pages\Page;

/** Staff & Roles → কোন রোল কী করতে পারে (আর কতজন আছে) */
class Roles extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-shield-check';
    protected static ?string $title = 'Roles';
    protected static string $view = 'filament.pages.roles';

    public const CAPABILITIES = [
        User::ROLE_SUPER_ADMIN => ['Everything', 'Payment, SMS, WhatsApp, courier & marketing keys', 'Staff & roles', 'Reports, purchases, expenses', 'Orders, catalog, content'],
        User::ROLE_MANAGER => ['Orders, customers, couriers', 'Catalog, landing pages, content', 'Reports, visitors, CSV export', 'Purchases, suppliers, expenses', 'Not: API keys / payment settings'],
        User::ROLE_ORDER_STAFF => ['Orders: confirm calls, status, courier, invoice', 'Manual orders (Phone/WhatsApp/Facebook/Admin)', 'Customers & abandoned carts', 'Not: catalog, reports, export, settings'],
        User::ROLE_CASHIER => ['POS only: sell in the shop, shifts, receipts', 'Add Order staff too to also handle website orders', 'Not: anything else'],
        User::ROLE_SHAREHOLDER => ['View only: dashboard, orders, POS sales, stock, purchases, expenses, accounts & reports', 'Cannot create, change, delete or export anything', 'Not: settings, staff & roles'],
    ];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function counts(): array
    {
        return collect(array_keys(self::CAPABILITIES))
            ->mapWithKeys(fn ($r) => [$r => User::role($r)->count()])->all();
    }
}
