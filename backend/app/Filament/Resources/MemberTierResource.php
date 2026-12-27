<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MemberTierResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\MemberTier;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** মেম্বারশিপের ধাপ: কত টাকার কেনাকাটায়, কত % ছাড় (মডিউল membership) */
class MemberTierResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'membership';

    protected static ?string $model = MemberTier::class;
    protected static ?string $navigationIcon = 'heroicon-o-star';
    protected static ?string $modelLabel = 'tier';
    protected static ?string $slug = 'members/tiers';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(60)->unique(ignoreRecord: true)->placeholder('Silver')->columnSpanFull(),
            Forms\Components\TextInput::make('min_spent')->label('When they have bought')->numeric()->minValue(0)->maxValue(99999999)->default(0)->required()->prefix('৳')->helperText('0 = every member starts here.'),
            Forms\Components\TextInput::make('discount_percent')->label('Discount')->numeric()->minValue(0)->maxValue(50)->default(0)->required()->suffix('%'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('min_spent')->columns([
            Tables\Columns\TextColumn::make('name')->weight('bold'),
            Tables\Columns\TextColumn::make('min_spent')->label('From')->alignEnd()->sortable()->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('discount_percent')->label('Discount')->alignEnd()->formatStateUsing(fn (MemberTier $record) => $record->percent()),
            Tables\Columns\TextColumn::make('members_count')->label('Members')->counts('members')->alignEnd(),
        ])->actions([
            Tables\Actions\EditAction::make()->iconButton()->after(fn () => Pages\ManageMemberTiers::again()),
            Tables\Actions\DeleteAction::make()->iconButton()->modalDescription('Its members move to the tier their buying gives.')->after(fn () => Pages\ManageMemberTiers::again()),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMemberTiers::route('/')];
    }
}
