<?php

namespace App\Filament\Resources\SupplierResource\RelationManagers;

use App\Filament\Support\Ui;
use App\Models\PurchaseReturn;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/** সাপ্লায়ার প্রোফাইল → Return history: সাপ্লায়ারকে ফেরত দেয়া মাল (v1.36.0) */
class ReturnsRelationManager extends RelationManager
{
    protected static string $relationship = 'purchaseReturns';

    protected static ?string $title = 'Return history';

    protected static ?string $icon = 'heroicon-o-arrow-uturn-left';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('return_no')
            ->modifyQueryUsing(fn ($query) => $query->with(['purchase:id,purchase_no', 'items', 'refundAccount:id,name']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('return_no')->label('Return')->html()
                    ->formatStateUsing(fn ($state, PurchaseReturn $r) => Ui::two((string) $state, $r->return_date?->format('d M Y'))),
                Tables\Columns\TextColumn::make('purchase.purchase_no')->label('Purchase'),
                Tables\Columns\TextColumn::make('items')->label('Items')->wrap()
                    ->state(fn (PurchaseReturn $r) => $r->items->map(fn ($i) => $i->description.' ×'.\App\Support\Qty::fmt($i->qty))->implode(', ')),
                Tables\Columns\TextColumn::make('amount')->label('Value')->formatStateUsing(fn ($state) => Ui::money($state))->weight('bold'),
                Tables\Columns\TextColumn::make('refund_amount')->label('Money back')->html()
                    ->formatStateUsing(fn ($state, PurchaseReturn $r) => (float) $state > 0 ? Ui::two(Ui::money($state), $r->refundAccount?->name) : '—'),
                Tables\Columns\TextColumn::make('reason')->placeholder('—')->limit(40),
            ])
            ->actions([
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print')
                    ->url(fn (PurchaseReturn $r) => route('admin.purchase-returns.print', ['id' => $r->id]))->openUrlInNewTab(),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }
}
