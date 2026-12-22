<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Models\Supplier;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;

/** সাপ্লায়ার (Purchases মেনুর ভেতরে আলাদা পেজ) */
class SupplierResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'purchases';

    protected static ?string $model = Supplier::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';
    protected static bool $shouldRegisterNavigation = false;

    public static function form(Form $form): Form
    {
        return $form->columns(2)->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(150),
            Forms\Components\TextInput::make('bin')->label('BIN (VAT registration)')->maxLength(20)->visible(fn () => \App\Services\Vat\Mushak::on()),
            Forms\Components\TextInput::make('contact_person')->maxLength(120),
            Forms\Components\TextInput::make('phone')->tel()->maxLength(20),
            Forms\Components\TextInput::make('email')->email()->maxLength(191),
            Forms\Components\Textarea::make('address')->rows(2)->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->rows(2)->columnSpanFull(),
            Forms\Components\Toggle::make('is_active')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn ($query) => $query->withCount('purchases')
                ->withSum(['purchases as bought' => fn ($q) => $q->where('status', \App\Models\Purchase::RECEIVED)], 'total')
                ->withSum(['purchases as paid_sum' => fn ($q) => $q->where('status', \App\Models\Purchase::RECEIVED)], 'paid')
                ->withSum(['purchases as returned_sum' => fn ($q) => $q->where('status', \App\Models\Purchase::RECEIVED)], 'returned_amount'))
            ->recordUrl(fn (Supplier $r) => static::getUrl('view', ['record' => $r]))
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Supplier')->sortable()->html()
                    ->formatStateUsing(fn ($state, Supplier $r) => Ui::two($r->name, $r->contact_person)),
                Tables\Columns\TextColumn::make('phone')->placeholder('—'),
                Tables\Columns\TextColumn::make('address')->limit(36)->placeholder('—')->extraAttributes(['class' => 'nr-bn']),
                Tables\Columns\TextColumn::make('purchases_count')->label('Purchases')->alignCenter()->sortable()->extraAttributes(['class' => 'nr-col-amt']),
                Tables\Columns\TextColumn::make('bought')->label('Total bought')->sortable()->formatStateUsing(fn ($state) => Ui::money($state))->default(0),
                Tables\Columns\TextColumn::make('due')->label('Due')->html()
                    ->state(fn (Supplier $r) => ($d = round((float) $r->bought - (float) $r->paid_sum - (float) $r->returned_sum, 2)) > 0 ? new \Illuminate\Support\HtmlString('<b class="nr-due">'.e(Ui::money($d)).'</b>') : Ui::pill('No due', 'green')),
                Tables\Columns\ToggleColumn::make('is_active')->label('Active')->alignCenter()->onColor('primary'),
            ])
            ->actions([
                // সাপ্লায়ার প্রোফাইল (v1.36.0)
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Profile')
                    ->url(fn (Supplier $r) => static::getUrl('view', ['record' => $r])),
                Tables\Actions\EditAction::make()->iconButton()->icon('heroicon-o-pencil')->color('gray')->tooltip('Edit'),
                Tables\Actions\Action::make('ledger')->iconButton()->icon('heroicon-o-book-open')->color('gray')->tooltip('Ledger')
                    ->url(fn (Supplier $r) => \App\Filament\Pages\Ledgers\SupplierLedger::getUrl(['party' => $r->id])),
                Tables\Actions\Action::make('purchases')->iconButton()->icon('heroicon-o-shopping-bag')->color('gray')->tooltip('Purchases')
                    ->url(fn (Supplier $r) => PurchaseResource::getUrl().'?f[supplier]='.$r->id),
                Tables\Actions\DeleteAction::make()->iconButton()->icon('heroicon-o-trash')->color('danger')->tooltip('Delete')
                    ->disabled(fn (Supplier $r) => $r->purchases()->exists())
                    ->modalDescription('A supplier with purchases cannot be deleted — turn off Active instead.'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageSuppliers::route('/'), 'view' => Pages\ViewSupplier::route('/{record}')];
    }

    public static function getRelations(): array
    {
        return [
            SupplierResource\RelationManagers\PurchasesRelationManager::class,
            SupplierResource\RelationManagers\ReturnsRelationManager::class,
            SupplierResource\RelationManagers\PaymentsRelationManager::class,
            SupplierResource\RelationManagers\StatementRelationManager::class,
        ];
    }
}
