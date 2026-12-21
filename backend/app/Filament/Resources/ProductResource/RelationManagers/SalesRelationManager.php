<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\SaleResource;
use App\Filament\Support\OrderBadges;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Product\ProductHistory;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** প্রোডাক্টের ডিটেইলস → Sales history: এই প্রোডাক্ট যত অর্ডার/সেলে বিক্রি হয়েছে (অনলাইন + দোকান) */
class SalesRelationManager extends RelationManager
{
    protected static string $relationship = 'orderItems';

    protected static ?string $title = 'Sales history';

    protected static ?string $icon = 'heroicon-o-shopping-cart';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return \App\Support\Permissions::can('orders') || \App\Support\Permissions::can('sales');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->select('order_items.*')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->whereIn('order_items.order_id', Order::query()->select('orders.id'))
                ->with('order'))
            ->defaultSort(fn (Builder $query) => $query->orderBy('orders.created_at', 'desc'))
            ->paginated([10, 25, 50])->defaultPaginationPageOption(10)
            ->emptyStateHeading('Not sold yet')
            ->columns([
                Tables\Columns\TextColumn::make('order.created_at')->label('Date')->dateTime('d M Y, h:i A')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('orders.created_at', $direction)),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order / invoice')->weight('bold')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('orders.order_no', 'like', "%{$search}%")),
                Tables\Columns\TextColumn::make('order.source')->label('Source')->badge()
                    ->formatStateUsing(fn ($state) => OrderBadges::sourceLabel($state))
                    ->color(fn ($state) => OrderBadges::sourceColor($state)),
                Tables\Columns\TextColumn::make('order.name')->label('Customer')
                    ->description(fn (OrderItem $r) => $r->order?->phone)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where(fn ($w) => $w->where('orders.name', 'like', "%{$search}%")->orWhere('orders.phone', 'like', "%{$search}%"))),
                Tables\Columns\TextColumn::make('variant_label')->label('Variant')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->alignCenter()
                    ->formatStateUsing(fn ($state, OrderItem $r) => \App\Support\Qty::label((float) $state, $r->unit)),
                Tables\Columns\TextColumn::make('unit_price')->label('Price')->money('BDT')->alignEnd(),
                Tables\Columns\TextColumn::make('line_total')->label('Total')->money('BDT')->alignEnd()->weight('bold'),
                Tables\Columns\TextColumn::make('order.status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => OrderBadges::statusLabel($state))
                    ->color(fn ($state) => OrderBadges::statusColor($state)),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('channel')->label('Where')
                    ->options(['online' => 'Online orders', 'shop' => 'Shop sales (Sales + POS)'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'online' => $query->whereNotIn('orders.source', Order::COUNTER_SOURCES),
                        'shop' => $query->whereIn('orders.source', Order::COUNTER_SOURCES),
                        default => $query,
                    }),
                Tables\Filters\SelectFilter::make('status')->label('Status')
                    ->options(['sold' => 'Sold (not cancelled / returned)'] + Order::STATUSES)
                    ->query(fn (Builder $query, array $data) => match ($v = $data['value'] ?? null) {
                        null, '' => $query,
                        'sold' => $query->whereNotIn('orders.status', ProductHistory::NOT_SOLD),
                        default => $query->where('orders.status', $v),
                    }),
                Tables\Filters\Filter::make('date')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('From'),
                        Forms\Components\DatePicker::make('until')->label('Until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('orders.created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('orders.created_at', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')
                    ->url(fn (OrderItem $r) => self::orderUrl($r->order)),
            ]);
    }

    private static function orderUrl(?Order $o): ?string
    {
        if (! $o) {
            return null;
        }
        if ($o->isCounterSale() && SaleResource::canAccess()) {
            return SaleResource::getUrl('view', ['record' => $o]);
        }

        return OrderResource::canAccess() ? OrderResource::getUrl('view', ['record' => $o]) : null;
    }
}
