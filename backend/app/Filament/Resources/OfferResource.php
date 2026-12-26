<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OfferResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Offer;
use App\Models\Product;
use App\Services\Marketing\Offers;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** Offers (মডিউল offers, v1.44.0): Flash sale, Buy X get Y, Combo, Free gift */
class OfferResource extends Resource
{
    protected static ?string $model = Offer::class;
    protected static ?string $navigationIcon = 'heroicon-o-gift';
    protected static ?string $navigationLabel = 'Offers';
    protected static ?string $modelLabel = 'offer';
    protected static ?string $slug = 'marketing/offers';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Offers::on() && Permissions::canOpen(static::class);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return static::canAccess() && Permissions::can('offers', 'create');
    }

    public static function canEdit($record): bool
    {
        return static::canAccess() && Permissions::can('offers', 'edit');
    }

    public static function canDelete($record): bool
    {
        return static::canAccess() && Permissions::can('offers', 'delete');
    }

    /** পণ্য খোঁজা (নাম / SKU) */
    private static function productSelect(string $name, string $label): Forms\Components\Select
    {
        return Forms\Components\Select::make($name)->label($label)->searchable()
            ->getSearchResultsUsing(fn (string $s) => Product::query()->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('sku', 'like', "%{$s}%"))
                ->orderBy('name')->limit(30)->get()->mapWithKeys(fn (Product $p) => [$p->id => $p->name.($p->sku ? ' · '.$p->sku : '').' — ৳'.number_format($p->effectivePrice())])->all())
            ->getOptionLabelUsing(fn ($v) => ($p = Product::withTrashed()->find($v)) ? $p->name.' — ৳'.number_format($p->effectivePrice()) : null);
    }

    public static function form(Form $form): Form
    {
        $is = fn (string ...$t) => fn (Get $get) => in_array($get('type'), $t, true);

        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->label('Offer name (customers see it)')->required()->maxLength(120)->placeholder('Eid flash sale')->columnSpanFull(),
            Forms\Components\Select::make('type')->options(Offer::TYPES)->required()->live()->native(false)->disabledOn('edit'),
            Forms\Components\CheckboxList::make('channels')->label('Where')->options(Offer::CHANNELS)->default(['web'])->required()->columns(1),
            Forms\Components\DateTimePicker::make('starts_at')->label('Starts')->seconds(false)->placeholder('Now'),
            Forms\Components\DateTimePicker::make('ends_at')->label('Ends')->seconds(false)->after('starts_at')
                ->required(fn (Get $get) => $get('type') === Offer::FLASH)->helperText('Flash sales need an end time (the website shows a countdown).'),

            // Flash sale
            self::productSelect('product_id', 'Product')->required($is(Offer::FLASH, Offer::BOGO))->visible($is(Offer::FLASH, Offer::BOGO))->live()
                ->label(fn (Get $get) => $get('type') === Offer::BOGO ? 'Customer buys' : 'Product'),
            Forms\Components\TextInput::make('price')->label(fn (Get $get) => $get('type') === Offer::COMBO ? 'Combo price (all together)' : 'Flash price')
                ->numeric()->minValue(1)->prefix('৳')->visible($is(Offer::FLASH, Offer::COMBO))->required($is(Offer::COMBO))
                ->helperText(fn (Get $get) => $get('type') === Offer::FLASH ? 'Or give a % below.' : null),
            Forms\Components\TextInput::make('percent')->label(fn (Get $get) => $get('type') === Offer::BOGO ? 'Discount on what they get (%)' : 'Or % off')
                ->numeric()->minValue(1)->maxValue(100)->suffix('%')->visible($is(Offer::FLASH, Offer::BOGO))
                ->default(fn (Get $get) => $get('type') === Offer::BOGO ? 100 : null)
                ->helperText(fn (Get $get) => $get('type') === Offer::BOGO ? '100% = free.' : null)
                ->required(fn (Get $get) => $get('type') === Offer::FLASH && blank($get('price'))),
            Forms\Components\TextInput::make('limit_qty')->label('Only for the first (pieces)')->numeric()->minValue(1)->visible($is(Offer::FLASH))->placeholder('No limit'),

            // Buy X get Y
            Forms\Components\TextInput::make('buy_qty')->label('Buys (pieces)')->numeric()->minValue(1)->default(1)->visible($is(Offer::BOGO))->required($is(Offer::BOGO)),
            self::productSelect('reward_product_id', 'Gets')->visible($is(Offer::BOGO, Offer::GIFT))->required($is(Offer::GIFT))
                ->placeholder(fn (Get $get) => $get('type') === Offer::BOGO ? 'The same product' : null)
                ->helperText(fn (Get $get) => $get('type') === Offer::BOGO ? 'Empty = the same product (e.g. buy 2 get 1 free). The customer must add it to the cart.' : 'The gift is added to the order at ৳0 when it is in stock (products without sizes/colours).'),
            Forms\Components\TextInput::make('get_qty')->label('Gets (pieces)')->numeric()->minValue(1)->default(1)->visible($is(Offer::BOGO, Offer::GIFT))->required($is(Offer::BOGO)),

            // Free gift
            Forms\Components\TextInput::make('min_amount')->label('When the order is at least')->numeric()->minValue(1)->prefix('৳')->visible($is(Offer::GIFT))->required($is(Offer::GIFT)),

            // Combo
            Forms\Components\Repeater::make('items')->label('Products in the combo')->visible($is(Offer::COMBO))->required($is(Offer::COMBO))->minItems(2)
                ->columnSpanFull()->columns(3)->defaultItems(2)->addActionLabel('Add product')
                ->schema([
                    self::productSelect('product_id', 'Product')->required()->columnSpan(2),
                    Forms\Components\TextInput::make('qty')->numeric()->minValue(1)->default(1)->required(),
                ]),

            Forms\Components\Toggle::make('allow_coupon')->label('Coupons can be used with this offer')->default(true),
            Forms\Components\Toggle::make('is_active')->label('On')->default(true),
        ]);
    }

    public static function describe(Offer $o): string
    {
        $name = fn (?int $id) => $id ? (Product::withTrashed()->find($id)?->name ?? '—') : '—';
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 3), '0'), '.');

        return match ($o->type) {
            Offer::FLASH => $name($o->product_id).' at '.($o->price ? '৳'.number_format($o->price) : $n($o->percent).'% off').($o->limit_qty ? ' · first '.$n($o->limit_qty).' pcs' : ''),
            Offer::BOGO => 'Buy '.$n($o->buy_qty).' '.$name($o->product_id).', get '.$n($o->get_qty ?: 1).' '.($o->reward_product_id ? $name($o->reward_product_id) : 'more').' '.((float) ($o->percent ?? 100) >= 100 ? 'free' : $n($o->percent).'% off'),
            Offer::COMBO => collect($o->items ?: [])->map(fn ($i) => $n($i['qty'] ?? 1).'× '.$name((int) ($i['product_id'] ?? 0)))->implode(' + ').' = ৳'.number_format((float) $o->price),
            Offer::GIFT => $n($o->get_qty ?: 1).'× '.$name($o->reward_product_id).' free over ৳'.number_format((float) $o->min_amount),
            default => '',
        };
    }

    public static function table(Table $table): Table
    {
        $tone = ['running' => 'green', 'scheduled' => 'blue', 'ended' => 'gray', 'sold_out' => 'amber', 'off' => 'gray'];

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Offer')->weight('bold')->searchable()
                    ->description(fn (Offer $o) => self::describe($o))->wrap(),
                Tables\Columns\TextColumn::make('type')->label('Type')->html()->formatStateUsing(fn ($state) => Ui::pill(Offer::TYPES[$state] ?? $state, 'violet')),
                Tables\Columns\TextColumn::make('state')->label('Status')->html()->state(fn (Offer $o) => $o->state())
                    ->formatStateUsing(fn ($state) => Ui::pill(Offer::STATES[$state] ?? $state, $tone[$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('ends_at')->label('Time')->placeholder('Always')
                    ->formatStateUsing(fn ($state, Offer $o) => ($o->starts_at ? $o->starts_at->format('M j, g:i A') : 'Now').' → '.($o->ends_at ? $o->ends_at->format('M j, g:i A') : '…')),
                Tables\Columns\TextColumn::make('orders_count')->label('Orders')->alignCenter()
                    ->description(fn (Offer $o) => $o->type === Offer::FLASH ? rtrim(rtrim(number_format($o->sold_qty, 3), '0'), '.').' pcs' : null),
                Tables\Columns\TextColumn::make('discount_given')->label('Customers saved')->formatStateUsing(fn ($state) => (float) $state > 0 ? Ui::money((float) $state) : '—'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton()->modalWidth('3xl'),
                Tables\Actions\Action::make('toggle')->iconButton()->color('gray')
                    ->icon(fn (Offer $o) => $o->is_active ? 'heroicon-o-pause' : 'heroicon-o-play')->tooltip(fn (Offer $o) => $o->is_active ? 'Turn off' : 'Turn on')
                    ->visible(fn (Offer $o) => static::canEdit($o))
                    ->action(fn (Offer $o) => $o->update(['is_active' => ! $o->is_active])),
                Tables\Actions\DeleteAction::make()->iconButton()->visible(fn (Offer $o) => static::canDelete($o) && $o->orders_count === 0),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageOffers::route('/')];
    }
}
