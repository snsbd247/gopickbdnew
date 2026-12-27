<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseOrderResource\Pages;
use App\Filament\Support\ProductPicker;
use App\Filament\Support\Ui;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Services\Inventory\PurchaseOrders;
use App\Services\Inventory\StockService;
use App\Services\Serial\Serials;
use App\Support\Modules;
use App\Support\Permissions;
use App\Support\Phone;
use App\Support\Qty;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use Throwable;

/** Purchases → Purchase orders (মডিউল purchase_orders): সাপ্লায়ারকে অর্ডার, পাঠানো, যতটা আসে ততটা Receive */
class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;
    protected static ?string $slug = 'purchase-orders';
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';
    protected static ?string $navigationLabel = 'Purchase orders';
    protected static ?string $modelLabel = 'purchase order';
    protected static ?string $recordTitleAttribute = 'order_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return PurchaseOrders::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return PurchaseOrders::on() && Permissions::can('purchase_orders', 'create');
    }

    public static function canEdit($record): bool
    {
        return PurchaseOrders::on() && Permissions::can('purchase_orders', 'edit') && $record->canChange();
    }

    public static function canDelete($record): bool
    {
        return Permissions::can('purchase_orders', 'delete') && $record->status === PurchaseOrder::DRAFT;
    }

    public static function form(Form $form): Form
    {
        return $form->columns(1)->schema([
            Forms\Components\Section::make('Supplier')->columns(2)->schema([
                Forms\Components\Select::make('supplier_id')->label('Supplier')->relationship('supplier', 'name')->required()->searchable()->preload()
                    ->createOptionForm([Forms\Components\TextInput::make('name')->required()->maxLength(150), Forms\Components\TextInput::make('phone')->tel()->maxLength(20)]),
                Forms\Components\DatePicker::make('expected_on')->label('Needed by')->native(false)->displayFormat('d M Y'),
                Forms\Components\DatePicker::make('order_date')->label('Order date')->native(false)->displayFormat('d M Y')->default(now())->required(),
                Forms\Components\Select::make('warehouse_id')->label('Receive into')->options(fn () => Warehouse::options())
                    ->default(fn () => app(StockService::class)->defaultWarehouse()->id)
                    ->visible(fn () => Modules::enabled('inventory') && count(Warehouse::options()) > 1)->required(),
            ]),
            Forms\Components\Section::make('Products')->schema([
                Forms\Components\Repeater::make('items')->hiddenLabel()->columns(12)->minItems(1)->defaultItems(1)->addActionLabel('Add product')->reorderable(false)->live()
                    ->schema([
                        Forms\Components\Select::make('item')->label('Product')->searchable()->required()->columnSpan(['default' => 12, 'md' => 7])->live()
                            ->getSearchResultsUsing(fn (string $search) => ProductPicker::search($search, false))
                            ->getOptionLabelUsing(fn (?string $value) => ProductPicker::label($value, false))
                            ->afterStateUpdated(fn (?string $state, Set $set) => $set('unit_cost', $state ? Product::whereKey(ProductPicker::parse($state)[0])->value('cost_price') : null)),
                        Forms\Components\TextInput::make('qty')->label('Quantity')->numeric()->step('any')->minValue(0.001)->default(1)->required()->columnSpan(['default' => 6, 'md' => 2])->live(onBlur: true),
                        Forms\Components\TextInput::make('unit_cost')->label('Unit cost')->numeric()->minValue(0)->prefix('৳')->required()->columnSpan(['default' => 6, 'md' => 3])->live(onBlur: true),
                    ]),
                Forms\Components\Placeholder::make('total_preview')->label('Total')
                    ->content(fn (Get $get) => Ui::money(collect($get('items') ?? [])->sum(fn ($i) => (float) ($i['qty'] ?? 0) * (float) ($i['unit_cost'] ?? 0)))),
            ]),
            Forms\Components\Section::make()->schema([
                Forms\Components\Textarea::make('note')->label('Note for the supplier (printed)')->rows(2)->maxLength(2000),
            ]),
        ]);
    }

    /** ফর্মের লাইন → সার্ভিসের items */
    public static function items(?array $rows): array
    {
        return collect($rows)->filter(fn ($r) => ! empty($r['item']))->map(function ($r) {
            [$pid, $vid] = ProductPicker::parse($r['item']);

            return ['product_id' => $pid, 'variant_id' => $vid, 'qty' => (float) $r['qty'], 'unit_cost' => (float) ($r['unit_cost'] ?? 0)];
        })->values()->all();
    }

    public static function table(Table $table): Table
    {
        $can = fn () => Permissions::can('purchase_orders', 'edit');

        return $table->defaultSort('id', 'desc')
            ->recordUrl(fn (PurchaseOrder $po) => static::canEdit($po) ? static::getUrl('edit', ['record' => $po]) : null)
            ->columns([
                Tables\Columns\TextColumn::make('order_no')->label('No.')->weight('bold')->sortable()->description(fn (PurchaseOrder $po) => $po->order_date->format('M j, Y')),
                Tables\Columns\TextColumn::make('supplier.name')->label('Supplier')->description(fn (PurchaseOrder $po) => $po->supplier?->phone),
                Tables\Columns\TextColumn::make('items_list')->label('Products')->wrap()->visibleFrom('lg')
                    ->state(fn (PurchaseOrder $po) => $po->items->take(2)->map(fn ($i) => $i->description.' × '.Qty::fmt($i->qty))->implode(', ').($po->items->count() > 2 ? ' +'.($po->items->count() - 2) : '')),
                Tables\Columns\TextColumn::make('total')->sortable()->weight('bold')->formatStateUsing(fn ($state) => Ui::money((float) $state)),
                Tables\Columns\TextColumn::make('expected_on')->label('Needed by')->date('M j, Y')->sortable()->placeholder('—')
                    ->color(fn (PurchaseOrder $po) => $po->late() ? 'danger' : null)->description(fn (PurchaseOrder $po) => $po->late() ? 'Late' : null),
                Tables\Columns\TextColumn::make('status')->html()->state(fn (PurchaseOrder $po) => new HtmlString(Ui::pill(...PurchaseOrder::STATES[$po->status])->toHtml()
                    .($po->status === PurchaseOrder::PARTIAL ? '<span class="nr-sub-line muted">'.Qty::fmt($po->items->sum('received_qty')).' of '.Qty::fmt($po->items->sum('qty')).' came</span>' : ''))),
            ])
            ->actions([
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print A4')
                    ->url(fn (PurchaseOrder $po) => route('admin.purchase-orders.print', $po->id))->openUrlInNewTab(),
                Tables\Actions\Action::make('receive')->iconButton()->icon('heroicon-o-inbox-arrow-down')->color('success')->tooltip('Receive goods')
                    ->visible(fn (PurchaseOrder $po) => $can() && $po->canReceive())
                    ->modalHeading(fn (PurchaseOrder $po) => 'Receive '.$po->order_no)->modalWidth('4xl')->modalSubmitActionLabel('Receive and add stock')
                    ->modalDescription('Write only what really came. A purchase is made for it: stock goes up and the supplier due is added. This cannot be edited after.')
                    ->fillForm(fn (PurchaseOrder $po) => ['rows' => $po->items->filter(fn ($i) => $i->left() > 0)->map(fn (PurchaseOrderItem $i) => ['id' => $i->id, 'product_id' => $i->product_id,
                        'name' => $i->description, 'left' => $i->left(), 'qty' => $i->left(), 'unit_cost' => $i->unit_cost, 'batches' => (bool) $i->product?->track_batches, 'strip' => \App\Services\Pharmacy\Pharmacy::of([$i->product_id])->first()?->strip_size])->values()->all()])
                    ->form([
                        Forms\Components\Repeater::make('rows')->hiddenLabel()->addable(false)->deletable(false)->reorderable(false)->columns(12)
                            ->itemLabel(fn (array $state) => ($state['name'] ?? '').' — '.Qty::fmt($state['left'] ?? 0).' to come')
                            ->schema([
                                Forms\Components\Hidden::make('id'), Forms\Components\Hidden::make('product_id'), Forms\Components\Hidden::make('name'), Forms\Components\Hidden::make('left'), Forms\Components\Hidden::make('batches'), Forms\Components\Hidden::make('strip'),
                                Forms\Components\TextInput::make('qty')->label('Came now')->numeric()->step('any')->minValue(0)->maxValue(fn (Get $get) => (float) $get('left'))->required()->columnSpan(['default' => 6, 'md' => 3]),
                                Forms\Components\TextInput::make('unit_cost')->label('Unit cost')->numeric()->minValue(0)->prefix('৳')->required()->columnSpan(['default' => 6, 'md' => 3]),
                                Forms\Components\TextInput::make('batch_no')->label('Batch no.')->maxLength(60)->visible(fn (Get $get) => (bool) $get('batches'))->columnSpan(['default' => 6, 'md' => 3]),
                                Forms\Components\DatePicker::make('expiry_date')->label('Expiry')->native(false)->visible(fn (Get $get) => (bool) $get('batches'))->columnSpan(['default' => 6, 'md' => 3]),
                                Forms\Components\TextInput::make('mrp')->label(fn (Get $get) => (int) $get('strip') > 1 ? 'MRP of a strip ('.$get('strip').' pcs)' : 'MRP of one')->numeric()->minValue(0.01)->prefix('৳')->visible(fn (Get $get) => (bool) $get('strip'))->required(fn (Get $get) => (float) $get('qty') > 0)->columnSpan(['default' => 6, 'md' => 3]),
                                Forms\Components\Textarea::make('serials')->label('Serial numbers (one per line)')->rows(3)->visible(fn (Get $get) => Serials::tracked((int) $get('product_id')))->columnSpan(['default' => 12, 'md' => 8]),
                                Forms\Components\Toggle::make('auto_serial')->label('No serial on the box — make numbers for me')->inline(false)->visible(fn (Get $get) => Serials::tracked((int) $get('product_id')))->columnSpan(['default' => 12, 'md' => 4]),
                            ]),
                        Forms\Components\Grid::make(2)->schema([
                            Forms\Components\TextInput::make('other_cost')->label('Other cost (transport, labour)')->numeric()->minValue(0)->prefix('৳'),
                            Forms\Components\TextInput::make('note')->label('Note (supplier invoice no.)')->maxLength(200),
                        ]),
                    ])
                    ->action(fn (PurchaseOrder $po, array $data) => self::run(function () use ($po, $data) {
                        $p = app(PurchaseOrders::class)->receive($po, $data['rows'] ?? [], auth()->user(), (float) ($data['other_cost'] ?? 0), $data['note'] ?? null);

                        return 'Stock updated — purchase '.$p->purchase_no;
                    })),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('send')->label('Send to supplier')->icon('heroicon-o-paper-airplane')
                        ->visible(fn (PurchaseOrder $po) => $can() && $po->canReceive())
                        ->modalHeading(fn (PurchaseOrder $po) => 'Send '.$po->order_no)->modalSubmitActionLabel('Send')
                        ->fillForm(fn (PurchaseOrder $po) => ['sms' => (bool) Phone::normalize((string) $po->supplier?->phone), 'text' => app(PurchaseOrders::class)->smsText($po), 'link' => $po->publicUrl()])
                        ->form([
                            Forms\Components\Toggle::make('sms')->label('Send this SMS now')->live()->helperText('Off: only marks it as sent — print it or share the link yourself.'),
                            Forms\Components\Textarea::make('text')->label('SMS')->rows(3)->disabled()->visible(fn (Get $get) => $get('sms')),
                            Forms\Components\TextInput::make('link')->readOnly()->extraInputAttributes(['onclick' => 'this.select()']),
                        ])
                        ->action(fn (PurchaseOrder $po, array $data) => self::run(function () use ($po, $data) {
                            app(PurchaseOrders::class)->send($po, (bool) $data['sms']);

                            return $data['sms'] ? 'SMS queued' : 'Marked as sent';
                        })),
                    Tables\Actions\Action::make('purchases')->label('Purchases made from this')->icon('heroicon-o-shopping-bag')
                        ->visible(fn (PurchaseOrder $po) => $po->purchases->isNotEmpty())->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(fn (PurchaseOrder $po) => new HtmlString('<ul style="display:grid;gap:8px">'.$po->purchases->map(fn ($p) => '<li><b>'.e($p->purchase_no).'</b> · '.e($p->purchase_date->format('M j, Y')).' · '.e(Ui::money((float) $p->total))
                            .($p->due() > 0 ? ' · due '.e(Ui::money($p->due())) : ' · paid').'</li>')->implode('').'</ul>')),
                    Tables\Actions\Action::make('close')->label(fn (PurchaseOrder $po) => $po->status === PurchaseOrder::PARTIAL ? 'Close (the rest will not come)' : 'Cancel order')->icon('heroicon-o-x-mark')
                        ->visible(fn (PurchaseOrder $po) => $can() && $po->canReceive())->requiresConfirmation()
                        ->action(fn (PurchaseOrder $po) => self::run(function () use ($po) {
                            app(PurchaseOrders::class)->close($po);

                            return 'Saved';
                        })),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
                ])->tooltip('More'),
            ]);
    }

    private static function run(callable $fn): void
    {
        try {
            Notification::make()->title($fn())->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            throw new \Filament\Support\Exceptions\Halt; // ফর্মের লেখা যেন না হারায়
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListPurchaseOrders::route('/'), 'create' => Pages\CreatePurchaseOrder::route('/create'), 'edit' => Pages\EditPurchaseOrder::route('/{record}/edit')];
    }
}
