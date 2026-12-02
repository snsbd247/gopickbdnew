<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SalaryAdvanceResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\SalaryAdvance;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** HR সেটআপ (ফেজ ১৪): advance */
class SalaryAdvanceResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = SalaryAdvance::class;
    protected static ?string $navigationIcon = 'heroicon-o-arrow-path';
    protected static ?string $modelLabel = 'advance';
    protected static ?string $slug = 'hr/advances';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([

        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('employee.name')->label('Employee')->searchable(),
            Tables\Columns\TextColumn::make('given_on')->label('Given')->date('M j, Y')->sortable(),
            Tables\Columns\TextColumn::make('amount')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('installment')->label('Per month')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('remaining')->label('Left')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('status')->html()->alignCenter()->formatStateUsing(fn ($state) => Ui::pill($state === 'open' ? 'Open' : 'Repaid', $state === 'open' ? 'amber' : 'green')),
        ])->actions([], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSalaryAdvances::route('/')];
    }
}
