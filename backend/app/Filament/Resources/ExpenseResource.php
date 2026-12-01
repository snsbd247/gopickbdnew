<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\Expense;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** খরচের হিসাব (Facebook Ads, প্যাকেজিং, বেতন, ভাড়া…) — রিপোর্টে লাভ হিসাবে আসে */
class ExpenseResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = Expense::class;
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\DatePicker::make('expense_date')->label('Date')->required()->default(now())->native(false),
            Forms\Components\Select::make('expense_category_id')->label('Category')->required()->searchable()->preload()
                ->relationship('category', 'name', fn ($query) => $query->where('is_active', true))
                ->createOptionForm([Forms\Components\TextInput::make('name')->required()->maxLength(100)->unique('expense_categories', 'name')]),
            Forms\Components\TextInput::make('amount')->required()->numeric()->minValue(1)->prefix('৳'),
            Forms\Components\Select::make('method')->options(Expense::METHODS)->default('cash')->required(),
            Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
            Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('expense_date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['category:id,name', 'creator:id,name']))
            ->columns([
                Tables\Columns\TextColumn::make('expense_date')->label('Date')->date('d M Y')->sortable(),
                Tables\Columns\TextColumn::make('category.name')->badge()->color('gray'),
                Tables\Columns\TextColumn::make('amount')->money('BDT')->sortable()
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->money('BDT')->label('Total')),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn ($state) => Expense::METHODS[$state] ?? $state),
                Tables\Columns\TextColumn::make('reference')->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('note')->limit(40)->placeholder('—')->toggleable(),
                Tables\Columns\TextColumn::make('creator.name')->label('By')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('expense_category_id')->relationship('category', 'name')->label('Category'),
                Tables\Filters\Filter::make('this_month')->label('This month')
                    ->query(fn ($query) => $query->where('expense_date', '>=', now()->startOfMonth())),
            ])
            ->actions([Tables\Actions\EditAction::make(), Tables\Actions\DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageExpenses::route('/')];
    }
}
