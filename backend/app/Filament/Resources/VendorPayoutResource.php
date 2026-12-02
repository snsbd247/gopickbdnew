<?php

namespace App\Filament\Resources;

use App\Filament\Resources\VendorPayoutResource\Pages;
use App\Filament\Support\ModuleAccess;
use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\Vendor;
use App\Models\VendorPayout;
use App\Services\Marketplace\VendorService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/** ভেন্ডরের টাকা তোলার অনুরোধ (ফেজ ১৫): পাঠানো হলে "Paid" (কোন হিসাব থেকে, TrxID), নইলে Reject (টাকা ওয়ালেটে ফেরত) */
class VendorPayoutResource extends Resource
{
    use ModuleAccess;

    public const MODULE = 'multivendor';

    protected static ?string $model = VendorPayout::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationLabel = 'Vendor payouts';
    protected static ?string $slug = 'marketplace/payouts';
    protected static bool $shouldRegisterNavigation = false;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['vendor', 'paidFrom']))
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('payout_no')->label('No.')->html()
                    ->formatStateUsing(fn ($state, VendorPayout $r) => Ui::two($state, $r->created_at?->format('d M Y, h:i A'))),
                Tables\Columns\TextColumn::make('vendor.shop_name')->label('Vendor'),
                Tables\Columns\TextColumn::make('method')->label('Send to')->html()
                    ->formatStateUsing(fn ($state, VendorPayout $r) => Ui::two(Vendor::PAYOUT_METHODS[$state] ?? $state, $r->account)),
                Tables\Columns\TextColumn::make('amount')->alignEnd()->html()->sortable()->formatStateUsing(fn ($state) => '<b>'.e(Ui::money($state)).'</b>'),
                Tables\Columns\TextColumn::make('status')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(VendorPayout::STATUSES[$state] ?? $state, match ($state) { 'paid' => 'green', 'requested' => 'amber', default => 'red' })),
                Tables\Columns\TextColumn::make('reference')->label('Paid')->html()
                    ->formatStateUsing(fn ($state, VendorPayout $r) => Ui::two($r->paidFrom?->name, collect([$state, $r->decided_at?->format('d M Y')])->filter()->implode(' · ')))
                    ->placeholder('—'),
            ])
            ->actions([
                Tables\Actions\Action::make('pay')->label('Mark paid')->button()->color('primary')->icon('heroicon-o-check')
                    ->visible(fn (VendorPayout $r) => $r->status === 'requested')
                    ->modalDescription(fn (VendorPayout $r) => 'Send '.Ui::money($r->amount).' to '.(Vendor::PAYOUT_METHODS[$r->method] ?? $r->method).' '.$r->account.' first, then record it here.')
                    ->form([
                        Forms\Components\Select::make('account_id')->label('Paid from')->required()
                            ->options(fn () => Account::where('is_cash_bank', true)->where('is_group', false)->orderBy('code')->pluck('name', 'id')),
                        Forms\Components\TextInput::make('reference')->label('TrxID / reference')->maxLength(100),
                    ])
                    ->action(function (VendorPayout $r, array $data) {
                        try {
                            app(VendorService::class)->payPayout($r, (int) $data['account_id'], $data['reference'] ?? null, auth()->user());
                            Notification::make()->title('Marked as paid')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('reject')->iconButton()->icon('heroicon-o-x-mark')->color('danger')->tooltip('Reject (money back to wallet)')
                    ->visible(fn (VendorPayout $r) => $r->status === 'requested')
                    ->form([Forms\Components\TextInput::make('note')->label('Reason (vendor can see)')->required()->maxLength(200)])
                    ->action(function (VendorPayout $r, array $data) {
                        try {
                            app(VendorService::class)->rejectPayout($r, $data['note'], auth()->user());
                            Notification::make()->title('Rejected — money back in the vendor wallet')->success()->send();
                        } catch (Throwable $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageVendorPayouts::route('/')];
    }
}
