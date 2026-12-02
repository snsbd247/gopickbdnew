<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WalletResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Customer;
use App\Models\Wallet;
use App\Services\Wallet\WalletService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Throwable;

/** কাস্টমার ওয়ালেট (ফেজ ১৩): ব্যালেন্স, লেনদেন, দোকানের হাতে জমা/কাটা */
class WalletResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'wallet';

    protected static ?string $model = Wallet::class;
    protected static ?string $navigationIcon = 'heroicon-o-wallet';
    protected static ?string $slug = 'wallets';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('owner_type', (new Customer)->getMorphClass());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner')->withMax('transactions', 'created_at'))
            ->defaultSort('balance', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('owner_id')->label('Customer')->html()
                    ->formatStateUsing(fn ($state, Wallet $r) => new HtmlString(e($r->owner?->name ?? '—').'<span class="nr-sub-line muted">'.e($r->owner?->phone).'</span>')),
                Tables\Columns\TextColumn::make('balance')->sortable()->alignEnd()->html()
                    ->formatStateUsing(fn ($state) => '<b>'.e(Ui::money($state)).'</b>'),
                Tables\Columns\TextColumn::make('transactions_max_created_at')->label('Last activity')->alignCenter()
                    ->formatStateUsing(fn ($state) => $state ? \Carbon\Carbon::parse($state)->diffForHumans() : '—'),
            ])
            ->actions([
                Tables\Actions\Action::make('history')->iconButton()->icon('heroicon-o-queue-list')->color('gray')->tooltip('Transactions')
                    ->modalHeading(fn (Wallet $r) => 'Wallet — '.$r->owner?->name)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Wallet $r) => view('filament.partials.wallet-history', ['w' => $r, 'tx' => $r->transactions()->with('creator')->latest('id')->limit(100)->get()])),
                Tables\Actions\Action::make('adjust')->iconButton()->icon('heroicon-o-plus-circle')->color('primary')->tooltip('Add / remove credit')
                    ->form([
                        Forms\Components\TextInput::make('amount')->label('Add (+) or remove (−) ৳')->numeric()->required()->rule('not_in:0')
                            ->helperText('e.g. 200 = goodwill credit, -200 = correct a mistake. Booked as Cashback & rewards.'),
                        Forms\Components\TextInput::make('note')->label('Reason (customer can see it)')->required()->maxLength(200),
                    ])
                    ->action(function (Wallet $r, array $data) {
                        try {
                            app(WalletService::class)->adjust($r->owner, (float) $data['amount'], $data['note'], auth()->user());
                            Notification::make()->title('Wallet updated')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('customer')->iconButton()->icon('heroicon-o-user')->color('gray')->tooltip('Customer')
                    ->url(fn (Wallet $r) => $r->owner ? CustomerResource::getUrl('view', ['record' => $r->owner]) : null),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageWallets::route('/')];
    }
}
