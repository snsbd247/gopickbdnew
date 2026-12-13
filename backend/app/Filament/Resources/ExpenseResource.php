<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\Expense;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;

/** খরচের হিসাব (Facebook Ads, প্যাকেজিং, বেতন, ভাড়া…) — রিপোর্টে লাভ হিসাবে আসে */
class ExpenseResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'expenses';

    protected static ?string $model = Expense::class;
    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            \App\Filament\Support\BranchField::select()->columnSpanFull(),
            Forms\Components\DatePicker::make('expense_date')->label('Date')->required()->default(now())->native(false),
            Forms\Components\Select::make('expense_category_id')->label('Category')->required()->searchable()->preload()
                ->relationship('category', 'name', fn ($query) => $query->where('is_active', true))
                ->createOptionForm([Forms\Components\TextInput::make('name')->required()->maxLength(100)->unique('expense_categories', 'name')]),
            Forms\Components\TextInput::make('amount')->required()->numeric()->minValue(1)->prefix('৳'),
            Forms\Components\Select::make('method')->options(Expense::METHODS)->default('cash')->required(),
            Forms\Components\Select::make('account_id')->label('Paid from (account)')->options(fn () => \App\Models\Account::cashBankOptions())
                ->placeholder('Same as method')->helperText('Used in the books (Accounting). Leave empty to use the method.')
                ->visible(fn () => \App\Support\Modules::enabled('accounting')),
            Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
            Forms\Components\Textarea::make('note')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $methodTone = ['cash' => 'green', 'bkash' => 'pink', 'bank' => 'blue', 'card' => 'violet', 'other' => 'gray'];

        return $table
            ->defaultSort('expense_date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['category:id,name', 'creator:id,name']))
            ->columns([
                Tables\Columns\TextColumn::make('expense_date')->label('Date')->date('M j, Y')->sortable(),
                \App\Filament\Support\BranchField::column(),
                Tables\Columns\TextColumn::make('expense_category_id')->label('Category')->html()
                    ->formatStateUsing(fn ($state, Expense $r) => Ui::pill($r->category?->name ?? '—', 'violet')),
                Tables\Columns\TextColumn::make('note')->label('Description')->limit(45)->placeholder('—')->extraAttributes(['class' => 'nr-bn']),
                Tables\Columns\TextColumn::make('amount')->sortable()->formatStateUsing(fn ($state) => Ui::money($state))->extraAttributes(['class' => 'nr-col-amt'])
                    ->summarize(Tables\Columns\Summarizers\Sum::make()->label('Total')->formatStateUsing(fn ($state) => Ui::money($state))),
                Tables\Columns\TextColumn::make('method')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(Expense::METHODS[$state] ?? $state, $methodTone[$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('reference')->label('Reference')->placeholder('—')->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('creator.name')->label('By')->placeholder('—')->visibleFrom('2xl'),
            ])
            ->actions([
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print voucher')
                    ->url(fn (Expense $r) => route('admin.print', ['type' => 'expense', 'id' => $r->id]))->openUrlInNewTab(),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([Tables\Actions\DeleteBulkAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageExpenses::route('/')];
    }
}
