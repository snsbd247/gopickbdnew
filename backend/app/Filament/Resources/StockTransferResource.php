<?php

namespace App\Filament\Resources;

use App\Filament\Resources\StockTransferResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\StockTransfer;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Throwable;

/** গুদাম থেকে গুদামে মাল পাঠানো (ফেজ ১১) */
class StockTransferResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'inventory';

    protected static ?string $model = StockTransfer::class;
    protected static ?string $navigationIcon = 'heroicon-o-arrows-right-left';
    protected static ?string $modelLabel = 'transfer';
    protected static ?string $slug = 'inventory/transfers';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\Select::make('from_warehouse_id')->label('From')->options(fn () => Warehouse::options())->required()
                    ->default(fn () => app(StockService::class)->branchWarehouse(\App\Support\Branches::currentId())->id),
                // গন্তব্য: সব শাখার গুদাম (শাখার স্টাফ অন্য শাখায় পাঠাতে পারেন)
                Forms\Components\Select::make('to_warehouse_id')->label('To')->options(fn () => \App\Support\Branches::withoutFilter(fn () => Warehouse::options()))->required()->different('from_warehouse_id')
                    ->helperText(fn () => \App\Support\Branches::enabled() ? 'To another branch: Send, then that branch clicks Receive when the goods arrive.' : null),
                Forms\Components\DatePicker::make('transfer_date')->label('Date')->default(now())->required()->native(false),
                Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
            ]),
            Forms\Components\Repeater::make('lines')->label('Products')->required()->minItems(1)->columns(6)->addActionLabel('Add product')
                ->schema([
                    StockItemSelect::make('item')->columnSpan(5)->distinct()->live(),
                    Forms\Components\TextInput::make('qty')->numeric()->step('any')->required()->minValue(0.001)->default(1),
                    // সিরিয়াল (মডিউল serials): কোন পিসগুলো যাচ্ছে
                    Forms\Components\Textarea::make('serials')->label('Serial numbers being moved (one per line)')->rows(2)->columnSpanFull()
                        ->visible(fn (Forms\Get $get) => \App\Services\Serial\Serials::tracked(StockItemSelect::parse($get('item'))[0]))
                        ->placeholder('Scan each box'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['from', 'to'])->withSum('items', 'qty')->withCount('items'))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('transfer_no')->label('Transfer')->searchable()->html()
                    ->formatStateUsing(fn ($state, StockTransfer $r) => new HtmlString('<span class="nr-mono">'.e($state).'</span><span class="nr-sub-line muted">'.e($r->transfer_date?->format('M j, Y')).'</span>')),
                Tables\Columns\TextColumn::make('route')->label('From → To')->state(fn (StockTransfer $r) => ($r->from?->name ?? '—').' → '.($r->to?->name ?? '—')),
                Tables\Columns\TextColumn::make('items_count')->label('Products')->alignCenter(),
                Tables\Columns\TextColumn::make('items_sum_qty')->label('Units')->alignCenter(),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(StockTransfer::STATUSES[$state] ?? $state, match ($state) { 'completed' => 'green', 'cancelled' => 'red', 'in_transit' => 'blue', default => 'amber' })),
            ])
            ->actions([
                Tables\Actions\Action::make('send')->iconButton()->icon('heroicon-o-paper-airplane')->color('info')->tooltip('Send — goods leave this branch')
                    ->visible(fn (StockTransfer $r) => $r->status === 'draft' && $r->betweenBranches() && StockTransfer::canActAt($r->from_warehouse_id))->requiresConfirmation()
                    ->action(function (StockTransfer $r) {
                        try {
                            app(StockService::class)->sendTransfer($r);
                            Notification::make()->title('Sent — waiting for the other branch to receive')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('receive')->iconButton()->icon('heroicon-o-inbox-arrow-down')->color('success')->tooltip('Receive — goods arrived')
                    ->visible(fn (StockTransfer $r) => $r->status === 'in_transit' && StockTransfer::canActAt($r->to_warehouse_id))->requiresConfirmation()
                    ->action(function (StockTransfer $r) {
                        try {
                            app(StockService::class)->receiveTransfer($r);
                            Notification::make()->title('Received — stock added')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('complete')->iconButton()->icon('heroicon-o-check-circle')->color('success')->tooltip('Complete — move the stock')
                    ->visible(fn (StockTransfer $r) => $r->status === 'draft' && ! $r->betweenBranches())->requiresConfirmation()
                    ->action(function (StockTransfer $r) {
                        try {
                            app(StockService::class)->completeTransfer($r);
                            Notification::make()->title('Stock moved')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit')->visible(fn (StockTransfer $r) => $r->status === 'draft'),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('cancel')->label('Cancel transfer')->icon('heroicon-o-x-mark')
                        ->authorize(fn () => \App\Support\Permissions::can('transfers', 'edit'))
                        ->visible(fn (StockTransfer $r) => $r->status === 'draft')->requiresConfirmation()
                        ->action(fn (StockTransfer $r) => self::cancel($r)),
                    // পথে থাকা মাল: বাতিল করলে পাঠানো গুদামে ফেরত (মুছে দিলে মাল হারিয়ে যেত)
                    Tables\Actions\Action::make('cancelReturn')->label('Cancel & return to sender')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                        ->authorize(fn () => \App\Support\Permissions::can('transfers', 'edit'))
                        ->visible(fn (StockTransfer $r) => $r->status === 'in_transit' && StockTransfer::canActAt($r->from_warehouse_id))
                        ->requiresConfirmation()->modalDescription('The goods (and serial numbers) go back into the sending warehouse.')
                        ->action(fn (StockTransfer $r) => self::cancel($r)),
                    // শুধু Draft/Cancelled মুছা যায় — পথে থাকা বা সম্পন্ন ট্রান্সফারে স্টক নড়েছে
                    Tables\Actions\DeleteAction::make()->visible(fn (StockTransfer $r) => in_array($r->status, ['draft', 'cancelled'], true)),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    /** Draft অথবা পথে থাকা (মাল ফেরত) ট্রান্সফার বাতিল */
    private static function cancel(StockTransfer $r): void
    {
        try {
            app(StockService::class)->cancelTransfer($r);
            Notification::make()->title($r->status === 'in_transit' ? 'Cancelled — goods are back in the sending warehouse' : 'Transfer cancelled')->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** সার্ভারেও: শুধু Draft/Cancelled মুছা যায় */
    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool
    {
        return in_array($record->status, ['draft', 'cancelled'], true) && parent::canDelete($record);
    }

    /** ফর্মের lines → items টেবিল */
    public static function syncItems(StockTransfer $t, array $lines): void
    {
        $t->items()->delete();
        foreach ($lines as $l) {
            [$pid, $vid] = StockItemSelect::parse($l['item'] ?? null);
            $q = \App\Support\Qty::forProduct(\App\Models\Product::find($pid), $l['qty'] ?? 0);
            if ($pid && $q > 0) {
                $t->items()->create(['product_id' => $pid, 'product_variant_id' => $vid, 'qty' => $q,
                    'serials' => \App\Services\Serial\Serials::tracked($pid) ? implode("\n", \App\Services\Serial\Serials::parse($l['serials'] ?? '')) ?: null : null]);
            }
        }
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListStockTransfers::route('/'),
            'create' => Pages\CreateStockTransfer::route('/create'),
            'edit' => Pages\EditStockTransfer::route('/{record}/edit'),
        ];
    }
}
