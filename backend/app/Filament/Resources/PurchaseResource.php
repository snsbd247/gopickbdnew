<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PurchaseResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Services\Inventory\PurchaseService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/** Purchase & Suppliers: সাপ্লায়ার থেকে মাল কেনা — Received করলে স্টক বাড়ে */
class PurchaseResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'purchases';

    protected static ?string $model = Purchase::class;
    protected static ?string $navigationIcon = 'heroicon-o-shopping-bag';
    protected static ?string $navigationLabel = 'Purchases';
    protected static ?string $modelLabel = 'purchase';

    /** লাইনের ওষুধ (মডিউল pharmacy); সাধারণ পণ্যে null */
    private static function med(Get $get): ?\App\Models\Medicine
    {
        return ($id = (int) $get('product_id')) ? \App\Services\Pharmacy\Pharmacy::of([$id])->first() : null;
    }

    /** বক্স/পাতার ঘর বদলালে লাইনের মোট (আসল হিসাব সেভের সময় PurchaseItem-এ) */
    private static function packTotal(Get $get, Set $set): void
    {
        if ($m = self::med($get)) {
            $set('line_total', \App\Services\Pharmacy\Pharmacy::packMath($m->units()[$get('pack.unit')] ?? 1, (array) $get('pack'))['total']);
        }
    }

    /** @return array<int, Forms\Components\Component> */
    private static function packFields(): array
    {
        $num = fn (string $k, string $label) => Forms\Components\TextInput::make('pack.'.$k)->label($label)->numeric()->minValue(0)->live(onBlur: true)
            ->visible(fn (Get $get) => (bool) self::med($get))->afterStateUpdated(fn (Get $get, Set $set) => self::packTotal($get, $set));

        return [
            Forms\Components\Select::make('pack.unit')->label('Bought by')->columnSpan(2)->selectablePlaceholder(false)->live()->visible(fn (Get $get) => (bool) self::med($get))
                ->options(fn (Get $get) => collect(self::med($get)?->units() ?? [])->map(fn ($n, $u) => ucfirst($u).($n > 1 ? ' ('.$n.' pcs)' : ''))->all())->required()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::packTotal($get, $set)),
            $num('qty', 'How many')->required()->minValue(0.01)->columnSpan(2),
            $num('bonus', 'Free')->columnSpan(1),
            $num('price', 'Price')->prefix('৳')->required()->columnSpan(2),
            $num('discount', 'Less %')->maxValue(100)->columnSpan(1),
            $num('mrp', 'MRP')->prefix('৳')->required()->columnSpan(2)->helperText('For the same box, strip or piece'),
            Forms\Components\Placeholder::make('pack_note')->hiddenLabel()->columnSpan(12)->visible(fn (Get $get) => (bool) self::med($get))->content(function (Get $get) {
                $c = \App\Services\Pharmacy\Pharmacy::packMath(self::med($get)?->units()[$get('pack.unit')] ?? 1, (array) $get('pack'));

                return $c['qty'] > 0 ? \App\Support\Qty::fmt($c['qty']).' pieces go into stock · real cost ৳'.number_format($c['cost'], 2).' each'
                    .($c['mrp'] ? ' · MRP ৳'.number_format($c['mrp'], 2).' each · profit '.number_format(max(-999, 100 - $c['cost'] / $c['mrp'] * 100), 1).'%' : '') : 'Write how many boxes, strips or pieces, and the price of one.';
            }),
        ];
    }

    /** Received/Cancelled পারচেজ বদলানো যায় না (URL দিয়েও না) — স্টক আর হিসাব হয়ে গেছে */
    public static function canEdit(Model $record): bool
    {
        return ! in_array($record->status, [Purchase::RECEIVED, Purchase::CANCELLED], true) && parent::canEdit($record);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(3)->schema([
            Forms\Components\Section::make()->columns(3)->columnSpanFull()->schema([
                Forms\Components\Select::make('supplier_id')->relationship('supplier', 'name')->required()->searchable()->preload()
                    ->createOptionForm([
                        Forms\Components\TextInput::make('name')->required()->maxLength(150),
                        Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
                    ]),
                Forms\Components\DatePicker::make('purchase_date')->required()->default(now())->native(false),
                Forms\Components\Select::make('warehouse_id')->label('Receive into')->options(fn () => \App\Models\Warehouse::options())
                    ->default(fn () => app(\App\Services\Inventory\StockService::class)->currentWarehouse()->id)
                    ->visible(fn () => \App\Support\Modules::enabled('inventory') && count(\App\Models\Warehouse::options()) > 1)
                    ->disabled(fn (?Purchase $record) => $record?->status === Purchase::RECEIVED),
                Forms\Components\Select::make('status')->options([Purchase::DRAFT => 'Draft', Purchase::ORDERED => 'Ordered'])
                    ->default(Purchase::ORDERED)->required()
                    ->disabled(fn (?Purchase $record) => in_array($record?->status, [Purchase::RECEIVED, Purchase::CANCELLED], true))
                    ->helperText('Press "Receive" in the list to add the stock'),
            ]),
            Forms\Components\Section::make('Products')->columnSpanFull()->schema([
                Forms\Components\Repeater::make('items')->relationship()->hiddenLabel()->columns(12)->minItems(1)
                    ->addActionLabel('Add product')->live()
                    ->disabled(fn (?Purchase $record) => $record?->status === Purchase::RECEIVED)
                    ->schema([
                        Forms\Components\Select::make('product_id')->label('Product')->columnSpan(3)->searchable()->live()
                            ->getSearchResultsUsing(fn (string $search) => \App\Support\ProductSearch::apply(Product::query(), $search)
                                ->limit(25)->get()->mapWithKeys(fn (Product $p) => [$p->id => $p->name.($p->sku ? ' ('.$p->sku.')' : '')]))
                            ->getOptionLabelUsing(fn ($value) => Product::find($value)?->name)
                            ->afterStateUpdated(function ($state, Set $set) {
                                $p = Product::find($state);
                                $set('description', $p?->getTranslation('name', 'en'));
                                $set('unit_cost', $p?->cost_price);
                                $set('product_variant_id', null);
                                $m = $p ? \App\Services\Pharmacy\Pharmacy::of([$p->id])->first() : null;
                                $set('pack', $m ? ['unit' => array_key_last($m->units()), 'qty' => 1, 'bonus' => null, 'price' => null, 'discount' => null, 'mrp' => null] : null);
                            }),
                        Forms\Components\Select::make('product_variant_id')->label('Variant')->columnSpan(2)
                            ->options(fn (Get $get) => ProductVariant::where('product_id', $get('product_id'))->get()
                                ->mapWithKeys(fn ($v) => [$v->id => collect($v->options)->filter()->implode(' / ')]))
                            ->visible(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('has_variants'))
                            ->required(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('has_variants')),
                        Forms\Components\TextInput::make('description')->label('Name / note')->required()->columnSpan(2)->maxLength(255),
                        Forms\Components\TextInput::make('batch_no')->label('Batch no.')->maxLength(60)->columnSpan(2)->required(fn (Get $get) => (bool) self::med($get))
                            ->visible(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('track_batches')),
                        Forms\Components\DatePicker::make('expiry_date')->label('Expiry')->native(false)->columnSpan(2)->required(fn (Get $get) => (bool) self::med($get))
                            ->visible(fn (Get $get) => (bool) Product::whereKey($get('product_id'))->value('track_batches')),
                        ...self::packFields(),
                        Forms\Components\TextInput::make('qty')->hidden(fn (Get $get) => (bool) self::med($get))->numeric()->step('any')->required()->minValue(0.001)->default(1)->columnSpan(1)->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('line_total', round((float) $get('qty') * (float) $get('unit_cost'), 2))),
                        Forms\Components\TextInput::make('unit_cost')->hidden(fn (Get $get) => (bool) self::med($get))->label('Unit cost')->numeric()->required()->minValue(0)->prefix('৳')->columnSpan(2)->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => $set('line_total', round((float) $get('qty') * (float) $get('unit_cost'), 2))),
                        Forms\Components\TextInput::make('line_total')->label('Total')->numeric()->prefix('৳')->columnSpan(2)->readOnly()
                            ->dehydrateStateUsing(fn (Get $get) => round((float) $get('qty') * (float) $get('unit_cost'), 2)),
                        // সিরিয়াল নম্বর (মডিউল serials): স্ক্যানারে একটার পর একটা, বা Excel থেকে পেস্ট
                        Forms\Components\Textarea::make('serials')->label('Serial numbers (one per line)')->rows(3)->columnSpan(9)
                            ->visible(fn (Get $get) => \App\Services\Serial\Serials::tracked((int) $get('product_id')))
                            ->placeholder("Scan each box with the barcode scanner, or paste from Excel")
                            ->helperText(fn (Get $get) => count(\App\Services\Serial\Serials::parse($get('serials'))).' of '.(int) $get('qty').' entered. Checked again when you press Receive.')
                            ->live(debounce: 600),
                        Forms\Components\Toggle::make('auto_serial')->label('No serial on the box — make numbers for me')->columnSpan(3)->inline(false)
                            ->visible(fn (Get $get) => \App\Services\Serial\Serials::tracked((int) $get('product_id')))
                            ->helperText('Numbers are made when you Receive; print stickers after.'),
                    ]),
            ]),
            Forms\Components\Section::make()->columns(3)->columnSpanFull()->schema([
                Forms\Components\TextInput::make('other_cost')->label('Other cost (transport, labour)')->numeric()->minValue(0)->default(0)->prefix('৳'),
                Forms\Components\TextInput::make('discount')->label('Discount on the whole bill')->numeric()->minValue(0)->default(0)->prefix('৳')->live(onBlur: true)->dehydrateStateUsing(fn ($state) => (float) $state)
                    ->helperText('Shared over all products, so the real cost goes down.'),
                // VAT Mushak (মডিউল vat_mushak): Mushak 6.1 কেনার রেজিস্টারের জন্য
                Forms\Components\TextInput::make('supplier_invoice')->label('Supplier invoice / Mushak 6.3 no.')->maxLength(50)
                    ->visible(fn () => \App\Services\Vat\Mushak::on()),
                Forms\Components\TextInput::make('vat_amount')->label('VAT in this bill (input VAT)')->numeric()->minValue(0)->default(0)->prefix('৳')
                    ->visible(fn () => \App\Services\Vat\Mushak::on())->helperText('Already inside the prices above — does not change the total.'),
                Forms\Components\TextInput::make('paid')->label('Paid to supplier now')->numeric()->minValue(0)->default(0)->prefix('৳')
                    ->visibleOn('create')->helperText('Later payments: ⋮ → Add payment (recorded in the books).'),
                Forms\Components\Select::make('paid_from')->label('Paid from')->options(fn () => \App\Models\Account::cashBankOptions())
                    ->visibleOn('create')->dehydrated(false)->default(fn () => array_key_first(\App\Models\Account::cashBankOptions())),
                Forms\Components\Placeholder::make('total_preview')->label('Total')
                    ->content(fn (Get $get) => '৳'.number_format(collect($get('items') ?? [])->sum(fn ($i) => ! empty($i['pack']) ? (float) ($i['line_total'] ?? 0) : (float) ($i['qty'] ?? 0) * (float) ($i['unit_cost'] ?? 0)) + (float) $get('other_cost') - (float) $get('discount'))),
                Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $tone = [Purchase::RECEIVED => 'green', Purchase::ORDERED => 'blue', Purchase::CANCELLED => 'red', Purchase::DRAFT => 'gray'];

        return $table
            ->defaultSort('purchase_date', 'desc')
            ->modifyQueryUsing(fn ($query) => \App\Services\Inventory\PurchaseReturnService::addReturnableQty($query->with('supplier:id,name,phone')->withCount('items'))
                ->when(\App\Services\Serial\Serials::on(), fn ($q) => $q->selectRaw('exists(select 1 from product_serials ps where ps.purchase_id = purchases.id) as has_serials')))
            ->columns([
                Tables\Columns\TextColumn::make('purchase_no')->label('PO No')->sortable()->extraAttributes(['class' => 'nr-col-id']),
                Tables\Columns\TextColumn::make('supplier_id')->label('Supplier')->html()
                    ->formatStateUsing(fn ($state, Purchase $r) => Ui::two($r->supplier?->name, $r->supplier?->phone)),
                Tables\Columns\TextColumn::make('purchase_date')->label('Date')->date('M j, Y')->sortable(),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->alignCenter()
                    ->formatStateUsing(fn ($state) => $state.' '.((int) $state === 1 ? 'Item' : 'Items')),
                Tables\Columns\TextColumn::make('total')->label('Total')->sortable()->formatStateUsing(fn ($state) => Ui::money($state))->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('paid')->label('Paid')->formatStateUsing(fn ($state) => Ui::money($state)),
                Tables\Columns\TextColumn::make('due')->label('Due')->html()
                    ->state(fn (Purchase $r) => $r->due() > 0 ? new \Illuminate\Support\HtmlString('<b class="nr-due">'.e(Ui::money($r->due())).'</b>') : Ui::pill('Paid', 'green')),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(Purchase::STATUSES[$state] ?? $state, $tone[$state] ?? 'gray')),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View')
                    ->modalHeading(fn (Purchase $r) => 'Purchase '.$r->purchase_no)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Purchase $r) => view('filament.partials.purchase', ['p' => $r->load('items', 'supplier')])),
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit')
                    ->disabled(fn (Purchase $record) => in_array($record->status, [Purchase::RECEIVED, Purchase::CANCELLED], true)),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print purchase order')
                    ->url(fn (Purchase $r) => route('admin.print', ['type' => 'purchase', 'id' => $r->id]))->openUrlInNewTab(),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('receive')->label('Receive (add stock)')->icon('heroicon-o-inbox-arrow-down')->color('success')
                        ->visible(fn (Purchase $record) => in_array($record->status, [Purchase::DRAFT, Purchase::ORDERED], true))
                        ->requiresConfirmation()->modalDescription('Product stock goes up and the cost price is updated. It cannot be edited after this.')
                        ->action(function (Purchase $record) {
                            try {
                                app(PurchaseService::class)->receive($record, auth()->user());
                                $n = \App\Models\ProductSerial::withoutGlobalScope('branch')->where('purchase_id', $record->id)->count();
                                Notification::make()->title('Stock updated')->body($n ? $n.' serial numbers saved.' : null)->success()
                                    ->actions($n ? [\Filament\Notifications\Actions\Action::make('stickers')->label('Print serial stickers')
                                        ->url(route('admin.serials.print', ['purchase' => $record->id]), shouldOpenInNewTab: true)] : [])->send();
                            } catch (Throwable $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    Tables\Actions\Action::make('serialStickers')->label('Print serial stickers')->icon('heroicon-o-qr-code')
                        ->visible(fn (Purchase $record) => \App\Services\Serial\Serials::on() && $record->status === Purchase::RECEIVED
                            && ($record->getAttribute('has_serials') ?? \App\Models\ProductSerial::withoutGlobalScope('branch')->where('purchase_id', $record->id)->exists()))
                        ->url(fn (Purchase $record) => route('admin.serials.print', ['purchase' => $record->id]))->openUrlInNewTab(),
                    Tables\Actions\Action::make('pay')->label('Add payment')->icon('heroicon-o-banknotes')
                        ->visible(fn (Purchase $record) => $record->status !== Purchase::CANCELLED && $record->due() > 0)
                        ->form(fn (Purchase $record) => [
                            Forms\Components\TextInput::make('amount')->label('Amount paid now')->numeric()->required()
                                ->minValue(1)->maxValue($record->due())->default($record->due())->prefix('৳'),
                            Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => \App\Models\Account::cashBankOptions())
                                ->default(fn () => array_key_first(\App\Models\Account::cashBankOptions()))->required(),
                            Forms\Components\DatePicker::make('paid_on')->label('Date')->default(now())->required()->native(false),
                            Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                        ])
                        ->action(function (Purchase $record, array $data) {
                            try {
                                app(PurchaseService::class)->pay($record, (float) $data['amount'], (int) $data['account_id'], $data['reference'] ?? null, auth()->user(), $data['paid_on'] ?? null);
                                Notification::make()->title('Payment added')->success()->send();
                            } catch (Throwable $e) {
                                Notification::make()->title($e->getMessage())->danger()->send();
                            }
                        }),
                    // সাপ্লায়ারকে মাল ফেরত (v1.36.0)
                    \App\Filament\Support\PurchaseReturnAction::make(Tables\Actions\Action::class),
                    Tables\Actions\Action::make('supplierProfile')->label('Supplier profile')->icon('heroicon-o-building-office-2')
                        ->visible(fn (Purchase $record) => (bool) $record->supplier_id)
                        ->url(fn (Purchase $record) => SupplierResource::getUrl('view', ['record' => $record->supplier_id])),
                    Tables\Actions\Action::make('cancel')->label('Cancel purchase')->icon('heroicon-o-x-mark')
                        ->authorize(fn () => Permissions::can('purchases', 'edit'))
                        ->visible(fn (Purchase $record) => in_array($record->status, [Purchase::DRAFT, Purchase::ORDERED], true))
                        ->requiresConfirmation()->action(function (Purchase $record) {
                            try {
                                app(PurchaseService::class)->cancel($record);
                                Notification::make()->title('Purchase cancelled')->success()->send();
                            } catch (Throwable $e) {
                                Notification::make()->title('Cannot cancel')->body($e->getMessage())->danger()->send();
                            }
                        }),
                    Tables\Actions\DeleteAction::make()->label('Delete')
                        ->visible(fn (Purchase $record) => in_array($record->status, [Purchase::DRAFT, Purchase::CANCELLED], true))
                        ->before(function (Tables\Actions\DeleteAction $action, Purchase $record) {
                            try {
                                PurchaseService::assertNoPayments($record);
                            } catch (Throwable $e) {
                                Notification::make()->title('Cannot delete')->body($e->getMessage())->danger()->send();
                                $action->cancel();
                            }
                        }),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->tooltip('More'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchases::route('/'),
            'create' => Pages\CreatePurchase::route('/create'),
            'edit' => Pages\EditPurchase::route('/{record}/edit'),
        ];
    }
}
