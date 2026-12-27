<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RentalResource\Pages;
use App\Filament\Support\CustomerPick;
use App\Filament\Support\Ui;
use App\Models\Rental;
use App\Models\RentalItem;
use App\Services\Rentals\Rentals;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** ভাড়া: বুকিং, দেয়া, ফেরত (মডিউল rentals) */
class RentalResource extends Resource
{
    protected static ?string $model = Rental::class;
    protected static ?string $navigationIcon = 'heroicon-o-key';
    protected static ?string $modelLabel = 'rental';
    protected static ?string $slug = 'rentals';
    protected static ?string $recordTitleAttribute = 'rental_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Rentals::on() && Permissions::canOpen(static::class);
    }

    public static function canEdit($record): bool
    {
        return Permissions::can('rentals', 'edit') && $record->status === 'booked';
    }

    public static function form(Form $form): Form
    {
        $time = fn (string $k, string $l) => Forms\Components\DateTimePicker::make($k)->label($l)->native(false)->seconds(false)->minutesStep(5)->displayFormat('d M Y, h:i A')->required()->live();

        return $form->columns(1)->schema([
            Forms\Components\Section::make('Customer')->columns(3)->visible(fn (?Rental $record) => $record === null)->schema(CustomerPick::fields(address: true)),
            Forms\Components\Section::make('When')->columns(3)->schema([
                Forms\Components\Select::make('unit')->label('Rent')->options(Rental::UNITS)->default('day')->required()->selectablePlaceholder(false)->live(),
                $time('starts_at', 'From')->default(fn () => now()->ceilHour()->format('Y-m-d H:i')),
                $time('ends_at', 'Comes back')->default(fn () => now()->ceilHour()->addDay()->format('Y-m-d H:i')),
            ]),
            Forms\Components\Section::make('Items')->schema([
                Forms\Components\Repeater::make('lines')->hiddenLabel()->columns(4)->minItems(1)->defaultItems(1)->addActionLabel('Add item')->reorderable(false)->live()->schema([
                    Forms\Components\Select::make('rental_item_id')->label('Item')->required()->searchable()->live()->columnSpan(3)->options(fn () => RentalItem::where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn ($i) => [$i->id => $i->label()])->all())
                        ->getOptionLabelUsing(fn ($value) => RentalItem::find($value)?->label())->helperText(fn ($state, Get $get, ?Rental $record) => self::free($state, $get('../../starts_at'), $get('../../ends_at'), $get('../../unit'), $record)),
                    Forms\Components\TextInput::make('qty')->label('Quantity')->integer()->minValue(1)->default(1)->required()->live(onBlur: true),
                ]),
            ]),
            Forms\Components\Section::make('Money')->columns(2)->schema([
                Forms\Components\TextInput::make('discount')->numeric()->minValue(0)->default(0)->prefix('৳')->live(onBlur: true),
                Forms\Components\TextInput::make('deposit')->numeric()->minValue(0)->prefix('৳')->placeholder('From the item list')->helperText('Kept safe and given back when the items return.'),
                Forms\Components\Placeholder::make('summary')->hiddenLabel()->columnSpanFull()->content(fn (Get $get) => self::summary($get)),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    /** @return array{0:CarbonImmutable, 1:CarbonImmutable}|null */
    private static function span(?string $from, ?string $to): ?array
    {
        $r = rescue(fn () => [CarbonImmutable::parse($from), CarbonImmutable::parse($to)], null, false);

        return $from && $to && $r && $r[1]->gt($r[0]) ? $r : null;
    }

    private static function free(mixed $id, ?string $from, ?string $to, ?string $unit, ?Rental $record): ?string
    {
        if (! $id || ! ($s = self::span($from, $to)) || ! ($i = RentalItem::find($id))) {
            return null;
        }
        $free = app(Rentals::class)->free($i, $s[0], $s[1], $record?->id);

        return ($free ? $free.' of '.$i->qty.' free' : 'Not free at this time').' · '.Ui::money($i->price((string) $unit)).($unit === 'hour' ? ' an hour' : ' a day');
    }

    private static function summary(Get $get): string|HtmlString
    {
        if (! $s = self::span($get('starts_at'), $get('ends_at'))) {
            return 'The return time must be after the start.';
        }
        $q = app(Rentals::class)->quote($get('lines') ?? [], $s[0], $s[1], (string) $get('unit'));
        if (! $q['lines']) {
            return 'Choose an item to see the rent.';
        }
        $u = $q['units'].' '.($get('unit') === 'hour' ? 'hour' : 'day').($q['units'] === 1 ? '' : 's');

        return new HtmlString('<b>Rent for '.e($u).': '.e(Ui::money(max(0, $q['sum'] - (float) $get('discount')))).'</b> · Deposit: '.e(Ui::money(filled($get('deposit')) ? (float) $get('deposit') : $q['deposit'])));
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('starts_at', 'desc')->recordUrl(fn (Rental $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('rental_no')->label('No.')->weight('bold'),
            Tables\Columns\TextColumn::make('customer.name')->label('Customer')->description(fn (Rental $r) => $r->customer->phone),
            Tables\Columns\TextColumn::make('items')->label('Items')->wrap()->state(fn (Rental $r) => $r->lines->map(fn ($l) => $l->name.' × '.$l->qty)->implode(', ')),
            Tables\Columns\TextColumn::make('starts_at')->label('From')->dateTime('M j, g:i A')->sortable(),
            Tables\Columns\TextColumn::make('ends_at')->label('Comes back')->dateTime('M j, g:i A')->sortable()->color(fn (Rental $r) => $r->isLate() ? 'danger' : null),
            Tables\Columns\TextColumn::make('amount')->label('Rent')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('status')->html()->formatStateUsing(fn ($state, Rental $r) => $r->isLate() ? Ui::pill('Late', 'red') : Ui::pill(...Rental::STATES[$state])),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (Rental $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\Action::make('printPaper')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print')->url(fn (Rental $r) => route('admin.rentals.print', $r->id))->openUrlInNewTab(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListRentals::route('/'), 'create' => Pages\CreateRental::route('/create'), 'view' => Pages\ViewRental::route('/{record}'), 'edit' => Pages\EditRental::route('/{record}/edit')];
    }
}
