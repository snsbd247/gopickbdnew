<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AccountResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Account;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** Chart of Accounts (ফেজ ১০) */
class AccountResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'accounting';

    protected static ?string $model = Account::class;
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $modelLabel = 'account';
    protected static ?string $slug = 'accounting/accounts';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('code')->required()->maxLength(20)->unique(ignoreRecord: true)
                ->default(fn () => app(\App\Services\Accounting\ChartOfAccounts::class)->freeCode('1500')),
            Forms\Components\TextInput::make('name')->required()->maxLength(120),
            Forms\Components\Select::make('type')->options(Account::TYPES)->required()->live()
                ->disabled(fn (?Account $record) => (bool) $record?->system_key),
            Forms\Components\Select::make('parent_id')->label('Group')
                ->options(fn (Forms\Get $get) => Account::where('is_group', true)->when($get('type'), fn ($q, $t) => $q->where('type', $t))->orderBy('code')->get()->mapWithKeys(fn ($a) => [$a->id => $a->label()]))
                ->placeholder('— top level —'),
            Forms\Components\Toggle::make('is_cash_bank')->label('Cash / bKash / bank account')
                ->helperText('Shows in Cash book and in "Paid from" lists. Add one per bKash number or bank account.')
                ->visible(fn (Forms\Get $get) => $get('type') === 'asset'),
            Forms\Components\Toggle::make('is_group')->label('Group (holds other accounts, no entries)')
                ->disabled(fn (?Account $record) => (bool) $record?->system_key || ($record && $record->lines()->exists())),
            Forms\Components\Toggle::make('is_active')->default(true)
                ->disabled(fn (?Account $record) => (bool) $record?->system_key),
            Forms\Components\Textarea::make('description')->rows(2)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent'))
            ->defaultSort('code')
            ->columns([
                Tables\Columns\TextColumn::make('code')->sortable()->searchable()->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('name')->searchable()->html()
                    ->formatStateUsing(fn ($state, Account $r) => new HtmlString(($r->is_group ? '<b>' : ($r->parent_id ? '<span style="padding-left:14px"></span>' : '')).e($state).($r->is_group ? '</b>' : '')
                        .($r->parent ? '<span class="nr-sub-line muted">'.e($r->parent->name).'</span>' : ''))),
                Tables\Columns\TextColumn::make('type')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, Account $r) => new HtmlString(Ui::pill(Account::TYPES[$state] ?? $state, match ($state) {
                        'asset' => 'blue', 'liability' => 'amber', 'equity' => 'violet', 'income' => 'green', default => 'red',
                    })->toHtml().($r->is_group ? '' : '<span class="nr-sub-line muted" style="white-space: nowrap">Dr: '.e($r->sideWords()['debit']).' · Cr: '.e($r->sideWords()['credit']).'</span>'))),
                Tables\Columns\TextColumn::make('balance')->label('Balance')->alignEnd()
                    ->state(fn (Account $r) => $r->is_group ? null : \App\Services\Accounting\Ledger::natural($r, self::totals()))
                    ->formatStateUsing(fn ($state) => $state === null ? '' : Ui::money($state))->placeholder(''),
                Tables\Columns\TextColumn::make('flags')->label('')->html()
                    ->state(fn (Account $r) => trim(($r->is_cash_bank ? Ui::pill('Cash/bank', 'green')->toHtml() : '').' '.($r->system_key && ! $r->is_group ? Ui::pill('System', 'gray')->toHtml() : '').' '.(! $r->is_active ? Ui::pill('Inactive', 'red')->toHtml() : '')) ?: ' '),
            ])
            ->actions([
                Tables\Actions\Action::make('ledger')->iconButton()->icon('heroicon-o-document-magnifying-glass')->color('gray')->tooltip('Ledger')
                    ->visible(fn (Account $r) => ! $r->is_group)
                    ->url(fn (Account $r) => \App\Filament\Pages\AccountingReports::getUrl(['r' => 'ledger', 'account' => $r->id])),
                Tables\Actions\EditAction::make()->iconButton()->tooltip('Edit'),
                Tables\Actions\DeleteAction::make()->iconButton()->tooltip('Delete')
                    ->disabled(fn (Account $r) => (bool) $r->system_key || $r->lines()->exists() || $r->children()->exists()),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->paginated([25, 50, 100]);
    }

    private static ?array $totals = null;

    /** সব হিসাবের যোগফল — এক রিকোয়েস্টে একবার (প্রতি সারিতে কুয়েরি নয়) */
    public static function totals(): array
    {
        return self::$totals ??= app(\App\Services\Accounting\Ledger::class)->totals();
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageAccounts::route('/')];
    }
}
