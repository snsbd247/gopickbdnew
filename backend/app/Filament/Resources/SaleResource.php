<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SaleResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Services\Sales\StoreSales;
use App\Support\Permissions;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Sales পেজ (মডিউল store_sales, v1.35.0): দোকানে হাতে হাতে বিক্রি — Sales (A4 ইনভয়েস) আর POS (থার্মাল রসিদ)।
 * অনলাইন অর্ডার থাকে Orders পেজে। একই `orders` টেবিল, source = store / pos।
 * পার্মিশন "sales" (Order মডেলের Gate "orders"-এর, তাই এখানে can*() নিজে দেখা হয়)।
 */
class SaleResource extends Resource
{
    protected static ?string $model = Order::class;
    protected static ?string $slug = 'sales';
    protected static ?string $modelLabel = 'sale';
    protected static ?string $navigationLabel = 'Sales';
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?int $navigationSort = 2;
    protected static ?string $recordTitleAttribute = 'order_no';

    public static function canAccess(): bool
    {
        return StoreSales::on() && Permissions::canOpen(static::class);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView(Model $record): bool
    {
        return static::canAccess() && $record instanceof Order && $record->isCounterSale();
    }

    public static function canCreate(): bool
    {
        return StoreSales::on() && Permissions::can('sales', 'create');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('source', Order::COUNTER_SOURCES);
    }

    /** A4 ইনভয়েস — দোকানের সেল আর POS দুটোই নতুন Sales ইনভয়েসের ডিজাইনে */
    public static function printUrl(Order $o): string
    {
        return route('admin.sales.invoice', $o);
    }

    /** থার্মাল প্রিন্টারের রসিদ (POS রসিদের ডিজাইন) */
    public static function receiptUrl(Order $o): string
    {
        return $o->source === Order::SOURCE_STORE ? route('admin.sales.receipt', $o) : route('admin.pos.receipt', $o);
    }

    public static function paidOf(Order $o): float
    {
        return round((float) ($o->paid_sum ?? $o->orderPayments()->where('method', '!=', 'wallet')->sum('amount')) + (float) $o->wallet_used, 2);
    }

    /** এখনো বাকি: ফেরত মালের দাম বাদে (Due book-এর মতো)। পুরো শোধ বিলে বাড়তি query লাগে না */
    public static function dueOf(Order $o): float
    {
        return round((float) $o->total - self::paidOf($o), 2) > 0.009 ? $o->posDue() : 0.0;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['creator:id,name'])->withCount('items')
                ->withSum(['orderPayments as paid_sum' => fn ($p) => $p->where('method', '!=', 'wallet')], 'amount'))
            ->searchPlaceholder('Invoice no, phone or name')
            ->columns([
                Tables\Columns\TextColumn::make('order_no')->label('Invoice')->html()->searchable()
                    ->formatStateUsing(fn ($state, Order $r) => Ui::two((string) $state, $r->created_at?->format('d M Y, h:i A'))),
                Tables\Columns\TextColumn::make('source')->label('Type')->html()
                    ->formatStateUsing(fn ($state, Order $r) => ($state === Order::SOURCE_STORE ? Ui::pill('Sale', 'blue') : Ui::pill('POS', 'green'))
                        .($r->sale_type ? '<br><small style="color:#6b6470">'.e(Order::SALE_TYPES[$r->sale_type] ?? $r->sale_type).'</small>' : '')),
                Tables\Columns\TextColumn::make('name')->label('Customer')->html()->searchable(['name', 'phone'])
                    ->formatStateUsing(fn ($state, Order $r) => $r->phone === \App\Services\Pos\PosService::WALK_IN_PHONE ? Ui::two('Walk-in customer') : Ui::two((string) $state, $r->phone)),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->alignCenter(),
                Tables\Columns\TextColumn::make('total')->label('Total')->sortable()->formatStateUsing(fn ($state) => Ui::money((float) $state)),
                Tables\Columns\TextColumn::make('paid')->label('Paid / Due')->html()
                    ->state(function (Order $r) {
                        if ($r->status === Order::CANCELLED) {
                            return Ui::pill('Cancelled', 'gray');
                        }
                        $due = self::dueOf($r);

                        return $due <= 0 ? Ui::pill('Paid', 'green') : new HtmlString(e(Ui::money(self::paidOf($r))).'<br><b style="color:#B3261E">Due '.e(Ui::money($due)).'</b>');
                    }),
                Tables\Columns\TextColumn::make('creator.name')->label('Sold by')->placeholder('—')->toggleable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('date')->form([
                    \Filament\Forms\Components\DatePicker::make('from'),
                    \Filament\Forms\Components\DatePicker::make('until'),
                ])->columns(2)->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn ($q, $v) => $q->whereDate('orders.created_at', '>=', $v))
                    ->when($data['until'] ?? null, fn ($q, $v) => $q->whereDate('orders.created_at', '<=', $v))),
                Tables\Filters\SelectFilter::make('due')->label('Payment')->options(['paid' => 'Paid', 'due' => 'Has due'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'paid' => $query->where('payment_status', 'paid'),
                        'due' => $query->whereIn('payment_status', ['unpaid', 'partial'])->where('status', Order::DELIVERED),
                        default => $query,
                    }),
                Tables\Filters\SelectFilter::make('method')->label('Paid by')->options(OrderPayment::METHODS)
                    ->query(fn (Builder $query, array $data) => ($data['value'] ?? null) ? $query->whereHas('orderPayments', fn ($p) => $p->where('method', $data['value'])) : $query),
                Tables\Filters\SelectFilter::make('sale_type')->label('Sale type')->options(Order::SALE_TYPES),
                Tables\Filters\SelectFilter::make('created_by')->label('Sold by') // শুধু স্টাফ (কাস্টমার আর লুকানো ডেভেলপার নয়)
                    ->relationship('creator', 'name', fn ($query) => $query->where('type', \App\Models\User::TYPE_ADMIN)->visibleToStaff()),
            ])
            ->actions([
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-document-text')->color('gray')
                    ->tooltip('Print invoice (A4)')
                    ->url(fn (Order $r) => self::printUrl($r))->openUrlInNewTab(),
                Tables\Actions\Action::make('receipt')->iconButton()->icon('heroicon-o-printer')->color('gray')
                    ->tooltip('Print receipt (thermal)')
                    ->url(fn (Order $r) => self::receiptUrl($r))->openUrlInNewTab(),
                // বাকি থাকা ইনভয়েসে টাকা নেয়া (v1.36.0) — View-এর আগে
                \App\Filament\Support\PartyPayment::invoice(Tables\Actions\Action::class)->iconButton(),
                Tables\Actions\ViewAction::make()->iconButton(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->recordUrl(fn (Order $r) => static::getUrl('view', ['record' => $r]));
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('order_no')->label('Invoice')->weight('bold')->copyable(),
                Infolists\Components\TextEntry::make('created_at')->label('Date')->dateTime('d M Y, h:i A'),
                Infolists\Components\TextEntry::make('source')->label('Type')->formatStateUsing(fn ($state) => $state === Order::SOURCE_STORE ? 'Sale' : 'POS'),
                Infolists\Components\TextEntry::make('creator.name')->label('Sold by')->placeholder('—'),
                Infolists\Components\TextEntry::make('name')->label('Customer'),
                Infolists\Components\TextEntry::make('phone'),
                Infolists\Components\TextEntry::make('email')->placeholder('—'),
                Infolists\Components\TextEntry::make('address')->placeholder('—'),
                Infolists\Components\TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => $state === Order::DELIVERED ? 'Completed' : (Order::STATUSES[$state] ?? $state))
                    ->color(fn ($state) => $state === Order::DELIVERED ? 'success' : 'gray'),
            ]),
            Infolists\Components\Section::make('Items')->schema([
                Infolists\Components\RepeatableEntry::make('items')->hiddenLabel()->columns(5)->schema([
                    Infolists\Components\TextEntry::make('product_name')->label('Product')->columnSpan(2)
                        ->suffix(fn ($record) => $record->variant_label ? ' · '.$record->variant_label : ''),
                    Infolists\Components\TextEntry::make('qty')->formatStateUsing(fn ($state, $record) => \App\Support\Qty::label($state, $record->unit)),
                    Infolists\Components\TextEntry::make('unit_price')->label('Price')->money('BDT'),
                    Infolists\Components\TextEntry::make('line_total')->label('Amount')->money('BDT'),
                ]),
            ]),
            Infolists\Components\Section::make('Payment')->columns(5)->schema([
                Infolists\Components\TextEntry::make('subtotal')->money('BDT'),
                Infolists\Components\TextEntry::make('discount')->money('BDT'),
                Infolists\Components\TextEntry::make('vat_amount')->label('VAT')->money('BDT'),
                Infolists\Components\TextEntry::make('total')->money('BDT')->weight('bold'),
                Infolists\Components\TextEntry::make('due_now')->label('Due')
                    ->state(fn (Order $r) => '৳'.number_format(self::dueOf($r), 2))
                    ->color(fn (Order $r) => self::dueOf($r) > 0.009 ? 'danger' : 'success'),
                Infolists\Components\RepeatableEntry::make('orderPayments')->label('Payments')->columnSpanFull()->columns(4)->schema([
                    Infolists\Components\TextEntry::make('created_at')->label('When')->dateTime('d M Y, h:i A'),
                    Infolists\Components\TextEntry::make('method')->formatStateUsing(fn ($state) => OrderPayment::METHODS[$state] ?? $state),
                    Infolists\Components\TextEntry::make('amount')->money('BDT'),
                    Infolists\Components\TextEntry::make('reference')->placeholder('—')
                        ->suffix(fn ($record) => $record->is_due_collection ? ' (due collected)' : '')
                        ->url(fn ($record) => $record->receipt_no ? route('admin.payments.receipt', ['no' => $record->receipt_no]) : null, true)
                        ->formatStateUsing(fn ($state, $record) => trim(($record->receipt_no ? $record->receipt_no.' · ' : '').($state ?? ''), ' ·') ?: '—'),
                ]),
            ]),
            Infolists\Components\Section::make('Note')->visible(fn (Order $r) => filled($r->customer_note))->schema([
                Infolists\Components\TextEntry::make('customer_note')->hiddenLabel(),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSales::route('/'),
            'create' => Pages\CreateSale::route('/new'),
            'view' => Pages\ViewSale::route('/{record}'),
        ];
    }
}
