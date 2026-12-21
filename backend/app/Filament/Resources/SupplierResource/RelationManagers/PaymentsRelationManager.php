<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Support\Ui;
use App\Models\SupplierPayment;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/** সাপ্লায়ার প্রোফাইল → Payment history (v1.36.0) */
class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Payment history';

    protected static ?string $icon = 'heroicon-o-banknotes';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('receipt_no')
            ->modifyQueryUsing(fn ($query) => $query->with(['purchase' => fn ($p) => $p->withoutGlobalScope('branch'), 'account:id,name', 'creator:id,name']))
            ->defaultSort('id', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                Tables\Columns\TextColumn::make('paid_on')->label('Date')->date('d M Y'),
                Tables\Columns\TextColumn::make('receipt_no')->label('Voucher')->placeholder('—')->weight('bold'),
                Tables\Columns\TextColumn::make('purchase.purchase_no')->label('Purchase')->placeholder('—'),
                Tables\Columns\TextColumn::make('account.name')->label('Paid from')->placeholder('Cash')->description(fn (SupplierPayment $r) => $r->reference),
                Tables\Columns\TextColumn::make('amount')->formatStateUsing(fn ($state) => Ui::money($state))->weight('bold'),
                Tables\Columns\TextColumn::make('creator.name')->label('By')->placeholder('—')->toggleable(),
            ])
            ->actions([
                Tables\Actions\Action::make('voucher')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print voucher')
                    ->visible(fn (SupplierPayment $r) => (bool) $r->receipt_no)
                    ->url(fn (SupplierPayment $r) => route('admin.payments.receipt', ['no' => $r->receipt_no]))->openUrlInNewTab(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
