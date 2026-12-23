<?php

namespace App\Filament\Resources;

use App\Filament\Resources\DealerResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Services\Pos\PosService;
use App\Services\Wholesale\Wholesale;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/** Wholesale & dealer (মডিউল wholesale): ডিলার আর আবেদন — অনুমোদন, বাকির সীমা */
class DealerResource extends Resource
{
    protected static ?string $model = Customer::class;
    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';
    protected static ?string $navigationLabel = 'Dealers';
    protected static ?string $modelLabel = 'dealer';
    protected static ?string $slug = 'dealers';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Wholesale::on() && Permissions::canOpen(static::class);
    }

    /** মডেল Customer — Gate গ্রাহকের পার্মিশন দেখত; ডিলারের পাতা নিজের পার্মিশনে (SaleResource-এর মতো) */
    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canView($record): bool
    {
        return static::canAccess() && $record instanceof Customer && $record->dealer_status !== null;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereNotNull('dealer_status');
    }

    private static function editable(): bool
    {
        return Permissions::can('dealers', 'edit');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('dealer_applied_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('business_name')->label('Business')->searchable()->placeholder('—')->weight('bold')
                    ->description(fn (Customer $c) => $c->dealer_note),
                Tables\Columns\TextColumn::make('name')->label('Contact')->searchable(['name', 'phone'])->description(fn (Customer $c) => $c->phone),
                Tables\Columns\TextColumn::make('dealer_status')->label('Status')->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(Wholesale::STATUSES[$state] ?? $state, ['approved' => 'green', 'pending' => 'amber'][$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('total_orders')->label('Orders')->alignCenter(),
                Tables\Columns\TextColumn::make('due')->label('Shop due')->state(fn (Customer $c) => PosService::customerDue($c))
                    ->formatStateUsing(fn ($state) => $state > 0 ? Ui::money((float) $state) : '—')
                    ->description(fn (Customer $c) => $c->credit_limit !== null ? 'Limit '.Ui::money((float) $c->credit_limit) : 'No limit'),
                Tables\Columns\TextColumn::make('dealer_applied_at')->label('Applied')->date('M j, Y')->sortable()
                    ->description(fn (Customer $c) => $c->dealer_approved_at ? 'Approved '.$c->dealer_approved_at->format('M j, Y') : null),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')->button()
                    ->visible(fn (Customer $c) => $c->dealer_status !== Wholesale::APPROVED && self::editable())
                    ->form([Forms\Components\TextInput::make('credit_limit')->label('Credit limit (shop due)')->numeric()->minValue(0)->prefix('৳')->placeholder('No limit')])
                    ->action(function (Customer $c, array $data) {
                        app(Wholesale::class)->approve($c, filled($data['credit_limit'] ?? null) ? (float) $data['credit_limit'] : null);
                        Notification::make()->title($c->name.' is now a dealer')->success()->send();
                    }),
                Tables\Actions\Action::make('edit')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->tooltip('Edit')
                    ->visible(fn () => self::editable())
                    ->fillForm(fn (Customer $c) => $c->only(['business_name', 'dealer_note', 'credit_limit']))
                    ->form([
                        Forms\Components\TextInput::make('business_name')->label('Business name')->maxLength(150),
                        Forms\Components\TextInput::make('dealer_note')->label('Note (address, trade licence...)')->maxLength(255),
                        Forms\Components\TextInput::make('credit_limit')->label('Credit limit (shop due)')->numeric()->minValue(0)->prefix('৳')->placeholder('No limit'),
                    ])
                    ->action(fn (Customer $c, array $data) => $c->update(['business_name' => $data['business_name'] ?? null, 'dealer_note' => $data['dealer_note'] ?? null,
                        'credit_limit' => filled($data['credit_limit'] ?? null) ? (float) $data['credit_limit'] : null])),
                Tables\Actions\Action::make('reject')->label('Not a dealer')->iconButton()->icon('heroicon-o-no-symbol')->color('danger')->tooltip(fn (Customer $c) => $c->dealer_status === Wholesale::APPROVED ? 'Remove dealer prices' : 'Reject')
                    ->visible(fn (Customer $c) => $c->dealer_status !== Wholesale::REJECTED && self::editable())
                    ->requiresConfirmation()->modalDescription('This customer will pay normal prices.')
                    ->form([Forms\Components\TextInput::make('reason')->maxLength(255)])
                    ->action(fn (Customer $c, array $data) => app(Wholesale::class)->reject($c, $data['reason'] ?? null)),
                Tables\Actions\Action::make('ledger')->iconButton()->icon('heroicon-o-book-open')->color('gray')->tooltip('Customer ledger')
                    ->url(fn (Customer $c) => \App\Filament\Pages\Ledgers\CustomerLedger::getUrl(['party' => $c->id, 'from' => now()->subYears(20)->startOfYear()->toDateString()])),
            ]);
    }

    public static function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDealers::route('/')];
    }
}
