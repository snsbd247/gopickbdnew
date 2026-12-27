<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AppointmentServiceResource\Pages;
use App\Filament\Support\Ui;
use App\Models\AppointmentService;
use App\Models\User;
use App\Services\Appointments\Appointments;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** বুকিং নেয়া হয় এমন সার্ভিস: কত মিনিট, কত টাকা, কারা করে */
class AppointmentServiceResource extends Resource
{
    protected static ?string $model = AppointmentService::class;
    protected static ?string $navigationIcon = 'heroicon-o-queue-list';
    protected static ?string $navigationLabel = 'Booking services';
    protected static ?string $modelLabel = 'service';
    protected static ?string $slug = 'appointments/services';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Appointments::on() && Permissions::canOpen(static::class);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(160)->placeholder('Full car wash'),
            Forms\Components\TextInput::make('minutes')->label('Takes (minutes)')->integer()->minValue(5)->maxValue(720)->default(30)->required(),
            Forms\Components\TextInput::make('price')->numeric()->minValue(0)->prefix('৳')->helperText('Shown on the booking page. Empty = not shown.'),
            Forms\Components\TextInput::make('sort')->label('Order in the list')->integer()->minValue(0)->default(0)->required(),
            Forms\Components\Textarea::make('description')->rows(2)->maxLength(500)->columnSpanFull(),
            Forms\Components\Select::make('staff')->label('Who does it?')->relationship('staff', 'name', fn ($query) => $query->where('type', User::TYPE_ADMIN)->where('is_active', true)->visibleToStaff())->multiple()->preload()->columnSpanFull()
                ->helperText('One person takes one booking at a time. Empty = anyone; then "Bookings at the same time" in Booking settings is the limit.'),
            Forms\Components\Toggle::make('is_online')->label('Customers can book it online')->default(true),
            Forms\Components\Toggle::make('is_active')->label('In use')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('sort')->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold')->sortable()->description(fn (AppointmentService $s) => $s->description),
            Tables\Columns\TextColumn::make('minutes')->label('Time')->sortable()->formatStateUsing(fn ($state) => $state.' min'),
            Tables\Columns\TextColumn::make('price')->placeholder('—')->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('staff.name')->label('Staff')->placeholder('Anyone')->wrap(),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->formatStateUsing(fn (AppointmentService $record) => Ui::pill(...(! $record->is_active ? ['Off', 'gray'] : ($record->is_online ? ['Online', 'green'] : ['Staff only', 'blue'])))),
        ])->actions([Tables\Actions\EditAction::make()->iconButton(), Tables\Actions\DeleteAction::make()->iconButton()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAppointmentServices::route('/')];
    }
}
