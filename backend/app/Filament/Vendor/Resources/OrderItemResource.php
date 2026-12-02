<?php

namespace App\Filament\Vendor\Resources;

use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\OrderItemResource\Pages;
use App\Models\Order;
use App\Models\OrderItem;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** ভেন্ডরের মালের অর্ডার (ফেজ ১৫) — ডেলিভারি দোকান করে, তাই কাস্টমারের ফোন/ঠিকানা দেখানো হয় না */
class OrderItemResource extends Resource
{
    protected static ?string $model = OrderItem::class;
    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';
    protected static ?string $navigationLabel = 'Orders';
    protected static ?string $modelLabel = 'order item';
    protected static ?string $slug = 'orders';
    protected static ?int $navigationSort = 2;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('vendor_id', CurrentVendor::id());
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function statusTone(?string $s): string
    {
        return match ($s) {
            Order::DELIVERED, Order::PARTIAL_DELIVERED => 'green', Order::CANCELLED, Order::RETURNED => 'red',
            Order::SHIPPED => 'blue', Order::CONFIRMED, Order::PROCESSING => 'violet', default => 'amber',
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order'))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->html()
                    ->formatStateUsing(fn ($state, OrderItem $r) => Ui::two($state, $r->order?->created_at?->format('d M Y, h:i A'))),
                Tables\Columns\TextColumn::make('product_name')->label('Item')->html()
                    ->formatStateUsing(fn ($state, OrderItem $r) => Ui::two($state, collect([$r->variant_label, $r->sku])->filter()->implode(' · '))),
                Tables\Columns\TextColumn::make('qty')->alignCenter(),
                Tables\Columns\TextColumn::make('unit_price')->label('Price')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
                Tables\Columns\TextColumn::make('line_total')->label('Total')->alignEnd()->html()->formatStateUsing(fn ($state) => '<b>'.e(Ui::money($state)).'</b>'),
                Tables\Columns\TextColumn::make('order.status')->label('Status')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(Order::STATUSES[$state] ?? (string) $state, self::statusTone($state))),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListOrderItems::route('/')];
    }
}
