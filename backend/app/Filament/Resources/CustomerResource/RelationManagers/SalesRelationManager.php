<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\SaleResource;
use App\Filament\Support\PartyPayment;
use App\Filament\Support\Ui;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/** কাস্টমার প্রোফাইল → Sales history (দোকানের বিক্রি: Sales + POS), প্রতিটা বাকি বিলে টাকা নেয়া (v1.36.0) */
class SalesRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    protected static ?string $title = 'Sales history';

    protected static ?string $icon = 'heroicon-o-receipt-percent';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return static::shown($ownerRecord);
    }

    public static function shown(Model $c): bool
    {
        return \App\Support\Modules::enabled('pos') || \App\Services\Sales\StoreSales::on()
            || Order::where('customer_id', $c->getKey())->whereIn('source', Order::COUNTER_SOURCES)->exists();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('order_no')
            ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('source', Order::COUNTER_SOURCES)->withCount('items')
                ->withSum(['orderPayments as paid_sum' => fn ($p) => $p->where('method', '!=', 'wallet')], 'amount'))
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('order_no')->label('Invoice')->html()->searchable()
                    ->formatStateUsing(fn ($state, Order $r) => Ui::two((string) $state, $r->created_at?->format('d M Y, h:i A'))),
                Tables\Columns\TextColumn::make('source')->label('Type')->html()
                    ->formatStateUsing(fn ($state) => $state === Order::SOURCE_STORE ? Ui::pill('Sale', 'blue') : Ui::pill('POS', 'green')),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->alignCenter(),
                Tables\Columns\TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => Ui::money((float) $state)),
                Tables\Columns\TextColumn::make('paid')->label('Paid / Due')->html()
                    ->state(function (Order $r) {
                        if ($r->status === Order::CANCELLED) {
                            return Ui::pill('Cancelled', 'gray');
                        }
                        if ($r->status === Order::RETURNED) {
                            return Ui::pill('Returned', 'gray');
                        }
                        $paid = SaleResource::paidOf($r);
                        $due = max(0, round((float) $r->total - $paid, 2));

                        return $due <= 0 ? Ui::pill('Paid', 'green') : new HtmlString(e(Ui::money($paid)).'<br><b style="color:#B3261E">Due '.e(Ui::money($due)).'</b>');
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('due')->label('Payment')->options(['due' => 'Has due', 'paid' => 'Paid'])
                    ->query(fn (Builder $q, array $data) => match ($data['value'] ?? null) {
                        'due' => $q->whereIn('payment_status', ['unpaid', 'partial'])->where('status', Order::DELIVERED),
                        'paid' => $q->where('payment_status', 'paid'),
                        default => $q,
                    }),
            ])
            ->actions([
                PartyPayment::invoice(Tables\Actions\Action::class)->iconButton(),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-document-text')->color('gray')->tooltip('Print invoice (A4)')
                    ->url(fn (Order $r) => SaleResource::printUrl($r))->openUrlInNewTab(),
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View')
                    ->visible(fn () => SaleResource::canAccess())
                    ->url(fn (Order $r) => SaleResource::getUrl('view', ['record' => $r])),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
