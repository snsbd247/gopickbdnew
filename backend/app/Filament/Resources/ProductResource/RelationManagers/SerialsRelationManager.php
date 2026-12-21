<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Resources\OrderResource;
use App\Filament\Resources\ProductSerialResource;
use App\Filament\Support\StockItemSelect;
use App\Models\Product;
use App\Models\ProductSerial;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * প্রোডাক্টের ডিটেইলস → Serial numbers (মালিকের অনুরোধ 2026-12-21, v1.35.1):
 * কোন কোন সিরিয়াল এখন স্টকে আছে (ডিফল্ট), ভ্যারিয়েন্ট আর গুদাম ধরে; ফিল্টার বদলে বিক্রি/ক্লেইম/নষ্ট সবই দেখা যায়।
 */
class SerialsRelationManager extends RelationManager
{
    protected static string $relationship = 'serials';

    protected static ?string $title = 'Serial numbers';

    protected static ?string $icon = 'heroicon-o-qr-code';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return ProductSerialResource::canAccess()
            && ($ownerRecord->track_serial || $ownerRecord->serials()->exists());
    }

    /** ট্যাবের পাশে: এখন স্টকে কয়টা পিস */
    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        return (string) $ownerRecord->serials()->where('status', ProductSerial::IN_STOCK)->count();
    }

    public static function getBadgeColor(Model $ownerRecord, string $pageClass): ?string
    {
        return 'success';
    }

    public static function getBadgeTooltip(Model $ownerRecord, string $pageClass): ?string
    {
        return 'Pieces in stock now';
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        /** @var Product $product */
        $product = $this->getOwnerRecord();
        $hasVariants = $product->variants()->exists();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['variant', 'warehouse', 'order:id,order_no,name,phone', 'supplier:id,name']))
            ->defaultSort('serial')
            ->paginated([10, 25, 50, 100])->defaultPaginationPageOption(25)
            ->emptyStateHeading('No serial numbers here')
            ->emptyStateDescription('Change the status filter to see sold or other pieces.')
            ->columns([
                Tables\Columns\TextColumn::make('serial')->label('Serial no.')->searchable()->sortable()->weight('bold')->copyable()
                    ->extraAttributes(['class' => 'nr-mono'])
                    ->description(fn (ProductSerial $r) => $r->generated ? 'Our sticker' : null),
                Tables\Columns\TextColumn::make('product_variant_id')->label('Variant')->placeholder('—')->sortable()
                    ->state(fn (ProductSerial $r) => $r->variant ? StockItemSelect::variantLabel($r->variant) : null)
                    ->visible($hasVariants),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, ProductSerial $r) => ProductSerialResource::statusPill($r)),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse')->placeholder('—'),
                Tables\Columns\TextColumn::make('created_at')->label('Received')->date('j M Y')->sortable(),
                Tables\Columns\TextColumn::make('unit_cost')->label('Cost')->money('BDT')->placeholder('—')->alignEnd()
                    ->visible(fn () => \App\Support\Permissions::can('purchases'))->toggleable(),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('order_id')->label('Sold to')->html()->placeholder('—')
                    ->formatStateUsing(fn ($state, ProductSerial $r) => $r->order
                        ? '<a href="'.e(OrderResource::getUrl('view', ['record' => $r->order_id])).'"><b>'.e($r->order->order_no).'</b></a><br><span class="nr-empty">'.e($r->order->name).' · '.e($r->order->phone).'</span>'
                        : '—'),
                Tables\Columns\TextColumn::make('warranty_until')->label('Warranty')->html()
                    ->state(fn (ProductSerial $r) => $r->status === ProductSerial::IN_STOCK
                        ? ($r->warranty_months ? $r->warranty_months.' months' : '—')
                        : \App\Filament\Support\Ui::pill(...array_slice($r->warrantyState(), 0, 2))->toHtml()),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Status')->options(ProductSerial::STATUSES)->multiple()
                    ->default([ProductSerial::IN_STOCK]),
                Tables\Filters\SelectFilter::make('product_variant_id')->label('Variant')
                    ->options(fn () => $product->variants()->get()->mapWithKeys(fn ($v) => [$v->id => StockItemSelect::variantLabel($v)])->all())
                    ->visible($hasVariants),
                Tables\Filters\SelectFilter::make('warehouse_id')->label('Warehouse')
                    ->options(fn () => \App\Models\Warehouse::orderBy('name')->pluck('name', 'id')->all()),
            ])
            ->actions([
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('History')
                    ->modalHeading(fn (ProductSerial $r) => 'Serial '.$r->serial)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (ProductSerial $r) => view('filament.partials.serial-history', ['s' => $r->load('events.user', 'claims')])),
                Tables\Actions\Action::make('sticker')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print sticker')
                    ->url(fn (ProductSerial $r) => route('admin.serials.print', ['ids' => $r->id]))->openUrlInNewTab(),
            ]);
    }
}
