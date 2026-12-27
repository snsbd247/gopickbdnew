<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductBatchResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\DamageRecord;
use App\Models\ProductBatch;
use App\Services\Inventory\Batches;
use App\Services\Returns\ReturnService;
use App\Support\Permissions;
use App\Support\Qty;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** ব্যাচ আর মেয়াদ (ফেজ ১১) — পারচেজে ব্যাচ/মেয়াদ দিলে তৈরি হয়; বিক্রিতে আগে-মেয়াদ-শেষ আগে কমে */
class ProductBatchResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'inventory';

    public const SOON_DAYS = 30;

    protected static ?string $model = ProductBatch::class;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $modelLabel = 'batch';
    protected static ?string $slug = 'inventory/batches';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function expiryPill(ProductBatch $b): string
    {
        if (! $b->expiry_date) {
            return Ui::pill('No expiry', 'gray')->toHtml();
        }
        $days = (int) now()->startOfDay()->diffInDays($b->expiry_date, false);

        return match (true) {
            $days < 0 => Ui::pill('Expired', 'red')->toHtml(),
            $days <= self::SOON_DAYS => Ui::pill($days.' days left', 'amber')->toHtml(),
            default => Ui::pill($b->expiry_date->format('M j, Y'), 'green')->toHtml(),
        };
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.mainImage', 'variant', 'warehouse']))
            ->defaultSort('expiry_date')
            ->columns([
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()
                    ->formatStateUsing(fn ($state, ProductBatch $r) => Ui::thumb($r->product?->mainImage?->path, $r->product?->name ?? '—', $r->variant ? StockItemSelect::variantLabel($r->variant) : $r->product?->sku)),
                Tables\Columns\TextColumn::make('batch_no')->label('Batch')->searchable()->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse'),
                Tables\Columns\TextColumn::make('qty_left')->label('Left')->alignCenter()
                    ->formatStateUsing(fn ($state, ProductBatch $r) => Qty::fmt($r->qty_left).' / '.Qty::fmt($r->qty_received)),
                Tables\Columns\TextColumn::make('mrp')->label('MRP (one)')->alignEnd()->placeholder('—')->formatStateUsing(fn ($state) => '৳'.number_format((float) $state, 2))
                    ->visible(fn () => \App\Services\Pharmacy\Pharmacy::on()),
                Tables\Columns\TextColumn::make('expiry_date')->label('Expiry')->sortable()->html()->alignCenter()
                    ->formatStateUsing(fn ($state, ProductBatch $r) => self::expiryPill($r))->placeholder(Ui::pill('No expiry', 'gray')),
            ])
            ->actions([
                Tables\Actions\Action::make('correct')->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->tooltip('Correct the quantity')
                    ->visible(fn () => Permissions::can('batches', 'edit'))
                    ->modalHeading(fn (ProductBatch $r) => 'Batch '.$r->batch_no.' · '.($r->product?->name ?? ''))
                    ->modalDescription('Count this batch on the shelf and write the real number. The total stock does not change: only how it is split between batches.')
                    ->fillForm(fn (ProductBatch $r) => ['qty' => $r->qty_left])
                    ->form([
                        Forms\Components\TextInput::make('qty')->label('Really on the shelf')->numeric()->minValue(0)->required(),
                        Forms\Components\TextInput::make('note')->label('Note')->maxLength(200)->placeholder('e.g. sold earlier, counted today'),
                    ])
                    ->action(fn (ProductBatch $r, array $data) => self::run(fn () => app(Batches::class)->correct($r, (float) $data['qty'], $data['note'] ?? null), 'Batch corrected')),
                Tables\Actions\Action::make('mrp')->iconButton()->icon('heroicon-o-tag')->color('gray')->tooltip('Change the MRP')
                    ->visible(fn (ProductBatch $r) => Permissions::can('batches', 'edit') && \App\Services\Pharmacy\Pharmacy::of([$r->product_id])->isNotEmpty())
                    ->modalHeading(fn (ProductBatch $r) => 'MRP · '.($r->product?->name ?? '').' · '.$r->batch_no)
                    ->fillForm(fn (ProductBatch $r) => ['mrp' => $r->mrp !== null ? round($r->mrp * self::strip($r), 2) : null])
                    ->form(fn (ProductBatch $r) => [Forms\Components\TextInput::make('mrp')->label(self::strip($r) > 1 ? 'MRP of a strip ('.self::strip($r).' pcs)' : 'MRP of one')->numeric()->minValue(0.01)->prefix('৳')->required()])
                    ->action(function (ProductBatch $r, array $data) {
                        $r->update(['mrp' => round((float) $data['mrp'] / self::strip($r), 4)]);
                        Notification::make()->title('MRP changed')->success()->send();
                    }),
                Tables\Actions\Action::make('writeoff')->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Take out of stock (expired / damaged)')
                    ->visible(fn (ProductBatch $r) => $r->qty_left > 0 && Permissions::can('batches', 'edit'))
                    ->modalHeading(fn (ProductBatch $r) => 'Take out of stock · '.($r->product?->name ?? '').' · '.$r->batch_no)
                    ->modalDescription('The stock goes down and the loss is written in Damaged stock and in the accounts.')
                    ->fillForm(fn (ProductBatch $r) => ['qty' => $r->qty_left, 'reason' => $r->expiry_date?->isPast() ? 'expired' : 'broken', 'status' => 'written_off'])
                    ->form([
                        Forms\Components\TextInput::make('qty')->label('How many')->numeric()->minValue(0.001)->maxValue(fn (ProductBatch $r) => $r->qty_left)->required(),
                        Forms\Components\Select::make('reason')->options(collect(DamageRecord::REASONS)->except('customer_return')->all())->required(),
                        Forms\Components\Select::make('status')->label('What now')->required()
                            ->options(['written_off' => 'Write off (loss)', 'to_supplier' => 'Return to supplier']),
                        Forms\Components\TextInput::make('note')->maxLength(200),
                    ])
                    ->action(fn (ProductBatch $r, array $data) => self::run(fn () => app(ReturnService::class)->recordDamage($r->product_id, $r->product_variant_id, $r->warehouse_id,
                        Qty::of($data['qty']), $data['reason'], $data['note'] ?? null, null, $data['status'], auth()->user(), $r->id), 'Taken out of stock')),
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('Stock history of this product')
                    ->url(fn (ProductBatch $r) => StockMovementResource::getUrl().'?product='.$r->product_id),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    private static function strip(ProductBatch $b): int
    {
        return \App\Services\Pharmacy\Pharmacy::of([$b->product_id])->first()?->strip_size ?? 1;
    }

    private static function run(\Closure $do, string $ok): void
    {
        try {
            $do();
            Notification::make()->title($ok)->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProductBatches::route('/')];
    }
}
