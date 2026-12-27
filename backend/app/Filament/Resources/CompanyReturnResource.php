<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CompanyReturnResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\CompanyReturn;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** কোম্পানিকে ফেরত দেয়া ওষুধ আর তার টাকা (মডিউল pharmacy) */
class CompanyReturnResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'pharmacy';

    protected static ?string $model = CompanyReturn::class;
    protected static ?string $navigationIcon = 'heroicon-o-arrow-uturn-left';
    protected static ?string $modelLabel = 'company return';
    protected static ?string $slug = 'pharmacy/returns';
    protected static ?string $recordTitleAttribute = 'return_no';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false; // Expiry & returns পেজ থেকে
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->recordUrl(fn (CompanyReturn $r) => static::getUrl('view', ['record' => $r]))->columns([
            Tables\Columns\TextColumn::make('return_no')->label('No.')->weight('bold')->description(fn (CompanyReturn $r) => $r->sent_on->format('M j, Y')),
            Tables\Columns\TextColumn::make('supplier.name')->label('Sent to')->description(fn (CompanyReturn $r) => $r->warehouse?->name),
            Tables\Columns\TextColumn::make('lines_count')->label('Batches')->counts('lines')->alignCenter(),
            Tables\Columns\TextColumn::make('value')->label('At our cost')->alignEnd()->formatStateUsing(fn ($state) => Ui::money($state))->sortable(),
            Tables\Columns\TextColumn::make('received')->label('Company gave')->alignEnd()->placeholder('—')->formatStateUsing(fn ($state) => Ui::money($state)),
            Tables\Columns\TextColumn::make('status')->html()->formatStateUsing(fn ($state, CompanyReturn $record) => $state === CompanyReturn::SENT ? Ui::pill('Waiting', 'amber') : Ui::pill(CompanyReturn::AS[$record->settled_as] ?? 'Settled', $record->settled_as === 'none' ? 'red' : 'green')),
        ])->actions([
            Tables\Actions\Action::make('open')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Open')->url(fn (CompanyReturn $r) => static::getUrl('view', ['record' => $r])),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCompanyReturns::route('/'), 'view' => Pages\ViewCompanyReturn::route('/{record}')];
    }
}
