<?php

namespace App\Filament\Vendor\Resources;

use App\Filament\Resources\VendorEarningResource;
use App\Filament\Vendor\CurrentVendor;
use App\Filament\Vendor\Resources\EarningResource\Pages;
use App\Models\VendorEarning;
use Filament\Resources\Resource;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** ভেন্ডরের আয়: প্রতিটা ডেলিভারি হওয়া আইটেম — বিক্রি, কমিশন, ভেন্ডরের ভাগ (রিটার্ন মাইনাস) */
class EarningResource extends Resource
{
    protected static ?string $model = VendorEarning::class;
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';
    protected static ?string $navigationLabel = 'Earnings';
    protected static ?string $slug = 'earnings';
    protected static ?int $navigationSort = 3;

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
        return $table->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'item']))
            ->defaultSort('id', 'desc')->columns(VendorEarningResource::columns(false));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListEarnings::route('/')];
    }
}
