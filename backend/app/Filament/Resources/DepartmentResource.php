<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DepartmentResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Department;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** HR সেটআপ (ফেজ ১৪): department */
class DepartmentResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'hrm';

    protected static ?string $model = Department::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office';
    protected static ?string $modelLabel = 'department';
    protected static ?string $slug = 'hr/departments';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(100)->unique(ignoreRecord: true),
            Forms\Components\Toggle::make('is_active')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('name')->searchable(),
            Tables\Columns\TextColumn::make('employees_count')->label('Staff')->counts('employees')->alignCenter(),
            Tables\Columns\TextColumn::make('is_active')->label('Status')->html()->alignCenter()->formatStateUsing(fn ($state) => Ui::pill($state ? 'Active' : 'Off', $state ? 'green' : 'gray')),
        ])->actions([Tables\Actions\EditAction::make()->iconButton(), Tables\Actions\DeleteAction::make()->iconButton()->disabled(fn (Department $r) => $r->employees()->exists())], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageDepartments::route('/')];
    }
}
