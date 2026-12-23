<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DamageRecordResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\DamageRecord;
use App\Models\Supplier;
use App\Services\Returns\ReturnService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Throwable;

/** নষ্ট মাল (ফেজ ১২): গুদামে নষ্ট হলে এন্ট্রি; রিটার্নে নষ্ট পেলে নিজে থেকে আসে — তারপর নিষ্পত্তি */
class DamageRecordResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'returns';

    protected static ?string $model = DamageRecord::class;
    protected static ?string $navigationIcon = 'heroicon-o-exclamation-triangle';
    protected static ?string $modelLabel = 'damage';
    protected static ?string $slug = 'returns/damage';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false; // "Record damage" অ্যাকশন দিয়ে (স্টক থেকে বাদ যায়)
    }

    /** শাখার স্টাফ শুধু নিজের শাখার গুদামের নষ্ট মাল দেখে */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Support\Branches::scopeByWarehouse(parent::getEloquentQuery());
    }

    public static function table(Table $table): Table
    {
        $resolve = fn (string $name, string $label, string $icon, array $form, string $action) => Tables\Actions\Action::make($name)->label($label)->icon($icon)
            ->visible(fn (DamageRecord $r) => in_array($r->status, ['written_off', 'repair', 'to_supplier'], true))
            ->form($form)
            ->action(function (DamageRecord $r, array $data) use ($action) {
                try {
                    app(ReturnService::class)->resolveDamage($r, $action, (float) ($data['amount'] ?? 0), isset($data['supplier_id']) ? (int) $data['supplier_id'] : null,
                        isset($data['account_id']) ? (int) $data['account_id'] : null);
                    Notification::make()->title('Saved')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.mainImage', 'variant', 'warehouse', 'supplier']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('damage_no')->label('Damage')->searchable()->html()
                    ->formatStateUsing(fn ($state, DamageRecord $r) => new HtmlString('<span class="nr-mono">'.e($state).'</span><span class="nr-sub-line muted">'.e($r->created_at?->format('M j, Y')).'</span>')),
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()
                    ->formatStateUsing(fn ($state, DamageRecord $r) => Ui::thumb($r->product?->mainImage?->path, $r->product?->name ?? '—', $r->variant ? StockItemSelect::variantLabel($r->variant) : $r->warehouse?->name)),
                Tables\Columns\TextColumn::make('qty')->alignCenter(),
                Tables\Columns\TextColumn::make('reason')->formatStateUsing(fn ($state) => DamageRecord::REASONS[$state] ?? $state)
                    ->description(fn (DamageRecord $r) => $r->source === 'return' ? 'From a return' : null),
                Tables\Columns\TextColumn::make('loss')->label('Loss')->alignEnd()
                    ->state(fn (DamageRecord $r) => Ui::money($r->loss()).((float) $r->recovered > 0 ? ' (got back '.Ui::money($r->recovered).')' : '')),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(DamageRecord::STATUSES[$state] ?? $state, match ($state) {
                        'repair', 'to_supplier' => 'amber', 'repaired' => 'green', 'returned_to_supplier', 'sold_clearance' => 'blue', default => 'red',
                    })),
            ])
            ->actions([
                Tables\Actions\Action::make('photo')->iconButton()->icon('heroicon-o-photo')->color('gray')->tooltip('Photo')
                    ->visible(fn (DamageRecord $r) => (bool) $r->photo)
                    ->url(fn (DamageRecord $r) => \Storage::disk('public')->url($r->photo), shouldOpenInNewTab: true),
                Tables\Actions\ActionGroup::make([
                    $resolve('repaired', 'Repaired — back to stock', 'heroicon-o-wrench-screwdriver', [], 'repaired'),
                    $resolve('supplier', 'Returned to supplier', 'heroicon-o-truck', [
                        Forms\Components\Select::make('supplier_id')->label('Supplier')->options(fn () => Supplier::orderBy('name')->pluck('name', 'id'))->required()->searchable(),
                        Forms\Components\TextInput::make('amount')->label('Credit / money from supplier')->numeric()->minValue(0)->prefix('৳')->default(fn (DamageRecord $r) => $r->value()),
                    ], 'returned_to_supplier'),
                    $resolve('clearance', 'Sold as clearance', 'heroicon-o-tag', [
                        Forms\Components\TextInput::make('amount')->label('Sold for')->numeric()->minValue(0)->prefix('৳')->required(),
                        Forms\Components\Select::make('account_id')->label('Money received into')->options(fn () => Account::cashBankOptions())
                            ->visible(fn () => \App\Support\Modules::enabled('accounting')),
                    ], 'sold_clearance'),
                    $resolve('writeoff', 'Final write-off', 'heroicon-o-trash', [], 'written_off')
                        ->visible(fn (DamageRecord $r) => in_array($r->status, ['repair', 'to_supplier'], true)),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->tooltip('Settle'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function recordForm(): array
    {
        return [
            StockItemSelect::make('item'),
            Forms\Components\Select::make('warehouse_id')->label('Warehouse')->options(fn () => \App\Models\Warehouse::options())->required()
                ->default(fn () => app(\App\Services\Inventory\StockService::class)->defaultWarehouse()->id),
            Forms\Components\TextInput::make('qty')->numeric()->minValue(0.001)->step('any')->required()->default(1),
            Forms\Components\Select::make('reason')->options(collect(DamageRecord::REASONS)->except('customer_return')->all())->required(),
            Forms\Components\Select::make('status')->label('What now')->required()->default('written_off')
                ->options(['written_off' => 'Write off (loss)', 'repair' => 'Send for repair', 'to_supplier' => 'Return to supplier']),
            Forms\Components\FileUpload::make('photo')->image()->disk('public')->directory('damage')->maxSize(4096),
            Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDamageRecords::route('/')];
    }
}
