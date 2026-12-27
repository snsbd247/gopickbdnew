<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContractResource\Pages;
use App\Filament\Support\CustomerPick;
use App\Filament\Support\Ui;
use App\Models\Contract;
use App\Models\Vehicle;
use App\Services\Contracts\Contracts;
use App\Services\Garage\Garage;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;

/** সার্ভিস চুক্তি ও মাসিক বিল (মডিউল contracts, plan.md §১৪.ঠ ১০) */
class ContractResource extends Resource
{
    protected static ?string $model = Contract::class;
    protected static ?string $navigationIcon = 'heroicon-o-document-check';
    protected static ?string $navigationLabel = 'Contracts';
    protected static ?string $modelLabel = 'contract';
    protected static ?string $slug = 'contracts';
    protected static ?string $recordTitleAttribute = 'contract_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Contracts::on() && Permissions::canOpen(static::class);
    }

    public static function canDelete($record): bool
    {
        return Permissions::can('contracts', 'delete') && ! $record->bills()->exists();
    }

    public static function form(Form $form): Form
    {
        $new = fn (?Contract $record) => $record === null;
        $garage = fn (Get $get, ?Contract $record) => ($record?->kind ?? $get('kind')) === 'garage';

        return $form->columns(1)->schema([
            Forms\Components\Section::make('Customer')->columns(3)->visible($new)->schema(CustomerPick::fields(address: true)),
            Forms\Components\Section::make('Contract')->columns(2)->schema([
                Forms\Components\Radio::make('kind')->label('What is billed?')->options(Contract::KINDS)->default('fixed')->required()->live()->visible(fn (?Contract $record) => $record === null && Garage::on())->columnSpanFull(),
                Forms\Components\TextInput::make('title')->label('For what?')->required()->maxLength(200)->placeholder('AC service, 4 units')->columnSpanFull(),
                Forms\Components\TextInput::make('amount')->label('Amount of each bill')->numeric()->minValue(1)->required()->prefix('৳')->hidden($garage)->helperText('VAT is added if it is on in Accounting settings.'),
                Forms\Components\Select::make('every_months')->label('How often')->options(Contract::EVERY)->default(1)->required()->selectablePlaceholder(false)->hidden($garage),
                Forms\Components\DatePicker::make('starts_on')->label('Starts')->required()->native(false)->displayFormat('d M Y')->default(fn () => today()->toDateString())->live()
                    ->afterStateUpdated(fn (?string $state, Set $set, ?Contract $record) => $state && ! $record ? $set('bill_day', min(28, Carbon::parse($state)->day)) : null),
                Forms\Components\DatePicker::make('ends_on')->label('Ends')->native(false)->displayFormat('d M Y')->afterOrEqual('starts_on')->helperText('You are warned 30 days before. Empty = no end.'),
                Forms\Components\TextInput::make('bill_day')->label('Bill on day of the month')->integer()->minValue(1)->maxValue(28)->required()->default(fn () => min(28, today()->day))
                    ->helperText(fn (Get $get, ?Contract $record) => $garage($get, $record) ? 'The bill has all job cards up to the day before.' : 'The bill is for the time that starts on this day.'),
                Forms\Components\Toggle::make('sms_bill')->label('Send an SMS when a bill is made')->inline(false),
                Forms\Components\Toggle::make('backfill')->label('Also make the bills for the days already passed')->inline(false)->visible(fn (Get $get, ?Contract $record) => ! $garage($get, $record) && filled($get('starts_on')) && Carbon::parse($get('starts_on'))->isPast() && ! Carbon::parse($get('starts_on'))->isToday())
                    ->helperText('Off: the first bill is on the next bill day from today.'),
                Forms\Components\Select::make('vehicle_ids')->label('Vehicles of this company')->multiple()->searchable()->visible($garage)->columnSpanFull()
                    ->getSearchResultsUsing(fn (string $search) => Vehicle::where('plate_key', 'like', '%'.Vehicle::key($search).'%')->limit(20)->get()->mapWithKeys(fn ($v) => [$v->id => $v->plate.' · '.$v->title()])->all())
                    ->getOptionLabelsUsing(fn (array $values) => Vehicle::whereKey($values)->get()->mapWithKeys(fn ($v) => [$v->id => $v->plate.' · '.$v->title()])->all())
                    ->helperText('Job cards of these vehicles are billed to this company and may leave without paying. Add a new vehicle in Garage → Vehicles first.'),
                Forms\Components\Textarea::make('terms')->label('Terms (printed)')->rows(4)->maxLength(5000),
                Forms\Components\Textarea::make('note')->label('Private note')->rows(4)->maxLength(1000),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (Contract $c) => static::getUrl('view', ['record' => $c]))->columns([
            Tables\Columns\TextColumn::make('contract_no')->label('No.')->weight('bold')->sortable()->description(fn (Contract $c) => $c->starts_on->format('M j, Y')),
            Tables\Columns\TextColumn::make('customer.name')->label('Customer')->description(fn (Contract $c) => $c->customer->phone),
            Tables\Columns\TextColumn::make('title')->label('For')->wrap(),
            Tables\Columns\TextColumn::make('amount')->sortable()->formatStateUsing(fn (Contract $record) => $record->kind === 'garage' ? 'Job cards' : Ui::money($record->amount))->description(fn (Contract $c) => Contract::EVERY[$c->every_months]),
            Tables\Columns\TextColumn::make('next_bill_on')->label('Next bill')->date('M j, Y')->sortable()->placeholder('—'),
            Tables\Columns\TextColumn::make('ends_on')->label('Ends')->date('M j, Y')->sortable()->placeholder('No end')->color(fn (Contract $c) => $c->endingSoon() ? 'danger' : null),
            Tables\Columns\TextColumn::make('status')->html()->formatStateUsing(fn ($state) => Ui::pill(...Contract::STATES[$state])),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (Contract $c) => static::getUrl('view', ['record' => $c])),
            Tables\Actions\DeleteAction::make()->iconButton(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContracts::route('/'), 'create' => Pages\CreateContract::route('/create'), 'view' => Pages\ViewContract::route('/{record}'), 'edit' => Pages\EditContract::route('/{record}/edit')];
    }
}
