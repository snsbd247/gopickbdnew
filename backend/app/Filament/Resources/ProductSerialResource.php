<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductSerialResource\Pages;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\ProductSerial;
use App\Services\Serial\Serials;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** সিরিয়াল নম্বর (মডিউল serials, v1.33.0): কোন পিস কোথায়, কার কাছে বিক্রি, ওয়ারেন্টি, পুরো ইতিহাস */
class ProductSerialResource extends Resource
{
    protected static ?string $model = ProductSerial::class;
    protected static ?string $navigationIcon = 'heroicon-o-qr-code';
    protected static ?string $modelLabel = 'serial number';
    protected static ?string $slug = 'inventory/serials';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Serials::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function statusPill(ProductSerial $s): string
    {
        return Ui::pill(ProductSerial::STATUSES[$s->status] ?? $s->status, ProductSerial::TONES[$s->status] ?? 'gray')->toHtml();
    }

    public static function table(Table $table): Table
    {
        $edit = fn () => Permissions::can('serials', 'edit');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product.mainImage', 'variant', 'warehouse', 'order:id,order_no,name,phone', 'supplier:id,name']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('serial')->label('Serial no.')->searchable()->extraAttributes(['class' => 'nr-mono'])->weight('bold')
                    ->description(fn (ProductSerial $r) => $r->generated ? 'Our sticker' : null),
                Tables\Columns\TextColumn::make('product_id')->label('Product')->html()
                    ->formatStateUsing(fn ($state, ProductSerial $r) => Ui::thumb($r->product?->mainImage?->path, $r->product?->name ?? '—', $r->variant ? StockItemSelect::variantLabel($r->variant) : $r->product?->sku)),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()->formatStateUsing(fn ($state, ProductSerial $r) => self::statusPill($r)),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Warehouse')->placeholder('—'),
                Tables\Columns\TextColumn::make('order_id')->label('Sold to')->html()
                    ->formatStateUsing(fn ($state, ProductSerial $r) => $r->order
                        ? '<a href="'.e(OrderResource::getUrl('view', ['record' => $r->order_id])).'"><b>'.e($r->order->order_no).'</b></a><br><span class="nr-empty">'.e($r->order->name).' · '.e($r->order->phone).'</span>'
                        : '—')->placeholder('—'),
                Tables\Columns\TextColumn::make('warranty_until')->label('Warranty')->html()
                    ->state(fn (ProductSerial $r) => $r->status === ProductSerial::IN_STOCK ? ($r->warranty_months ? $r->warranty_months.' months' : '—') : Ui::pill(...array_slice($r->warrantyState(), 0, 2))->toHtml()),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->placeholder('—')->toggleable(isToggledHiddenByDefault: true)
                    ->description(fn (ProductSerial $r) => $r->supplier_warranty_until ? 'Supplier warranty till '.$r->supplier_warranty_until->format('j M Y') : null),
                Tables\Columns\TextColumn::make('created_at')->label('Received')->date('j M Y')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('History')
                    ->modalHeading(fn (ProductSerial $r) => 'Serial '.$r->serial)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (ProductSerial $r) => view('filament.partials.serial-history', ['s' => $r->load('events.user', 'claims')])),
                Tables\Actions\Action::make('sticker')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print sticker')
                    ->url(fn (ProductSerial $r) => route('admin.serials.print', ['ids' => $r->id]))->openUrlInNewTab(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('damaged')->label('Mark damaged')->icon('heroicon-o-exclamation-triangle')->color('danger')
                        ->visible(fn (ProductSerial $r) => $edit() && $r->status === ProductSerial::IN_STOCK)
                        ->form([Forms\Components\TextInput::make('note')->label('What happened')->maxLength(200)])
                        ->action(fn (ProductSerial $r, array $data) => self::condition($r, ProductSerial::DAMAGED, $data['note'] ?? null)),
                    Tables\Actions\Action::make('lost')->label('Mark lost / missing')->icon('heroicon-o-question-mark-circle')->color('danger')
                        ->visible(fn (ProductSerial $r) => $edit() && $r->status === ProductSerial::IN_STOCK)
                        ->form([Forms\Components\TextInput::make('note')->label('Note')->maxLength(200)])
                        ->action(fn (ProductSerial $r, array $data) => self::condition($r, ProductSerial::LOST, $data['note'] ?? null)),
                    Tables\Actions\Action::make('back')->label('Back in stock')->icon('heroicon-o-arrow-uturn-left')->color('success')
                        ->visible(fn (ProductSerial $r) => $edit() && in_array($r->status, [ProductSerial::DAMAGED, ProductSerial::LOST, ProductSerial::AT_SUPPLIER, ProductSerial::REPLACED], true)
                            && ! $r->claims()->whereIn('status', \App\Models\WarrantyClaim::OPEN)->exists())
                        ->form([Forms\Components\TextInput::make('note')->label('Note (e.g. repaired by supplier, found)')->maxLength(200)])
                        ->action(fn (ProductSerial $r, array $data) => self::condition($r, ProductSerial::IN_STOCK, $data['note'] ?? null)),
                    Tables\Actions\Action::make('toSupplier')->label('Send to supplier')->icon('heroicon-o-truck')
                        ->visible(fn (ProductSerial $r) => $edit() && in_array($r->status, [ProductSerial::DAMAGED, ProductSerial::REPLACED], true))
                        ->requiresConfirmation()->modalDescription(fn (ProductSerial $r) => $r->supplier_warranty_until && $r->supplier_warranty_until->isPast()
                            ? 'Careful: the supplier warranty ended on '.$r->supplier_warranty_until->format('j M Y').'.' : 'The piece is marked as with the supplier.')
                        ->action(function (ProductSerial $r) {
                            $r->update(['status' => ProductSerial::AT_SUPPLIER]);
                            app(Serials::class)->log($r, 'to_supplier', $r->supplier?->name);
                            Notification::make()->title('Marked as sent to the supplier')->success()->send();
                        }),
                ])->visible($edit),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('stickers')->label('Print stickers')->icon('heroicon-o-printer')
                    ->action(fn (Collection $records, $livewire) => $livewire->js('window.open('.json_encode(route('admin.serials.print', ['ids' => $records->pluck('id')->implode(',')])).', "_blank")'))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    private static function condition(ProductSerial $r, string $to, ?string $note): void
    {
        try {
            app(Serials::class)->setCondition($r, $to, $note, auth()->user());
            Notification::make()->title('Serial '.$r->serial.': '.ProductSerial::STATUSES[$to])->body('Stock was updated too.')->success()->send();
        } catch (\RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListProductSerials::route('/')];
    }
}
