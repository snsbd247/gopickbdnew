<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VendorEarningResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\VendorEarning;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** কমিশন আর ভেন্ডরের আয়ের লাইন (ফেজ ১৫) — শুধু দেখা; ডেলিভারি/রিটার্ন থেকে নিজে তৈরি হয় */
class VendorEarningResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'multivendor';

    protected static ?string $model = VendorEarning::class;
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';
    protected static ?string $navigationLabel = 'Commission';
    protected static ?string $slug = 'marketplace/commission';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vendor', 'order', 'item']))
            ->defaultSort('id', 'desc')
            ->columns(self::columns(true))
            ->actions([
                Tables\Actions\Action::make('order')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Order')
                    ->url(fn (VendorEarning $r) => $r->order ? OrderResource::getUrl('view', ['record' => $r->order]) : null),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    /** অ্যাডমিন আর ভেন্ডর প্যানেলে একই কলাম (ভেন্ডর প্যানেলে ভেন্ডরের নাম লাগে না) */
    public static function columns(bool $withVendor): array
    {
        return array_values(array_filter([
            Tables\Columns\TextColumn::make('created_at')->label('Date')->html()->sortable()
                ->formatStateUsing(fn ($state, VendorEarning $r) => Ui::two($r->order?->order_no, $r->created_at?->format('d M Y'))),
            $withVendor ? Tables\Columns\TextColumn::make('vendor.shop_name')->label('Vendor') : null,
            Tables\Columns\TextColumn::make('item.product_name')->label('Item')->html()
                ->formatStateUsing(fn ($state, VendorEarning $r) => Ui::two($state, ($r->type === 'reversal' ? 'Returned ' : '').abs($r->qty).' pcs')),
            Tables\Columns\TextColumn::make('sale_amount')->label('Sale')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('commission')->alignEnd()->html()
                ->formatStateUsing(fn ($state, VendorEarning $r) => Ui::two(Ui::money($state), $r->rateLabel().' · '.(VendorEarning::SOURCES[$r->commission_source] ?? ''))),
            Tables\Columns\TextColumn::make('earning')->label('Vendor gets')->alignEnd()->html()
                ->formatStateUsing(fn ($state) => '<b style="color:'.((float) $state < 0 ? '#b91c1c' : '#15803d').'">'.e(Ui::money($state)).'</b>'),
            Tables\Columns\TextColumn::make('status')->alignCenter()->html()
                ->formatStateUsing(fn ($state, VendorEarning $r) => Ui::pill($state === 'settled' ? 'In wallet' : 'Holding', $state === 'settled' ? 'green' : 'amber')),
        ]));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListVendorEarnings::route('/')];
    }
}
