<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Support\Ui;
use App\Models\OrderPayment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** কাস্টমার প্রোফাইল → Payment history: হাতে নেয়া সব টাকা (বিক্রির সময় আর পরে বাকি আদায়), মানি রিসিটসহ (v1.36.0) */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'orderPayments';

    protected static ?string $title = 'Payment history';

    protected static ?string $icon = 'heroicon-o-banknotes';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return SalesRelationManager::shown($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('receipt_no')
            ->modifyQueryUsing(fn ($query) => $query->with(['order:id,order_no', 'receiver:id,name']))
            ->defaultSort('order_payments.created_at', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Date')->dateTime('d M Y, h:i A'),
                Tables\Columns\TextColumn::make('receipt_no')->label('Receipt')->placeholder('—')->weight('bold'),
                Tables\Columns\TextColumn::make('order.order_no')->label('Invoice'),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => OrderPayment::METHODS[$state] ?? $state)
                    ->description(fn (OrderPayment $r) => $r->reference),
                Tables\Columns\TextColumn::make('is_due_collection')->label('Type')->html()
                    ->formatStateUsing(fn ($state) => $state ? Ui::pill('Due collected', 'amber') : Ui::pill('At sale', 'blue')),
                Tables\Columns\TextColumn::make('amount')->formatStateUsing(fn ($state) => Ui::money($state))->weight('bold'),
                Tables\Columns\TextColumn::make('receiver.name')->label('Received by')->placeholder('—')->toggleable(),
            ])
            ->actions([
                Tables\Actions\Action::make('receipt')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print money receipt')
                    ->visible(fn (OrderPayment $r) => (bool) $r->receipt_no)
                    ->url(fn (OrderPayment $r) => route('admin.payments.receipt', ['no' => $r->receipt_no]))->openUrlInNewTab(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
