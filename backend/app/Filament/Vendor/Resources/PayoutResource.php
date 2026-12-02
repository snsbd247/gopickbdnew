<?php

namespace App\Filament\Vendor\Resources;

use App\Filament\Support\Ui;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\PayoutResource\Pages;
use App\Models\Vendor;
use App\Models\VendorPayout;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** ভেন্ডরের ওয়ালেট আর টাকা তোলা (ফেজ ১৫) */
class PayoutResource extends Resource
{
    protected static ?string $model = VendorPayout::class;
    protected static ?string $navigationIcon = 'heroicon-o-wallet';
    protected static ?string $navigationLabel = 'Wallet & withdraw';
    protected static ?string $modelLabel = 'withdrawal';
    protected static ?string $slug = 'wallet';
    protected static ?int $navigationSort = 4;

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

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('payout_no')->label('No.')->html()
                    ->formatStateUsing(fn ($state, VendorPayout $r) => Ui::two($state, $r->created_at?->format('d M Y, h:i A'))),
                Tables\Columns\TextColumn::make('method')->label('Sent to')->html()
                    ->formatStateUsing(fn ($state, VendorPayout $r) => Ui::two(Vendor::PAYOUT_METHODS[$state] ?? $state, $r->account)),
                Tables\Columns\TextColumn::make('amount')->alignEnd()->html()->formatStateUsing(fn ($state) => '<b>'.e(Ui::money($state)).'</b>'),
                Tables\Columns\TextColumn::make('status')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(VendorPayout::STATUSES[$state] ?? $state, match ($state) { 'paid' => 'green', 'requested' => 'amber', default => 'red' })),
                Tables\Columns\TextColumn::make('reference')->label('TrxID / note')->html()
                    ->formatStateUsing(fn ($state, VendorPayout $r) => Ui::two($state ?: '—', $r->status === 'rejected' ? $r->note : $r->decided_at?->format('d M Y')))
                    ->placeholder('—'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPayouts::route('/')];
    }
}
