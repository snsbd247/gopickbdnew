<?php

namespace App\Filament\Resources\ProductResource\RelationManagers;

use App\Models\StockMovement;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** প্রোডাক্টের ডিটেইলস → Stock movement: স্টক কবে, কেন, কোন গুদামে কত বাড়ল/কমল */
class StockMovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'stockMovements';

    protected static ?string $title = 'Stock movement';

    protected static ?string $icon = 'heroicon-o-arrows-right-left';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return \App\Support\Permissions::can('stock_movements') || \App\Support\Permissions::can('stock');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['warehouse', 'variant', 'creator']))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('No stock movement yet')
            // v1.39.0: টেবিলে যা ফিল্টার করা, সেটাই প্রিন্ট/ডাউনলোড
            ->headerActions([
                Tables\Actions\Action::make('printMovements')->label('Print')->icon('heroicon-o-printer')->color('gray')
                    ->url(fn () => route('admin.stock-movement.print', $this->reportQuery()))->openUrlInNewTab(),
                Tables\Actions\Action::make('csvMovements')->label('CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->url(fn () => route('admin.stock-movement.print', $this->reportQuery(['format' => 'csv']))),
                Tables\Actions\Action::make('xlsxMovements')->label('Excel')->icon('heroicon-o-table-cells')->color('gray')
                    ->url(fn () => route('admin.stock-movement.print', $this->reportQuery(['format' => 'xlsx']))),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Date')->dateTime('d M Y, h:i A')->sortable(),
                Tables\Columns\TextColumn::make('type')->label('What happened')->badge()
                    ->formatStateUsing(fn ($state) => StockMovement::TYPES[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'purchase', 'opening', 'return', 'transfer_in', 'production', 'sale_cancel' => 'success',
                        'sale', 'transfer_out', 'damage', 'supplier_return', 'production_use', 'warranty' => 'danger',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse')->placeholder('—'),
                Tables\Columns\TextColumn::make('product_variant_id')->label('Variant')->placeholder('—')->toggleable()
                    ->state(fn (StockMovement $r) => $r->variant?->label()),
                Tables\Columns\TextColumn::make('qty')->label('In / out')->alignCenter()->weight('bold')
                    ->formatStateUsing(fn ($state) => ((float) $state > 0 ? '+' : '').rtrim(rtrim(number_format((float) $state, 3, '.', ''), '0'), '.'))
                    ->color(fn ($state) => (float) $state > 0 ? 'success' : ((float) $state < 0 ? 'danger' : 'gray')),
                Tables\Columns\TextColumn::make('stock_after')->label('Stock after')->alignCenter()->placeholder('—')
                    ->formatStateUsing(fn ($state) => $state === null ? null : rtrim(rtrim(number_format((float) $state, 3, '.', ''), '0'), '.')),
                Tables\Columns\TextColumn::make('reference')->label('Reference')->placeholder('—')
                    ->state(fn (StockMovement $r) => self::refLabel($r)),
                Tables\Columns\TextColumn::make('note')->label('Note')->placeholder('—')->limit(40)->toggleable(),
                Tables\Columns\TextColumn::make('creator.name')->label('By')->placeholder('System')->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->label('What happened')->options(StockMovement::TYPES)->multiple(),
                Tables\Filters\SelectFilter::make('warehouse_id')->label('Warehouse')
                    ->options(fn () => \App\Models\Warehouse::orderBy('name')->pluck('name', 'id')->all()),
                Tables\Filters\SelectFilter::make('direction')->label('In / out')->options(['in' => 'Stock in', 'out' => 'Stock out'])
                    ->query(fn (Builder $query, array $data) => match ($data['value'] ?? null) {
                        'in' => $query->where('qty', '>', 0),
                        'out' => $query->where('qty', '<', 0),
                        default => $query,
                    }),
                Tables\Filters\Filter::make('date')
                    ->form([
                        Forms\Components\DatePicker::make('from')->label('From'),
                        Forms\Components\DatePicker::make('until')->label('Until'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ]);
    }

    /** প্রিন্ট/ডাউনলোডের লিংকে টেবিলের চলতি ফিল্টার */
    public function reportQuery(array $extra = []): array
    {
        $f = $this->tableFilters ?? [];

        return array_filter([
            'product' => $this->getOwnerRecord()->getKey(),
            'type' => array_values(array_filter((array) ($f['type']['values'] ?? []))),
            'warehouse' => $f['warehouse_id']['value'] ?? null,
            'direction' => $f['direction']['value'] ?? null,
            'from' => $f['date']['from'] ?? null,
            'until' => $f['date']['until'] ?? null,
        ] + $extra, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** "Order GP-…", "Purchase PO-…" ইত্যাদি — রেফারেন্সের নম্বর, না পেলে খালি */
    public static function refLabel(StockMovement $r): ?string
    {
        if (! $r->reference_type || ! $r->reference_id) {
            return null;
        }
        $ref = rescue(fn () => $r->reference, null, false);
        if (! $ref) {
            return class_basename($r->reference_type).' #'.$r->reference_id;
        }
        // বিক্রির লাইন (OrderItem) → সেই অর্ডারের নম্বর
        if ($ref instanceof \App\Models\OrderItem) {
            $o = rescue(fn () => $ref->order()->withoutGlobalScopes()->first(), null, false);

            return $o ? 'Order '.$o->order_no : 'Order item #'.$ref->getKey();
        }
        $no = $ref->order_no ?? $ref->purchase_no ?? $ref->transfer_no ?? $ref->count_no ?? $ref->code ?? ('#'.$ref->getKey());

        return class_basename($r->reference_type).' '.$no;
    }
}
