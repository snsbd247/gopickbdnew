<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ShiftResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Shift;
use App\Models\ShiftRoster;
use App\Services\Hrm\Roster;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** শিফট (v1.47.0): নাম, শুরু, শেষ, ছাড় — রোস্টার চালু থাকলে */
class ShiftResource extends Resource
{
    protected static ?string $model = Shift::class;
    protected static ?string $navigationIcon = 'heroicon-o-clock';
    protected static ?string $modelLabel = 'shift';
    protected static ?string $slug = 'hr/shifts';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Roster::on() && Permissions::canOpen(static::class);
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(60)->placeholder('Morning')->columnSpanFull(),
            Forms\Components\TimePicker::make('start_time')->label('Starts at')->seconds(false)->required(),
            Forms\Components\TimePicker::make('end_time')->label('Ends at')->seconds(false)->required()->different('start_time')
                ->helperText('For a night shift choose a time earlier than the start (e.g. 22:00 to 06:00). It ends the next day.'),
            Forms\Components\TextInput::make('late_grace')->label('Late after (minutes)')->numeric()->integer()->minValue(0)->maxValue(240)->default(15)->required(),
            Forms\Components\TextInput::make('early_grace')->label('Early out before (minutes)')->numeric()->integer()->minValue(0)->maxValue(240)->default(0)->required(),
            Forms\Components\Toggle::make('is_active')->label('In use')->default(true)->helperText('Turn off to stop offering this shift in the roster. Old days keep it.')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('start_time')->columns([
            Tables\Columns\TextColumn::make('name')->searchable()->weight('bold'),
            Tables\Columns\TextColumn::make('start_time')->label('Time')->formatStateUsing(fn ($state, Shift $r) => $r->start().'–'.$r->end())
                ->description(fn (Shift $r) => $r->overnight() ? 'ends next day' : null),
            Tables\Columns\TextColumn::make('late_grace')->label('Late after')->formatStateUsing(fn ($state) => $state.' min')->visibleFrom('md'),
            Tables\Columns\TextColumn::make('early_grace')->label('Early out before')->formatStateUsing(fn ($state) => $state.' min')->visibleFrom('md'),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->alignCenter()
                ->formatStateUsing(fn ($state) => Ui::pill($state ? 'In use' : 'Off', $state ? 'green' : 'gray')->toHtml()),
        ])->actions([
            Tables\Actions\EditAction::make()->iconButton()->modalDescription('Late in, early out and overtime of past days on this shift are counted again with the new times. For a new timetable, add a new shift instead.')
                ->after(fn () => app(Roster::class)->flush()),
            Tables\Actions\DeleteAction::make()->iconButton()->before(function (Tables\Actions\DeleteAction $action, Shift $record) {
                if (ShiftRoster::withoutGlobalScopes()->where('shift_id', $record->id)->exists()) {
                    Notification::make()->title('This shift is used in the roster')->body('Turn it off instead (Edit → In use).')->warning()->send();
                    $action->cancel();
                }
            }),
        ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageShifts::route('/')];
    }
}
