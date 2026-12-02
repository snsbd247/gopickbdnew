<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LeaveTypeResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\LeaveType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** HR সেটআপ (ফেজ ১৪): leave type */
class LeaveTypeResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = LeaveType::class;
    protected static ?string $navigationIcon = 'heroicon-o-tag';
    protected static ?string $modelLabel = 'leave type';
    protected static ?string $slug = 'hr/leave-types';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(60)->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('days_per_year')->label('Days per year (0 = no limit)')->integer()->minValue(0)->default(0)->required(),
            Forms\Components\Toggle::make('is_paid')->label('Paid leave')->default(true)->helperText('Unpaid leave is cut from salary like absence.'),
            Forms\Components\Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name'),
            Tables\Columns\TextColumn::make('days_per_year')->label('Days / year')->alignCenter()->formatStateUsing(fn ($state) => $state ?: 'No limit'),
            Tables\Columns\TextColumn::make('is_paid')->label('Pay')->html()->alignCenter()->formatStateUsing(fn ($state) => Ui::pill($state ? 'Paid' : 'Unpaid', $state ? 'green' : 'amber')),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->alignCenter()->formatStateUsing(fn ($state) => Ui::pill($state ? 'Active' : 'Off', $state ? 'green' : 'gray')),
        ])->actions([Tables\Actions\EditAction::make()->iconButton()], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageLeaveTypes::route('/')];
    }
}
