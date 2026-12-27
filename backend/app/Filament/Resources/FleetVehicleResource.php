<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FleetVehicleResource\Pages;
use App\Filament\Support\Ui;
use App\Models\FleetVehicle;
use App\Services\Fleet\Fleet;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** ব্যবসার নিজের গাড়ি (মডিউল fleet) */
class FleetVehicleResource extends Resource
{
    protected static ?string $model = FleetVehicle::class;
    protected static ?string $navigationIcon = 'heroicon-o-truck';
    protected static ?string $modelLabel = 'vehicle';
    protected static ?string $slug = 'our-vehicles';
    protected static ?string $recordTitleAttribute = 'plate';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Fleet::on() && Permissions::canOpen(static::class);
    }

    /** লেখা থাকলে গাড়ি মোছা যায় না, শুধু বন্ধ করা যায় (খরচের হিসাব থাকে) */
    public static function canDelete($record): bool
    {
        return Permissions::can('fleet', 'delete') && ! $record->logs()->exists();
    }

    public static function form(Form $form): Form
    {
        $date = fn (string $k, string $l) => Forms\Components\DatePicker::make($k)->label($l.' valid until')->native(false)->displayFormat('d M Y');

        return $form->columns(1)->schema([
            Forms\Components\Section::make('Vehicle')->columns(2)->schema([
                Forms\Components\TextInput::make('plate')->label('Number plate')->required()->maxLength(40)->unique(ignoreRecord: true)->placeholder('Dhaka Metro Ma 11-2233'),
                Forms\Components\TextInput::make('name')->label('Name')->required()->maxLength(120)->placeholder('Delivery van'),
                Forms\Components\Select::make('kind')->options(FleetVehicle::KINDS)->default('van')->required()->selectablePlaceholder(false),
                Forms\Components\TextInput::make('start_km')->label('Meter when added')->integer()->minValue(0)->maxValue(9999999)->default(0)->required()->suffix('km')->disabled(fn (?FleetVehicle $record) => (bool) $record?->logs()->exists()),
                Forms\Components\TextInput::make('driver')->maxLength(120),
                Forms\Components\TextInput::make('driver_phone')->label('Driver mobile')->tel()->maxLength(20),
                Forms\Components\Toggle::make('is_active')->label('In use')->default(true)->inline(false),
            ]),
            Forms\Components\Section::make('Papers')->columns(2)->description('Staff are told 30 days before a paper ends.')->schema([
                $date('fitness_until', 'Fitness'), $date('tax_until', 'Tax token'), $date('insurance_until', 'Insurance'), $date('permit_until', 'Route permit'),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        $s = fn (FleetVehicle $r) => app(Fleet::class)->stats($r, now()->startOfMonth()->toDateString(), today()->toDateString());

        return $table->defaultSort('name')->recordUrl(fn (FleetVehicle $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('plate')->label('Vehicle')->weight('bold')->description(fn (FleetVehicle $r) => $r->name),
            Tables\Columns\TextColumn::make('driver')->placeholder('—')->description(fn (FleetVehicle $r) => $r->driver_phone),
            Tables\Columns\TextColumn::make('cost')->label('Cost this month')->alignEnd()->state(fn (FleetVehicle $r) => Ui::money($s($r)['cost'])),
            Tables\Columns\TextColumn::make('km')->label('Drove')->alignEnd()->state(fn (FleetVehicle $r) => number_format($s($r)['km']).' km')->description(fn (FleetVehicle $r) => ($p = $s($r)['per_km']) !== null ? '৳'.number_format($p, 2).' a km' : null),
            Tables\Columns\TextColumn::make('papers')->html()->state(fn (FleetVehicle $r) => ($e = $r->papersEnding()) ? Ui::pill(implode(', ', array_keys($e)).(min($e)->lt(today()) ? ' over' : ' ending'), min($e)->lt(today()) ? 'red' : 'amber') : Ui::pill('OK', 'green')),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->formatStateUsing(fn ($state) => $state ? Ui::pill('In use', 'blue') : Ui::pill('Stopped', 'gray')),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (FleetVehicle $r) => static::getUrl('view', ['record' => $r])),
            Tables\Actions\DeleteAction::make()->iconButton(),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListFleetVehicles::route('/'), 'create' => Pages\CreateFleetVehicle::route('/create'), 'view' => Pages\ViewFleetVehicle::route('/{record}'), 'edit' => Pages\EditFleetVehicle::route('/{record}/edit')];
    }
}
