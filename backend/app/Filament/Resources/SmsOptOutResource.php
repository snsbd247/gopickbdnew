<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SmsOptOutResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\Customer;
use App\Models\SmsOptOut;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** যারা অফারের SMS চায় না */
class SmsOptOutResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'sms_campaigns';

    protected static ?string $model = SmsOptOut::class;
    protected static ?string $navigationIcon = 'heroicon-o-no-symbol';
    protected static ?string $modelLabel = 'number';
    protected static ?string $slug = 'sms-stopped';
    protected static bool $shouldRegisterNavigation = false;

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('phone')->label('Mobile number')->tel()->required()->maxLength(20)
                ->rule(fn () => fn (string $a, $v, \Closure $fail) => Phone::normalize((string) $v) ?: $fail('Enter a valid mobile number.')),
            Forms\Components\TextInput::make('note')->maxLength(200)->placeholder('Asked on the phone'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            Tables\Columns\TextColumn::make('phone')->weight('bold')->description(fn (SmsOptOut $r) => Customer::where('phone', $r->phone)->value('name')),
            Tables\Columns\TextColumn::make('source')->label('How')->formatStateUsing(fn ($state) => $state === 'link' ? 'From the link in the SMS' : 'Added by staff')->description(fn (SmsOptOut $r) => $r->note),
            Tables\Columns\TextColumn::make('created_at')->label('Date')->date('M j, Y'),
        ])->actions([Tables\Actions\DeleteAction::make()->iconButton()->modalHeading('Send offers to this number again?')->modalDescription('Do this only if the customer asked for it.')]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSmsOptOuts::route('/')];
    }
}
