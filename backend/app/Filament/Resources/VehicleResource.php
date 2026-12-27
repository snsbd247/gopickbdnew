<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VehicleResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Vehicle;
use App\Services\Garage\Garage;
use App\Services\Garage\Reminders;
use App\Support\Permissions;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/** গাড়ির খাতা: মালিক, কাগজের মেয়াদ, পরের সার্ভিস, আগের সব কার্ড */
class VehicleResource extends Resource
{
    protected static ?string $model = Vehicle::class;
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $navigationLabel = 'Vehicles';
    protected static ?string $modelLabel = 'vehicle';
    protected static ?string $slug = 'garage/vehicles';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Garage::on() && Permissions::canOpen(static::class);
    }

    public static function canDelete($record): bool
    {
        return false; // পুরনো কার্ডের ইতিহাস থাকে
    }

    public static function form(Form $form): Form
    {
        $day = fn (string $n, string $l) => Forms\Components\DatePicker::make($n)->label($l)->native(false)->displayFormat('d M Y');

        return $form->columns(1)->schema([
            Forms\Components\Section::make('Vehicle')->columns(3)->schema([
                Forms\Components\TextInput::make('plate')->label('Number plate')->required()->maxLength(40)->placeholder('Dhaka Metro Ga 12-3456')
                    ->rule(fn (?Vehicle $record) => function (string $a, $v, \Closure $fail) use ($record) {
                        $k = Vehicle::key((string) $v);
                        if ($k === '' || Vehicle::where('plate_key', $k)->when($record, fn ($q) => $q->whereKeyNot($record->id))->exists()) {
                            $fail($k === '' ? 'Enter the number plate.' : 'This number plate is already saved.');
                        }
                    }),
                ...GarageJobResource::vehicleFields(),
            ]),
            Forms\Components\Section::make('Owner')->columns(2)->description('If the vehicle was sold, change the owner. The old job cards stay with the vehicle.')->schema([
                Forms\Components\TextInput::make('owner_phone')->label('Mobile')->tel()->maxLength(20)
                    ->rule(fn () => fn (string $a, $v, \Closure $fail) => blank($v) || Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.')),
                Forms\Components\TextInput::make('owner_name')->label('Name')->maxLength(120)->helperText('For a new number. An existing customer keeps their saved name.'),
            ]),
            Forms\Components\Section::make('Papers and next service')->columns(3)->schema([
                $day('fitness_until', 'Fitness ends'), $day('tax_until', 'Tax token ends'), $day('insurance_until', 'Insurance ends'),
                $day('next_service_on', 'Next service on'), Forms\Components\TextInput::make('next_service_km')->label('or at kilometres')->integer()->minValue(0)->maxValue(3000000),
                Forms\Components\Toggle::make('no_reminders')->label('Do not send reminder SMS')->inline(false),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(1000)->columnSpanFull(),
            ]),
        ]);
    }

    /** মালিকের ফোন → customer_id */
    public static function ownerId(array $data): ?int
    {
        $phone = Phone::normalize((string) ($data['owner_phone'] ?? ''));

        return $phone ? Customer::firstOrCreate(['phone' => $phone], ['name' => trim((string) ($data['owner_name'] ?? '')) ?: 'Owner of '.($data['plate'] ?? 'vehicle')])->id : null;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (Vehicle $v) => static::getUrl('view', ['record' => $v]))->columns([
            Tables\Columns\TextColumn::make('plate')->label('Vehicle')->weight('bold')->sortable()->description(fn (Vehicle $v) => $v->title()),
            Tables\Columns\TextColumn::make('customer.name')->label('Owner')->placeholder('—')->description(fn (Vehicle $v) => $v->customer?->phone),
            Tables\Columns\TextColumn::make('cards_count')->label('Visits')->alignCenter()->sortable(),
            Tables\Columns\TextColumn::make('last_km')->label('Kilometres')->numeric()->placeholder('—')->sortable()->description(fn (Vehicle $v) => $v->last_km_on?->format('M j, Y')),
            Tables\Columns\TextColumn::make('service_due_on')->label('Next service')->date('M j, Y')->sortable()->placeholder('—')
                ->color(fn (Vehicle $v) => $v->service_due_on?->lte(today()) ? 'danger' : null)->description(fn (Vehicle $v) => $v->next_service_km ? 'at '.number_format($v->next_service_km).' km' : null),
            Tables\Columns\TextColumn::make('papers')->label('Papers')->html()->state(fn (Vehicle $v) => new HtmlString(self::papers($v) ?: '<span class="muted">—</span>')),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (Vehicle $v) => static::getUrl('view', ['record' => $v])),
            Tables\Actions\EditAction::make()->iconButton(),
        ]);
    }

    /** শেষ হওয়া বা এগিয়ে আসা কাগজ */
    public static function papers(Vehicle $v): string
    {
        return collect(app(Reminders::class)->dueKinds($v))->except('service')
            ->map(fn ($d, $k) => Ui::pill(Vehicle::PAPERS[$k].($d->lt(today()) ? ' ended' : ' '.$d->format('M j')), $d->lt(today()) ? 'red' : 'amber')->toHtml())->implode(' ');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListVehicles::route('/'), 'create' => Pages\CreateVehicle::route('/create'), 'view' => Pages\ViewVehicle::route('/{record}'), 'edit' => Pages\EditVehicle::route('/{record}/edit')];
    }
}
