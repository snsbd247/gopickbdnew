<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BlockedEntryResource\Pages;
use App\Filament\Support\CatalogAccess;
use App\Models\BlockedEntry;
use App\Models\Customer;
use App\Support\Phone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

/** ফোন নম্বর বা IP ব্লক — এখান থেকে অর্ডার নেয়া হবে না */
class BlockedEntryResource extends Resource
{
    use CatalogAccess;

    protected static ?string $model = BlockedEntry::class;
    protected static ?string $navigationIcon = 'heroicon-o-no-symbol';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?string $navigationLabel = 'Blocklist';
    protected static ?int $navigationSort = 4;

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make()->columns(3)->schema([
                Forms\Components\Select::make('type')->required()->options(['phone' => 'Phone', 'ip' => 'IP address'])->live(),
                Forms\Components\TextInput::make('value')->required()->maxLength(64)
                    ->dehydrateStateUsing(fn ($state, Forms\Get $get) => $get('type') === 'phone' ? (Phone::normalize($state) ?? $state) : trim((string) $state)),
                Forms\Components\TextInput::make('reason')->maxLength(255),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('value')->searchable()->copyable(),
                Tables\Columns\TextColumn::make('reason')->wrap(),
                Tables\Columns\TextColumn::make('blocker.name')->label('By'),
                Tables\Columns\TextColumn::make('created_at')->since(),
            ])
            ->actions([
                Tables\Actions\DeleteAction::make()->label('Unblock')
                    ->after(fn (BlockedEntry $r) => $r->type === 'phone'
                        ? Customer::where('phone', $r->value)->update(['is_blocked' => false, 'block_reason' => null]) : null),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBlockedEntries::route('/'),
            'create' => Pages\CreateBlockedEntry::route('/create'),
        ];
    }

    /** সেটিংস-ধরনের: Shareholder (শুধু দেখা) দেখবে না — plan.md §১৪.ঙ-খ */
    protected static function managersOnly(): bool
    {
        return true;
    }
}
