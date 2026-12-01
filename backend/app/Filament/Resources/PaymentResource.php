<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PaymentResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Payment;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** বিকাশ পেমেন্টের তালিকা (শুধু দেখা — refund অর্ডার পেজ থেকে) */
class PaymentResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Payment::class;
    protected static ?string $navigationIcon = 'heroicon-o-credit-card';
    protected static ?string $navigationLabel = 'bKash payments';
    protected static ?string $modelLabel = 'payment';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('order:id,order_no,name,phone'))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Date')->dateTime('d M Y, h:i A')->sortable(),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->weight('bold')->searchable()
                    ->url(fn (Payment $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                Tables\Columns\TextColumn::make('order.name')->label('Customer')->description(fn (Payment $r) => $r->order?->phone),
                Tables\Columns\TextColumn::make('purpose')->badge()->color('gray')
                    ->formatStateUsing(fn ($state) => ['full' => 'Full payment', 'advance' => 'Advance', 'delivery_charge' => 'Delivery charge'][$state] ?? $state),
                Tables\Columns\TextColumn::make('amount')->money('BDT')->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('BDT')->label('Total')),
                Tables\Columns\TextColumn::make('trx_id')->label('TrxID')->copyable()->searchable()->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->color(fn ($state) => match ($state) { 'completed' => 'success', 'refunded' => 'warning', 'failed', 'cancelled' => 'danger', default => 'gray' }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options(['initiated' => 'Initiated', 'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPayments::route('/')];
    }
}
