<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PurchaseOrderResource;
use App\Models\Supplier;
use App\Services\Inventory\PurchaseOrders;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use RuntimeException;

/** Purchases → Reorder suggestions (মডিউল purchase_orders): কম স্টকের পণ্য, কত আনতে হবে, এক ক্লিকে সাপ্লায়ার ধরে Draft PO */
class ReorderSuggestions extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-light-bulb';
    protected static ?string $title = 'Reorder suggestions';
    protected static ?string $slug = 'reorder-suggestions';
    protected static string $view = 'filament.pages.reorder-suggestions';
    protected static bool $shouldRegisterNavigation = false;

    /** key => [on, qty, supplier_id] */
    public array $rows = [];

    private ?Collection $list = null;

    public static function canAccess(): bool
    {
        return PurchaseOrders::on() && Permissions::canOpen(static::class) && Permissions::can('purchase_orders', 'create');
    }

    public function mount(): void
    {
        $this->rows = $this->suggestions()->map(fn ($s) => ['on' => (bool) $s['supplier_id'], 'qty' => $s['qty'], 'supplier_id' => $s['supplier_id']])->all();
    }

    public function suggestions(): Collection
    {
        return $this->list ??= app(PurchaseOrders::class)->suggestions();
    }

    public function suppliers(): array
    {
        return Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    public function days(): int
    {
        return app(PurchaseOrders::class)->stockDays();
    }

    public function make(): void
    {
        abort_unless(static::canAccess(), 403);
        try {
            $made = app(PurchaseOrders::class)->draftFrom(array_filter($this->rows, fn ($r) => ! empty($r['on'])), auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        Notification::make()->title($made->count().($made->count() === 1 ? ' draft order' : ' draft orders').' made: '.$made->pluck('order_no')->implode(', '))->body('Check the prices, then send.')->success()->send();
        $this->redirect(PurchaseOrderResource::getUrl());
    }
}
