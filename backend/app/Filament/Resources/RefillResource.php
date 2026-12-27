<?php

namespace App\Filament\Resources;

use App\Filament\Pages\Pos\PointOfSale;
use App\Filament\Resources\RefillResource\Pages;
use App\Filament\Support\CustomerPick;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Medicine;
use App\Models\Product;
use App\Models\Refill;
use App\Support\Qty;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** নিয়মিত রোগী আর তাদের ওষুধ (মডিউল pharmacy) */
class RefillResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'pharmacy';

    protected static ?string $model = Refill::class;
    protected static ?string $navigationIcon = 'heroicon-o-arrow-path-rounded-square';
    protected static ?string $modelLabel = 'regular medicine';
    protected static ?string $slug = 'pharmacy/regular-patients';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        $new = fn (?Refill $record) => $record === null;

        return $form->columns(2)->schema([
            Forms\Components\Group::make(CustomerPick::fields())->columns(2)->visible($new)->columnSpanFull(),
            Forms\Components\Select::make('product_id')->label('Medicine')->required()->searchable()->visible($new)->columnSpanFull()
                ->getSearchResultsUsing(fn (string $search) => \App\Support\ProductSearch::apply(Product::visible()->whereHas('medicine')->with('medicine'), $search)->limit(20)->get()->mapWithKeys(fn ($p) => [$p->id => $p->name.' · '.$p->medicine->line()])->all())
                ->getOptionLabelUsing(fn ($value) => Product::withTrashed()->find($value)?->name),
            Forms\Components\TextInput::make('per_day')->label('How many a day')->numeric()->minValue(0.05)->maxValue(100)->default(1)->required(),
            Forms\Components\DatePicker::make('runs_out_on')->label('Will finish on')->native(false)->displayFormat('d M Y')->helperText('Moves by itself when the patient buys again.'),
            Forms\Components\Toggle::make('remind')->label('The patient agreed to get a reminder SMS')->inline(false)->columnSpanFull()->helperText('The SMS does not have the name of the medicine. Sending is switched on in Pharmacy settings.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort(fn ($query) => $query->orderByRaw('runs_out_on is null')->orderBy('runs_out_on'))->columns([
            Tables\Columns\TextColumn::make('customer.name')->label('Patient')->weight('bold')->description(fn (Refill $r) => $r->customer?->phone),
            Tables\Columns\TextColumn::make('product.name')->label('Medicine')->description(fn (Refill $r) => Medicine::where('product_id', $r->product_id)->first()?->line())->wrap(),
            Tables\Columns\TextColumn::make('per_day')->label('A day')->alignCenter()->formatStateUsing(fn ($state) => Qty::fmt($state)),
            Tables\Columns\TextColumn::make('runs_out_on')->label('Finishes')->sortable()->html()->placeholder('—')->formatStateUsing(function (Refill $record) {
                $d = (int) today()->diffInDays($record->runs_out_on, false);

                return Ui::pill($d < 0 ? 'Finished '.$record->runs_out_on->format('M j') : ($d === 0 ? 'Today' : ($d <= 7 ? $d.($d === 1 ? ' day' : ' days') : $record->runs_out_on->format('M j, Y'))), $d < 0 ? 'red' : ($d <= 7 ? 'amber' : 'green'));
            }),
            Tables\Columns\IconColumn::make('remind')->label('SMS')->boolean()->alignCenter(),
        ])->actions([
            Tables\Actions\Action::make('openPos')->iconButton()->icon('heroicon-o-shopping-cart')->color('success')->tooltip('Sell a month\'s medicines again')->visible(fn (Refill $r) => PointOfSale::canAccess() && $r->customer !== null)
                ->url(fn (Refill $r) => PointOfSale::getUrl(['regular' => $r->customer->phone])),
            Tables\Actions\EditAction::make()->iconButton(),
            Tables\Actions\DeleteAction::make()->iconButton(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageRefills::route('/')];
    }
}
