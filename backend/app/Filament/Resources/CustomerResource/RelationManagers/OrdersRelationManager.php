<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\OrderBadges;
use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'orders';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('order_no')
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('order_no')->weight('bold'),
                Tables\Columns\TextColumn::make('source')->badge()
                    ->formatStateUsing(fn ($state) => OrderBadges::sourceLabel($state))
                    ->color(fn ($state) => OrderBadges::sourceColor($state)),
                Tables\Columns\TextColumn::make('total')->money('BDT'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => OrderBadges::statusLabel($state))
                    ->color(fn ($state) => OrderBadges::statusColor($state)),
                Tables\Columns\TextColumn::make('created_at')->dateTime('d M Y'),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->icon('heroicon-o-eye')
                    ->url(fn (Order $r) => OrderResource::getUrl('view', ['record' => $r])),
            ]);
    }
}
