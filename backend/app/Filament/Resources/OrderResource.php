<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderResource\Pages;
use App\Filament\Support\ChangeStatusAction;
use App\Filament\Support\CourierActions;
use App\Models\FraudCheck;
use App\Filament\Support\LogCallAction;
use App\Models\OrderCall;
use App\Filament\Support\OrderBadges;
use App\Models\Order;
use App\Support\BdLocations;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Database\Eloquent\Collection;

/**
 * সব সোর্সের অর্ডার এক লিস্টে, সোর্স ব্যাজসহ। সব অ্যাডমিন রোল (order staff-ও) দেখতে পারে।
 * ম্যানুয়াল অর্ডার তৈরি (WhatsApp/FB/ফোন) আসবে ফেজ ৪-এ।
 */
class OrderResource extends Resource
{
    protected static ?string $model = Order::class;
    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?int $navigationSort = 1;
    protected static ?string $recordTitleAttribute = 'order_no';

    /** কাস্টমার/ঠিকানা/চার্জ এডিট করা যায় যতক্ষণ কুরিয়ারে যায়নি */
    public const EDITABLE_STATUSES = [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED];


    public static function getNavigationBadge(): ?string
    {
        $n = Order::where('status', Order::PENDING)->count();

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['order_no', 'phone', 'name'];
    }

    /** তালিকার বাইরের পুরনো মান হারিয়ে না যায় */
    private static function keep(?string $value): array
    {
        return filled($value) ? [$value => $value] : [];
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Customer & delivery')->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('phone')->required()->tel()->regex('/^01[3-9]\d{8}$/'),
                Forms\Components\TextInput::make('email')->email(),
                Forms\Components\Select::make('delivery_zone_id')->label('Delivery area')
                    ->disabled(fn (?Order $record) => $record && ! in_array($record->status, self::EDITABLE_STATUSES, true))
                    ->relationship('deliveryZone', 'area_type')
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\DeliveryZone $record) => $record->name.' (৳'.number_format((float) $record->charge).')'),
                Forms\Components\Textarea::make('address')->required()->rows(2)->columnSpanFull(),
                Forms\Components\Grid::make(3)->columnSpanFull()->schema([
                    // v1.17.0: তালিকা থেকে বাছাই (৬৪ জেলা + উপজেলা/থানা); পুরনো লেখা মান তালিকায় না থাকলেও দেখায়
                    Forms\Components\Select::make('district')->searchable()->live()
                        ->options(fn (?Order $record) => BdLocations::districts() + self::keep($record?->district))
                        ->afterStateUpdated(fn (Forms\Set $set) => $set('upazila', null)),
                    Forms\Components\Select::make('upazila')->label('Upazila / Thana')->searchable()
                        ->options(fn (Forms\Get $get, ?Order $record) => BdLocations::upazilas($get('district'))
                            + ($get('district') === $record?->district ? self::keep($record?->upazila) : [])),
                    Forms\Components\TextInput::make('area')->maxLength(120)->placeholder('e.g. Mirpur-11, Road 5'),
                ]),
            ]),
            // v1.30.2 (মালিক: "ইডিট অর্ডার করলেই সব কিছু ইডিট করা যাবে"): পণ্য, পরিমাণ, দাম — কুরিয়ারে যাওয়ার আগে পর্যন্ত
            Forms\Components\Section::make('Products')
                ->description(fn (?Order $record) => $record && ! \App\Services\Order\OrderItemsEditor::canEdit($record)
                    ? 'অর্ডার এখন "'.(Order::STATUSES[$record->status] ?? $record->status).'" — কুরিয়ারে যাওয়ার পর পণ্য বদলানো যায় না।'
                    : 'পরিমাণ/দাম বদলান, পণ্য যোগ বা বাদ দিন। সেভ করলে স্টক, মোট টাকা আর COD নিজে থেকে ঠিক হবে।')
                ->disabled(fn (?Order $record) => $record && (! \App\Services\Order\OrderItemsEditor::canEdit($record) || ! \App\Services\Order\OrderItemsEditor::linesEditable($record)))
                ->schema([
                    Forms\Components\Repeater::make('lines')->hiddenLabel()->minItems(1)->required()->columns(6)->addActionLabel('Add product')
                        ->schema([
                            Forms\Components\Select::make('item')->label('Product')->required()->searchable()->columnSpan(3)
                                ->getSearchResultsUsing(fn (string $search) => \App\Filament\Support\ProductPicker::search($search))
                                ->getOptionLabelUsing(fn ($value) => \App\Filament\Support\ProductPicker::label((string) $value)),
                            Forms\Components\TextInput::make('qty')->label('Qty')->numeric()->minValue(0.001)->default(1)->required()->columnSpan(1),
                            Forms\Components\TextInput::make('unit_price')->label('Price each (৳)')->numeric()->minValue(0)->columnSpan(2)
                                ->placeholder('Product price'),
                        ]),
                ]),
            Forms\Components\Section::make('Charges')->columns(3)
                ->description(fn (?Order $record) => $record && ! in_array($record->status, self::EDITABLE_STATUSES, true)
                    ? 'অর্ডার এখন "'.(Order::STATUSES[$record->status] ?? $record->status).'" — কুরিয়ারের COD-এর সাথে মিল রাখতে টাকার অংশ বদলানো যায় না।'
                    : 'মোট টাকা নিজে থেকে আবার হিসাব হবে: subtotal (পণ্য থেকে) − discount + delivery')
                ->disabled(fn (?Order $record) => $record && ! in_array($record->status, self::EDITABLE_STATUSES, true))
                ->schema([
                    Forms\Components\TextInput::make('delivery_charge')->numeric()->minValue(0)->prefix('৳')->required(),
                    Forms\Components\TextInput::make('discount')->numeric()->minValue(0)->prefix('৳')->required(),
                    Forms\Components\Placeholder::make('subtotal_view')->label('Subtotal')
                        ->content(fn (?Order $record) => '৳'.number_format((float) $record?->subtotal, 2)),
                ]),
            Forms\Components\Section::make('Notes')->columns(2)->schema([
                Forms\Components\Textarea::make('customer_note')->rows(2),
                Forms\Components\Textarea::make('admin_note')->rows(2)->helperText('শুধু স্টাফ দেখবে'),
            ]),
        ]);
    }

    /** তালিকার কোয়েরিতে যা লাগে (eager load) */
    public static function baseQuery(Builder $query): Builder
    {
        $query->withCount('items')->with(['landingPage:id,slug', 'latestShipment']);
        \App\Support\DuplicateOrders::withNumbers($query);

        if (\App\Support\Modules::enabled(\App\Services\AutoCall\AutoCallService::MODULE)) {
            $query->with('latestAutoCall');
        }

        return static::showProducts() ? $query->with('items:id,order_id,product_name,variant_label,qty,unit') : $query;
    }

    /** Settings → General → Orders list: তালিকায় পণ্যের নাম + পরিমাণ (দোকান নিজে চালু/বন্ধ করে, ডিফল্ট বন্ধ) */
    public const LIST_PRODUCTS = 'general.order_list_products';

    public static function showProducts(): bool
    {
        return app(\App\Services\Settings\SettingsRepository::class)->get(self::LIST_PRODUCTS) === '1';
    }

    /** প্রথম পণ্য + পরিমাণ; বেশি পণ্য থাকলে "+N more · M pcs" (বাকিগুলো চোখ আইকনের পপ-আপে) */
    public static function productsHtml(Order $r): HtmlString
    {
        $items = $r->items;
        $first = $items->first();
        if (! $first) {
            return new HtmlString('<span class="nr-dash-empty">—</span>');
        }
        $qty = fn ($it) => \App\Support\Qty::label($it->qty, $it->unit);
        $many = (float) $first->qty > 1 ? ' many' : '';
        $html = '<div class="nr-ol-prod"><div class="row"><span class="nm nr-bn" title="'.e($first->product_name).'">'.e($first->product_name).'</span>'
            .'<span class="q'.$many.'">×'.e($qty($first)).'</span></div>';
        if ($first->variant_label) {
            $html .= '<span class="sub nr-bn">'.e($first->variant_label).'</span>';
        }
        if ($items->count() > 1) {
            $pcs = $items->every(fn ($it) => in_array($it->unit, [null, '', 'pcs'], true)) ? ' · '.e(\App\Support\Qty::of($items->sum('qty'))).' pcs total' : '';
            $html .= '<span class="more">+'.($items->count() - 1).' more'.$pcs.'</span>';
        }

        return new HtmlString($html.'</div>');
    }

    /** UI.md §৩.গ — স্যাম্পলের পিল/লোগো (HTML, e() দিয়ে নিরাপদ) */
    public static function sourcePill(string $source): HtmlString
    {
        $label = match ($source) { Order::SOURCE_LANDING => 'Landing Page', Order::SOURCE_PHONE => 'Phone', default => Order::SOURCES[$source] ?? $source };

        return new HtmlString('<span class="nr-pill src-'.e($source).'">'.e($label).'</span>');
    }

    public static function statusPill(Order $r): HtmlString
    {
        return new HtmlString('<span class="nr-pill st-'.e($r->status).'">'.e(Order::STATUSES[$r->status] ?? $r->status).'</span>');
    }

    /** অটো কলের ছোট লেখা স্ট্যাটাসের নিচে (মডিউল চালু থাকলে) */
    public static function autoCallLine(Order $r): string
    {
        if (! $r->relationLoaded('latestAutoCall') || ! $r->latestAutoCall) {
            return '';
        }
        [$label, $tone] = $r->latestAutoCall->badge();

        return '<span class="nr-ac nr-ac-line t-'.e($tone).'" title="Auto call">'.e($label).'</span>';
    }

    public static function paymentHtml(Order $r): HtmlString
    {
        if ($r->payment_method === 'pos') {
            return new HtmlString('<span class="nr-pill nr-pill-cod">'.($r->payment_status === 'paid' ? 'POS' : 'POS · Due').'</span>');
        }
        if (in_array($r->payment_method, \App\Services\Payment\OnlinePayments::GATEWAYS, true)) {
            return new HtmlString('<span class="nr-pill nr-pill-cod">'.e(\App\Services\Payment\OnlinePayments::label($r->payment_method)).($r->payment_status === 'paid' ? ' · Paid' : '').'</span>');
        }
        if ($r->payment_method === 'bkash') {
            return new HtmlString('<span class="nr-bkash">bKash<svg viewBox="0 0 12 12" width="11" height="11" aria-hidden="true"><path d="M1 1 L11 4 L6 6 L8 11 Z" fill="#E2136E"/></svg></span>');
        }

        return new HtmlString('<span class="nr-pill nr-pill-cod">COD</span>');
    }

    public static function courierHtml(Order $r): HtmlString
    {
        $s = $r->latestShipment;
        if (! $s) {
            return new HtmlString('<span class="nr-dash-empty">—</span>');
        }
        $name = match ($s->courier) {
            'manual' => preg_replace('/\s*\(demo\)/i', '', $s->courier_name ?: 'Courier'),
            \App\Models\Shipment::RIDER => $s->courierLabel(),
            default => ucfirst($s->courier),
        };
        $bg = str_contains(strtolower($name), 'steadfast') ? '#1F6FEB' : '#1C1A1F';

        return new HtmlString('<span class="nr-courier"><i style="background:'.$bg.'">'.e(strtoupper(substr($name, 0, 1))).'</i>'.e($name).'</span>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => static::baseQuery($query))
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                Tables\Columns\TextColumn::make('order_no')->label('Order ID')->searchable()->sortable()->html()
                    // Pre-order (মডিউল preorder): স্টক ছাড়া নেয়া অর্ডার
                    ->formatStateUsing(fn ($state, Order $r) => new HtmlString('#'.e($state).($r->is_preorder ? '<span class="nr-pre" title="Ordered before stock arrived">Pre-order</span>' : '').($r->is_wholesale ? '<span class="nr-pre nr-dealer" title="Dealer prices">Dealer</span>' : '')))
                    ->extraAttributes(['class' => 'nr-col-id']),
                Tables\Columns\TextColumn::make('name')->label('Customer')->searchable(['name', 'phone'])
                    ->description(fn (Order $r) => new HtmlString(e($r->phone).\App\Support\DuplicateOrders::badge($r->dup_nos ?? null)))->extraAttributes(['class' => 'nr-col-cust']),
                Tables\Columns\TextColumn::make('source')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => static::sourcePill((string) $state)),
                \App\Filament\Support\BranchField::column()->alignCenter(),
                Tables\Columns\TextColumn::make('products')->label('Products')->html()->visible(fn () => static::showProducts())
                    ->state(fn (Order $r) => static::productsHtml($r)),
                Tables\Columns\TextColumn::make('items_count')->label('Items')->visibleFrom('2xl')->visible(fn () => ! static::showProducts())
                    ->formatStateUsing(fn ($state) => $state.' '.((int) $state === 1 ? 'Item' : 'Items')),
                Tables\Columns\TextColumn::make('total')->label('Amount')->sortable()
                    ->formatStateUsing(fn ($state) => '৳ '.\App\Services\Report\DashboardData::bdt((float) $state))->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('payment_method')->label('Payment')->html()->alignCenter()
                    ->state(fn (Order $r) => static::paymentHtml($r)),
                Tables\Columns\TextColumn::make('courier')->label('Courier')->html()
                    ->state(fn (Order $r) => static::courierHtml($r)),
                Tables\Columns\TextColumn::make('status')->label('Order Status')->html()->alignCenter()
                    ->state(fn (Order $r) => new HtmlString(static::statusPill($r).static::autoCallLine($r))),
                Tables\Columns\TextColumn::make('created_at')->label('Date & Time')->sortable()->html()
                    ->formatStateUsing(fn ($state, Order $r) => new HtmlString(e($r->created_at->format('M j, Y')).'<span class="nr-sub-line">'.e($r->created_at->format('h:i A')).'</span>')),
            ])
            ->recordUrl(fn (Order $r) => static::canView($r) ? static::getUrl('view', ['record' => $r]) : null)
            ->actions([
                // চোখ আইকন → পপ-আপ; পুরো পাতা খোলে সারিতে ক্লিক বা পাশের "Order details" আইকন থেকে (মালিক 2026-12-15)
                Tables\Actions\Action::make('quickView')->label('Quick view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Quick view')
                    ->visible(fn (Order $r) => static::canView($r))
                    ->modalHeading(fn (Order $r) => 'Order #'.$r->order_no)
                    ->modalWidth('4xl')
                    ->modalContent(fn (Order $r) => view('filament.partials.order-quick-view', [
                        'o' => $r->loadMissing(['items.product.mainImage', 'latestShipment', 'deliveryZone']),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->extraModalFooterActions(fn (Order $r) => [
                        Tables\Actions\Action::make('fullDetails')->label('Full details')->icon('heroicon-o-document-text')
                            ->url(static::getUrl('view', ['record' => $r])),
                    ]),
                Tables\Actions\Action::make('details')->label('Order details')->iconButton()->icon('heroicon-o-document-text')->color('gray')->tooltip('Order details')
                    ->visible(fn (Order $r) => static::canView($r))
                    ->url(fn (Order $r) => static::getUrl('view', ['record' => $r])),
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\Action::make('invoice')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print invoice')
                    ->url(fn (Order $r) => route('admin.invoices', ['ids' => $r->id]))->openUrlInNewTab(),
                Tables\Actions\ActionGroup::make([
                    // POS বিক্রি: থার্মাল রসিদও (A4 ইনভয়েস উপরের প্রিন্ট বাটনে) — মালিক 2026-12-04
                    Tables\Actions\Action::make('posReceipt')->label('Print POS receipt')->icon('heroicon-o-receipt-percent')
                        ->visible(fn (Order $r) => $r->source === Order::SOURCE_POS && \App\Services\Pos\PosService::on())
                        ->url(fn (Order $r) => route('admin.pos.receipt', $r))->openUrlInNewTab(),
                    Tables\Actions\Action::make('packingSlip')->label('Print packing slip')->icon('heroicon-o-cube')
                        ->url(fn (Order $r) => route('admin.invoices', ['ids' => $r->id, 'slip' => 1]))->openUrlInNewTab(),
                    LogCallAction::table(),
                    CourierActions::sendTable(),
                    ChangeStatusAction::table(),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->tooltip('More'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                ChangeStatusAction::bulk(),
                Tables\Actions\BulkAction::make('exportCsv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn () => \App\Support\Permissions::can('orders', 'export'))
                    ->action(fn (\Illuminate\Database\Eloquent\Collection $records) => app(\App\Services\Report\OrderCsvExporter::class)
                        ->download(Order::query()->whereKey($records->modelKeys()), 'orders-selected-'.now()->format('Ymd-His').'.csv')),
                CourierActions::bulk('pathao', 'Send to Pathao'),
                CourierActions::bulk('steadfast', 'Send to Steadfast'),
                CourierActions::bulk('redx', 'Send to RedX'),
                CourierActions::bulk('paperfly', 'Send to Paperfly'),
                CourierActions::bulk('ecourier', 'Send to eCourier'),
                CourierActions::bulkRider(),
                Tables\Actions\BulkAction::make('assignMe')->label('Assign to me')->icon('heroicon-o-user')
                    ->action(fn (Collection $records) => Order::whereIn('id', $records->pluck('id'))->update(['assigned_to' => auth()->id()]))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('printInvoices')->label('Print invoices')->icon('heroicon-o-printer')
                    ->action(fn (Collection $records, $livewire) => $livewire->js(
                        'window.open('.json_encode(route('admin.invoices', ['ids' => $records->pluck('id')->implode(',')])).', "_blank")'
                    ))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Grid::make(3)->schema([
                Infolists\Components\Section::make('Order')->columnSpan(1)->schema([
                    Infolists\Components\TextEntry::make('order_no')->weight('bold')->copyable(),
                    Infolists\Components\TextEntry::make('status')->badge()
                        ->formatStateUsing(fn ($state) => OrderBadges::statusLabel($state))
                        ->color(fn ($state) => OrderBadges::statusColor($state)),
                    Infolists\Components\TextEntry::make('source')->badge()
                        ->formatStateUsing(fn ($state) => OrderBadges::sourceLabel($state))
                        ->color(fn ($state) => OrderBadges::sourceColor($state)),
                    Infolists\Components\TextEntry::make('landingPage.slug')->label('Landing page')
                        ->prefix('/lp/')->visible(fn (Order $r) => $r->landing_page_id !== null)
                        ->url(fn (Order $r) => $r->landingPage ? url('/lp/'.$r->landingPage->slug) : null, true),
                    Infolists\Components\TextEntry::make('payment_method')->formatStateUsing(fn ($state) => strtoupper($state))
                        ->suffix(fn (Order $r) => ' · '.$r->payment_status),
                    Infolists\Components\TextEntry::make('created_at')->dateTime('d M Y, h:i A'),
                    Infolists\Components\IconEntry::make('is_duplicate_suspect')->label('Duplicate suspect')->boolean(),
                    Infolists\Components\TextEntry::make('creator.name')->label('Entered by')->placeholder('Customer (online)'),
                ]),
                Infolists\Components\Section::make('Customer')->columnSpan(1)->schema([
                    Infolists\Components\TextEntry::make('name'),
                    Infolists\Components\TextEntry::make('phone')->copyable()
                        ->url(fn (Order $r) => 'tel:'.$r->phone),
                    Infolists\Components\TextEntry::make('email')->placeholder('—'),
                    Infolists\Components\TextEntry::make('address'),
                    Infolists\Components\TextEntry::make('deliveryZone.name')->label('Delivery area'),
                    Infolists\Components\TextEntry::make('customer.total_orders')->label('Customer total orders'),
                ]),
                Infolists\Components\Section::make('Payment')->columnSpan(1)->schema([
                    Infolists\Components\TextEntry::make('subtotal')->money('BDT'),
                    Infolists\Components\TextEntry::make('discount')->money('BDT')
                        ->suffix(fn (Order $r) => $r->coupon_code ? " ({$r->coupon_code})" : ''),
                    Infolists\Components\TextEntry::make('delivery_charge')->money('BDT'),
                    Infolists\Components\TextEntry::make('total')->money('BDT')->weight('bold')->size('lg'),
                    Infolists\Components\TextEntry::make('advance_paid')->money('BDT'),
                    Infolists\Components\TextEntry::make('cod_amount')->label('COD amount')->money('BDT')->weight('bold'),
                ]),
            ]),
            Infolists\Components\Section::make('Courier')->collapsible()
                ->visible(fn (Order $r) => $r->shipments()->exists())
                ->schema([
                    Infolists\Components\RepeatableEntry::make('shipments')->hiddenLabel()->columns(5)->schema([
                        Infolists\Components\TextEntry::make('courier')->formatStateUsing(fn ($state, $record) => $record->courierLabel()),
                        Infolists\Components\TextEntry::make('tracking_code')->label('Tracking')->copyable()
                            ->url(fn ($record) => $record->tracking_url, true)->placeholder('—'),
                        Infolists\Components\TextEntry::make('courier_status')->label('Courier status')->badge(),
                        Infolists\Components\TextEntry::make('cod_amount')->label('COD')->money('BDT')
                            ->suffix(fn ($record) => $record->cod_settled ? ' ✓ received' : ''),
                        Infolists\Components\TextEntry::make('sent_at')->dateTime('d M, h:i A'),
                    ]),
                ]),
            Infolists\Components\Section::make('Fraud check')->collapsible()
                ->visible(fn (Order $r) => $r->fraud_check_id !== null)
                ->columns(4)->schema([
                    Infolists\Components\TextEntry::make('risk_level')->label('Risk')->badge()
                        ->formatStateUsing(fn ($state, Order $r) => CourierActions::riskLabel($r))
                        ->color(fn ($state) => CourierActions::riskColor($state)),
                    Infolists\Components\TextEntry::make('fraudCheck.delivered')->label('Delivered'),
                    Infolists\Components\TextEntry::make('fraudCheck.returned')->label('Returned'),
                    Infolists\Components\TextEntry::make('fraudCheck.updated_at')->label('Checked')->since(),
                    Infolists\Components\TextEntry::make('fraud_breakdown')->label('By source')->columnSpanFull()
                        ->state(fn (Order $r) => collect($r->fraudCheck?->breakdown ?? [])
                            ->map(fn ($v, $k) => ucfirst($k).': '.(! empty($v['estimated']) ? '~' : '').$v['delivered'].' delivered / '.$v['returned'].' returned (total '.$v['total'].')'
                                .(! empty($v['reports']) ? ', '.$v['reports'].' fraud report(s)' : ''))->implode(' · ')),
                ]),
            Infolists\Components\Section::make('Online payments')->collapsible()
                ->visible(fn (Order $r) => $r->payments()->exists() || $r->requires_advance || in_array($r->payment_method, \App\Services\Payment\OnlinePayments::PREPAID, true))
                ->description(fn (Order $r) => $r->requires_advance && (float) $r->advance_paid < (float) $r->delivery_charge
                    ? '⚠ Delivery charge advance (bKash) is still due' : null)
                ->schema([
                    Infolists\Components\RepeatableEntry::make('payments')->hiddenLabel()->columns(6)->schema([
                        Infolists\Components\TextEntry::make('created_at')->label('When')->dateTime('d M, h:i A'),
                        Infolists\Components\TextEntry::make('method')->label('Via')->formatStateUsing(fn ($state) => \App\Services\Payment\OnlinePayments::label($state)),
                        Infolists\Components\TextEntry::make('purpose'),
                        Infolists\Components\TextEntry::make('amount')->money('BDT'),
                        Infolists\Components\TextEntry::make('status')->badge()->color(fn ($state) => match ($state) {
                            'completed' => 'success', 'refunded' => 'warning', 'initiated' => 'gray', default => 'danger',
                        }),
                        Infolists\Components\TextEntry::make('trx_id')->label('TrxID')->copyable()->placeholder('—'),
                    ]),
                ]),
            Infolists\Components\Section::make('Items')->schema([
                Infolists\Components\RepeatableEntry::make('items')->hiddenLabel()->columns(5)->schema([
                    Infolists\Components\TextEntry::make('product_name')->label('Product')->columnSpan(2),
                    Infolists\Components\TextEntry::make('variant_label')->label('Variant')->placeholder('—'),
                    Infolists\Components\TextEntry::make('qty')->formatStateUsing(fn ($state, $record) => $state.' × ৳'.number_format((float) $record->unit_price)),
                    Infolists\Components\TextEntry::make('line_total')->money('BDT'),
                ]),
            ]),
            Infolists\Components\Section::make('Notes')->columns(2)->collapsible()->schema([
                Infolists\Components\TextEntry::make('customer_note')->placeholder('—'),
                Infolists\Components\TextEntry::make('admin_note')->placeholder('—'),
            ]),
            Infolists\Components\Section::make('Call log')->collapsible()
                ->visible(fn (Order $r) => $r->calls()->exists())
                ->schema([
                    Infolists\Components\RepeatableEntry::make('calls')->hiddenLabel()->columns(4)->schema([
                        Infolists\Components\TextEntry::make('created_at')->label('When')->dateTime('d M, h:i A'),
                        Infolists\Components\TextEntry::make('result')->badge()->formatStateUsing(fn ($state) => OrderCall::RESULTS[$state] ?? $state),
                        Infolists\Components\TextEntry::make('staff.name')->label('By'),
                        Infolists\Components\TextEntry::make('note')->placeholder('—')
                            ->suffix(fn ($record) => $record->callback_at ? ' · call back '.$record->callback_at->format('d M h:i A') : ''),
                    ]),
                ]),
            Infolists\Components\Section::make('Status history')->collapsible()->schema([
                Infolists\Components\RepeatableEntry::make('histories')->hiddenLabel()->columns(4)->schema([
                    Infolists\Components\TextEntry::make('created_at')->label('When')->dateTime('d M, h:i A'),
                    Infolists\Components\TextEntry::make('to_status')->label('Status')->badge()
                        ->formatStateUsing(fn ($state) => OrderBadges::statusLabel($state))
                        ->color(fn ($state) => OrderBadges::statusColor($state)),
                    Infolists\Components\TextEntry::make('user.name')->label('By')->placeholder('System / customer'),
                    Infolists\Components\TextEntry::make('note')->placeholder('—'),
                ]),
            ]),
            Infolists\Components\Section::make('Tracking info')->collapsed()->columns(3)->schema([
                Infolists\Components\TextEntry::make('ip')->placeholder('—'),
                Infolists\Components\TextEntry::make('utm_source')->placeholder('—'),
                Infolists\Components\TextEntry::make('utm_campaign')->placeholder('—'),
            ]),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'view' => Pages\ViewOrder::route('/{record}'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
