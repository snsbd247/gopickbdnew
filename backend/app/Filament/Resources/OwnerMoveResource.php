<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OwnerMoveResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\OwnerMove;
use App\Services\Loans\Loans;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** মালিক বা অংশীদারের টাকা দেয়া আর তোলা (মডিউল loans) */
class OwnerMoveResource extends Resource
{
    protected static ?string $model = OwnerMove::class;
    protected static ?string $navigationIcon = 'heroicon-o-user-circle';
    protected static ?string $modelLabel = 'entry';
    protected static ?string $pluralModelLabel = 'owner money';
    protected static ?string $slug = 'owner-money';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Loans::on() && Permissions::canOpen(static::class);
    }

    /** ভুল হলে মুছে আবার লেখা — ভাউচার যেন সবসময় মেলে */
    public static function canEdit($record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\Radio::make('kind')->label('What happened?')->options(['in' => 'Owner put money in', 'out' => 'Owner took money out'])->default('in')->required()->inline()->columnSpanFull(),
            Forms\Components\TextInput::make('name')->label('Owner or partner')->required()->maxLength(120)->datalist(fn () => OwnerMove::distinct()->orderBy('name')->pluck('name')->all()),
            Forms\Components\TextInput::make('amount')->numeric()->minValue(1)->maxValue(9999999999)->required()->prefix('৳'),
            Forms\Components\DatePicker::make('moved_on')->label('Date')->native(false)->displayFormat('d M Y')->maxDate(today())->default(fn () => today()->toDateString())->required(),
            Forms\Components\Select::make('account_id')->label('Account')->options(fn () => Account::cashBankOptions())->required(),
            Forms\Components\TextInput::make('note')->maxLength(300)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('moved_on', 'desc')->columns([
            Tables\Columns\TextColumn::make('moved_on')->label('Date')->date('M j, Y')->sortable(),
            Tables\Columns\TextColumn::make('name')->label('Who')->weight('bold')->description(fn (OwnerMove $r) => $r->note),
            Tables\Columns\TextColumn::make('kind')->label('What')->html()->formatStateUsing(fn ($state) => Ui::pill(...OwnerMove::KINDS[$state])),
            Tables\Columns\TextColumn::make('account.name')->label('Account')->placeholder('—'),
            Tables\Columns\TextColumn::make('amount')->alignEnd()->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
        ])->actions([
            Tables\Actions\DeleteAction::make()->iconButton()->modalDescription('The voucher is reversed.')->using(function (OwnerMove $record) {
                app(Loans::class)->removeMove($record);

                return true;
            }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageOwnerMoves::route('/')];
    }
}
