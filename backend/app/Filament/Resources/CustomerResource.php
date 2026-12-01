<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Resources\CustomerResource\RelationManagers\OrdersRelationManager;
use App\Models\BlockedEntry;
use App\Models\Customer;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;
    protected static ?string $navigationIcon = 'heroicon-o-user-group';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?int $navigationSort = 2;
    protected static ?string $recordTitleAttribute = 'name';

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'phone'];
    }

    public static function getGlobalSearchResultDetails(\Illuminate\Database\Eloquent\Model $record): array
    {
        return ['Phone' => $record->phone];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(2)->schema([
                Forms\Components\TextInput::make('name')->required()->maxLength(120),
                Forms\Components\TextInput::make('email')->email(),
                Forms\Components\Textarea::make('notes')->rows(3)->columnSpanFull()->helperText('শুধু স্টাফ দেখবে'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable(['name', 'phone'])->description(fn (Customer $r) => $r->phone),
                Tables\Columns\TextColumn::make('total_orders')->label('Orders')->sortable()->alignCenter(),
                Tables\Columns\TextColumn::make('delivered_orders')->label('Delivered')->alignCenter()->color('success'),
                Tables\Columns\TextColumn::make('returned_orders')->label('Returned')->alignCenter()
                    ->color(fn ($state) => $state > 0 ? 'danger' : null),
                Tables\Columns\TextColumn::make('cancelled_orders')->label('Cancelled')->alignCenter(),
                Tables\Columns\TextColumn::make('total_spent')->money('BDT')->sortable(),
                Tables\Columns\IconColumn::make('is_blocked')->boolean()->trueColor('danger')->falseIcon(''),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('is_blocked'),
            ])
            ->actions([
                Tables\Actions\ViewAction::make(),
                self::blockAction(),
            ]);
    }

    public static function blockAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('toggleBlock')
            ->label(fn (Customer $r) => $r->is_blocked ? 'Unblock' : 'Block')
            ->icon(fn (Customer $r) => $r->is_blocked ? 'heroicon-o-lock-open' : 'heroicon-o-no-symbol')
            ->color(fn (Customer $r) => $r->is_blocked ? 'gray' : 'danger')
            ->requiresConfirmation()
            ->form(fn (Customer $r) => $r->is_blocked ? [] : [Forms\Components\TextInput::make('reason')->required()->maxLength(255)])
            ->action(function (Customer $r, array $data) {
                if ($r->is_blocked) {
                    $r->update(['is_blocked' => false, 'block_reason' => null]);
                    BlockedEntry::where('type', 'phone')->where('value', $r->phone)->delete();
                } else {
                    $r->update(['is_blocked' => true, 'block_reason' => $data['reason']]);
                    BlockedEntry::firstOrCreate(['type' => 'phone', 'value' => $r->phone], ['reason' => $data['reason'], 'blocked_by' => auth()->id()]);
                }
                Notification::make()->title('Saved')->success()->send();
            });
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist->schema([
            Infolists\Components\Section::make()->columns(4)->schema([
                Infolists\Components\TextEntry::make('name'),
                Infolists\Components\TextEntry::make('phone')->copyable()->url(fn (Customer $r) => 'tel:'.$r->phone),
                Infolists\Components\TextEntry::make('email')->placeholder('—'),
                Infolists\Components\TextEntry::make('created_at')->label('First order')->date('d M Y'),
                Infolists\Components\TextEntry::make('total_orders'),
                Infolists\Components\TextEntry::make('delivered_orders'),
                Infolists\Components\TextEntry::make('returned_orders'),
                Infolists\Components\TextEntry::make('total_spent')->money('BDT'),
                Infolists\Components\IconEntry::make('is_blocked')->boolean(),
                Infolists\Components\TextEntry::make('block_reason')->placeholder('—'),
                Infolists\Components\TextEntry::make('notes')->placeholder('—')->columnSpan(2),
            ]),
        ]);
    }

    public static function getRelations(): array
    {
        return [OrdersRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'view' => Pages\ViewCustomer::route('/{record}'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
