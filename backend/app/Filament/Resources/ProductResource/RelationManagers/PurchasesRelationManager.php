<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Filament\Resources\PurchaseResource;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** প্রোডাক্টের ডিটেইলস → Purchase history: কোন সাপ্লায়ার থেকে কবে কত দামে কেনা (কেনার দাম তাই Purchases পার্মিশন লাগে) */
class PurchasesRelationManager extends RelationManager
{
    protected static string $relationship = 'purchaseItems';

    protected static ?string $title = 'Purchase history';

    protected static ?string $icon = 'heroicon-o-shopping-bag';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return \App\Support\Permissions::can('purchases');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->select('purchase_items.*')
                ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                ->whereIn('purchase_items.purchase_id', Purchase::query()->select('purchases.id'))
                ->with(['purchase.supplier', 'variant']))
            ->defaultSort(fn (Builder $query) => $query->orderBy('purchases.purchase_date', 'desc')->orderByDesc('purchase_items.id'))
            ->paginated([10, 25, 50])->defaultPaginationPageOption(10)
            ->emptyStateHeading('No purchases yet')
            ->columns([
                Tables\Columns\TextColumn::make('purchase.purchase_date')->label('Date')->date('d M Y')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('purchases.purchase_date', $direction)),
                Tables\Columns\TextColumn::make('purchase.purchase_no')->label('Purchase no')->weight('bold')
                    ->description(fn (PurchaseItem $r) => $r->purchase?->supplier_invoice ? 'Bill '.$r->purchase->supplier_invoice : null)
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('purchases.purchase_no', 'like', "%{$search}%")),
                Tables\Columns\TextColumn::make('purchase.supplier.name')->label('Supplier')->placeholder('—'),
                Tables\Columns\TextColumn::make('variant_id')->label('Variant')->placeholder('—')->toggleable()
                    ->state(fn (PurchaseItem $r) => $r->variant?->label()),
                Tables\Columns\TextColumn::make('qty')->label('Qty')->alignCenter()
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3, '.', ''), '0'), '.')),
                Tables\Columns\TextColumn::make('unit_cost')->label('Unit cost')->money('BDT')->alignEnd(),
                Tables\Columns\TextColumn::make('line_total')->label('Total')->money('BDT')->alignEnd()->weight('bold'),
                Tables\Columns\TextColumn::make('batch_no')->label('Batch')->placeholder('—')->toggleable(isToggledHiddenByDefault: true)
                    ->description(fn (PurchaseItem $r) => $r->expiry_date ? 'Exp '.$r->expiry_date->format('d M Y') : null),
                Tables\Columns\TextColumn::make('purchase.status')->label('Status')->badge()
                    ->formatStateUsing(fn ($state) => Purchase::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        Purchase::RECEIVED => 'success', Purchase::ORDERED => 'warning', Purchase::CANCELLED => 'danger', default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Status')->options(Purchase::STATUSES)
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('purchases.status', $data['value']) : $query),
                Tables\Filters\SelectFilter::make('supplier')->label('Supplier')
                    ->options(fn () => \App\Models\Supplier::orderBy('name')->pluck('name', 'id')->all())->searchable()
                    ->query(fn (Builder $query, array $data) => filled($data['value'] ?? null) ? $query->where('purchases.supplier_id', $data['value']) : $query),
                Tables\Filters\Filter::make('date')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('From'),
                        Forms\Components\DatePicker::make('until')->label('Until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('purchases.purchase_date', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('purchases.purchase_date', '<=', $d))),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open purchase')
                    ->url(fn (PurchaseItem $r) => $r->purchase && PurchaseResource::canAccess() ? self::purchaseUrl($r->purchase) : null),
            ]);
    }

    private static function purchaseUrl(Purchase $p): string
    {
        return array_key_exists('view', PurchaseResource::getPages())
            ? PurchaseResource::getUrl('view', ['record' => $p])
            : PurchaseResource::getUrl('edit', ['record' => $p]);
    }
}
