<?php

namespace App\Filament\Resources;

use App\Filament\Resources\LoanResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\Loan;
use App\Services\Loans\Loans;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** নেয়া ঋণ আর কিস্তি (মডিউল loans) */
class LoanResource extends Resource
{
    protected static ?string $model = Loan::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $modelLabel = 'loan';
    protected static ?string $slug = 'loans';
    protected static ?string $recordTitleAttribute = 'loan_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Loans::on() && Permissions::canOpen(static::class);
    }

    public static function form(Form $form): Form
    {
        $old = fn (Get $get) => (bool) $get('is_opening');

        return $form->columns(1)->schema([
            Forms\Components\Section::make('Loan')->columns(2)->schema([
                Forms\Components\TextInput::make('lender')->label('From whom')->required()->maxLength(160)->placeholder('City Bank, Mirpur branch'),
                Forms\Components\Select::make('kind')->options(Loan::KINDS)->default('bank')->required()->selectablePlaceholder(false),
                Forms\Components\TextInput::make('reference')->label('Loan account no.')->maxLength(100),
                Forms\Components\Toggle::make('is_opening')->label('This loan was taken before using this software')->inline(false)->live()->helperText('Then write only what is left now. No money is added to your accounts.'),
                Forms\Components\TextInput::make('principal')->label(fn (Get $get) => $old($get) ? 'Loan left now, without interest' : 'Loan amount')->numeric()->minValue(1)->maxValue(9999999999)->required()->prefix('৳')->live(debounce: 600),
                Forms\Components\DatePicker::make('starts_on')->label(fn (Get $get) => $old($get) ? 'Count from' : 'Money received on')->native(false)->displayFormat('d M Y')->maxDate(today())->default(fn () => today()->toDateString())->required(),
                Forms\Components\Select::make('account_id')->label('Money came to')->options(fn () => Account::cashBankOptions())->required()->hidden($old),
                Forms\Components\TextInput::make('fee')->label('Fee cut by the lender')->numeric()->minValue(0)->default(0)->prefix('৳')->hidden($old)->helperText('Goes to Bank charges.'),
            ]),
            Forms\Components\Section::make('Instalments')->columns(2)->schema([
                Forms\Components\TextInput::make('rate')->label('Interest a year')->numeric()->minValue(0)->maxValue(100)->default(0)->required()->suffix('%')->live(debounce: 600),
                Forms\Components\Select::make('method')->label('Interest is counted')->options(Loan::METHODS)->default('reducing')->required()->selectablePlaceholder(false)->live(),
                Forms\Components\TextInput::make('months')->label('Months')->integer()->minValue(1)->maxValue(480)->default(12)->required()->live(debounce: 600),
                Forms\Components\DatePicker::make('first_due_on')->label('First instalment on')->native(false)->displayFormat('d M Y')->default(fn () => today()->addMonthNoOverflow()->toDateString())->required()->live(),
                Forms\Components\Placeholder::make('preview')->hiddenLabel()->columnSpanFull()->content(fn (Get $get) => self::preview($get)),
                Forms\Components\Textarea::make('note')->rows(2)->maxLength(500)->columnSpanFull(),
            ]),
        ]);
    }

    private static function preview(Get $get): string
    {
        [$p, $n, $r] = [(float) $get('principal'), (int) $get('months'), (float) $get('rate')];
        if ($p <= 0 || $n < 1 || $n > 480 || $r < 0 || $r > 100 || ! isset(Loan::METHODS[$get('method')]) || ! $get('first_due_on')) {
            return 'Write the amount and months to see the instalment.';
        }
        $s = Loans::schedule($p, $r, $n, $get('method'), CarbonImmutable::parse($get('first_due_on')));

        return 'About '.Ui::money($s[0]['principal'] + $s[0]['interest']).' each month. Interest in all: '.Ui::money(array_sum(array_column($s, 'interest'))).'. Last one on '.end($s)['due_on']->format('j M Y').'.';
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (Loan $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('loan_no')->label('Loan')->weight('bold')->description(fn (Loan $r) => $r->starts_on->format('M j, Y')),
            Tables\Columns\TextColumn::make('lender')->label('From')->wrap()->description(fn (Loan $r) => $r->reference),
            Tables\Columns\TextColumn::make('principal')->label('Loan')->alignEnd()->sortable()->formatStateUsing(fn ($state) => Ui::money($state))->description(fn (Loan $r) => rtrim(rtrim(number_format($r->rate, 3), '0'), '.').'% · '.$r->months.' months'),
            Tables\Columns\TextColumn::make('left')->label('Left')->alignEnd()->state(fn (Loan $r) => Ui::money($r->left())),
            Tables\Columns\TextColumn::make('next')->label('Next')->state(fn (Loan $r) => $r->next()?->due_on->format('M j, Y') ?? '—')->description(fn (Loan $r) => ($n = $r->next()) ? Ui::money($n->total()) : null),
            Tables\Columns\TextColumn::make('state')->label('Status')->html()->state(fn (Loan $r) => Ui::pill(...$r->state())),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (Loan $r) => static::getUrl('view', ['record' => $r])),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListLoans::route('/'), 'create' => Pages\CreateLoan::route('/create'), 'view' => Pages\ViewLoan::route('/{record}')];
    }
}
