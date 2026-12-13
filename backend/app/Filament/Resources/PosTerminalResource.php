<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PosTerminalResource\Pages;
use App\Filament\Support\PosAccess;
use App\Filament\Support\Ui;
use App\Models\PosTerminal;
use App\Models\Warehouse;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** POS কাউন্টার: কোন দোকান/গুদামের স্টক থেকে বিক্রি */
class PosTerminalResource extends Resource
{
    use PosAccess;

    protected static ?string $model = PosTerminal::class;
    protected static ?string $modelLabel = 'counter';
    protected static ?string $navigationIcon = 'heroicon-o-computer-desktop';
    protected static ?string $slug = 'pos/counters';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(80)->placeholder('e.g. Counter 1'),
            Forms\Components\Select::make('warehouse_id')->label('Shop / warehouse (stock is sold from here)')
                ->options(fn () => Warehouse::options())->required()
                ->default(fn () => app(\App\Services\Inventory\StockService::class)->branchWarehouse(\App\Support\Branches::currentId())->id)
                ->helperText('Add more shops in Inventory → Warehouses.'),
            Forms\Components\Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['warehouse', 'sessions' => fn ($s) => $s->whereNull('closed_at')->with('user')]))
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('warehouse.name')->label('Shop / warehouse'),
                \App\Filament\Support\BranchField::column(),
                Tables\Columns\TextColumn::make('open')->label('Now')->html()
                    ->state(fn (PosTerminal $r) => ($s = $r->sessions->first()) ? Ui::pill('Open — '.$s->user?->name, 'green') : Ui::pill('Closed', 'gray')),
                Tables\Columns\ToggleColumn::make('is_active')->label('Active')->alignCenter()->onColor('primary'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete')
                    ->disabled(fn (PosTerminal $r) => $r->sessions()->exists())
                    ->modalDescription('A counter with shifts cannot be deleted — turn Active off instead.'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePosTerminals::route('/')];
    }

    /** সেটিংস-ধরনের: Shareholder (শুধু দেখা) দেখবে না — plan.md §১৪.ঙ-খ */
    protected static function managersOnly(): bool
    {
        return true;
    }
}
