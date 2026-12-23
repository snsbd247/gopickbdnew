<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ReturnRequestResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Services\Returns\ReturnService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** রিটার্ন (ফেজ ১২): কাস্টমারের অনুরোধ আর কুরিয়ার RTO — অনুমোদন → মাল গ্রহণ + QC → টাকা ফেরত */
class ReturnRequestResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'returns';

    protected static ?string $model = ReturnRequest::class;
    protected static ?string $navigationIcon = 'heroicon-o-arrow-uturn-left';
    protected static ?string $modelLabel = 'return';
    protected static ?string $slug = 'returns';
    protected static bool $shouldRegisterNavigation = false;

    public static function statusTone(string $s): string
    {
        return match ($s) { 'requested' => 'amber', 'approved' => 'blue', 'received' => 'violet', 'completed' => 'green', default => 'red' };
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\Select::make('order_id')->label('Order')->required()->searchable()->live()
                    ->getSearchResultsUsing(fn (string $s) => Order::whereIn('status', [Order::DELIVERED, Order::PARTIAL_DELIVERED, Order::SHIPPED, Order::PROCESSING, Order::RETURNED])
                        ->where(fn ($q) => $q->where('order_no', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%"))
                        ->latest('id')->limit(30)->get()->mapWithKeys(fn ($o) => [$o->id => $o->order_no.' · '.$o->name.' · '.$o->phone]))
                    ->getOptionLabelUsing(fn ($v) => ($o = Order::find($v)) ? $o->order_no.' · '.$o->name : null)
                    ->afterStateUpdated(function ($state, Forms\Set $set) {
                        $o = Order::with('items')->find($state);
                        $left = $o ? app(ReturnService::class)->returnable($o) : [];
                        $set('lines', $o ? $o->items->filter(fn ($i) => isset($left[$i->id]))->map(fn ($i) => ['order_item_id' => $i->id, 'qty' => $left[$i->id]])->values()->all() : []);
                    }),
                Forms\Components\Select::make('reason')->options(ReturnRequest::REASONS)->required(),
                Forms\Components\Textarea::make('reason_note')->label('Details')->rows(2)->columnSpanFull(),
            ]),
            Forms\Components\Repeater::make('lines')->label('Items coming back')->columns(4)->minItems(1)->required()->addActionLabel('Add item')
                ->schema([
                    Forms\Components\Select::make('order_item_id')->label('Item')->required()->columnSpan(3)->distinct()
                        ->options(function (Get $get) {
                            $o = Order::with('items')->find($get('../../order_id'));
                            if (! $o) {
                                return [];
                            }
                            $left = app(ReturnService::class)->returnable($o);

                            return $o->items->filter(fn ($i) => isset($left[$i->id]))->mapWithKeys(fn ($i) => [$i->id => $i->product_name.($i->variant_label ? ' — '.$i->variant_label : '').' (up to '.$left[$i->id].')'])->all();
                        }),
                    Forms\Components\TextInput::make('qty')->numeric()->step('any')->required()->minValue(0.001)->default(1),
                ]),
        ]);
    }

    /** শাখার স্টাফ শুধু নিজের শাখার অর্ডারেরগুলো দেখে */
    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return \App\Support\Branches::scopeByOrder(parent::getEloquentQuery());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order', 'items']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('return_no')->label('Return')->searchable()->html()
                    ->formatStateUsing(fn ($state, ReturnRequest $r) => new HtmlString('<span class="nr-mono">'.e($state).'</span><span class="nr-sub-line muted">'.e($r->created_at?->format('M j, Y')).'</span>')),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->html()
                    ->formatStateUsing(fn ($state, ReturnRequest $r) => new HtmlString('<a class="nr-od-link" href="'.e(OrderResource::getUrl('view', ['record' => $r->order_id])).'">'.e($state).'</a><span class="nr-sub-line muted">'.e($r->order?->name.' · '.$r->order?->phone).'</span>')),
                Tables\Columns\TextColumn::make('type')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill($state === 'courier_rto' ? 'Courier return' : 'Customer', $state === 'courier_rto' ? 'gray' : 'pink')),
                Tables\Columns\TextColumn::make('items_value')->label('Items')->alignCenter()
                    ->state(fn (ReturnRequest $r) => $r->items->sum('qty').' · '.Ui::money($r->itemsValue())),
                Tables\Columns\TextColumn::make('reason')->formatStateUsing(fn ($state) => ReturnRequest::REASONS[$state] ?? $state)->visibleFrom('2xl'),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(explode(' — ', ReturnRequest::STATUSES[$state] ?? $state)[0], self::statusTone($state))),
                Tables\Columns\TextColumn::make('refund_amount')->label('Refund')->alignEnd()
                    ->formatStateUsing(fn ($state, ReturnRequest $r) => $r->status === 'completed' ? Ui::money($state).' · '.(ReturnRequest::REFUND_METHODS[$r->refund_method] ?? '') : '—'),
            ])
            ->actions([
                Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')
                    ->url(fn (ReturnRequest $r) => self::getUrl('view', ['record' => $r])),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReturnRequests::route('/'),
            'create' => Pages\CreateReturnRequest::route('/create'),
            'view' => Pages\ViewReturnRequest::route('/{record}'),
        ];
    }
}
