<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AffiliatePayoutResource\Pages;
use App\Filament\Support\Ui;
use App\Models\AffiliatePayout;
use App\Services\Affiliate\Affiliates;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** affiliate-দের টাকা তোলার অনুরোধ আর দেয়া টাকা (মডিউল affiliate, v1.44.0) */
class AffiliatePayoutResource extends Resource
{
    protected static ?string $model = AffiliatePayout::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationLabel = 'Affiliate payouts';
    protected static ?string $modelLabel = 'payout';
    protected static ?string $slug = 'marketing/affiliate-payouts';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Affiliates::on() && Permissions::canOpen(static::class);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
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
        return parent::getEloquentQuery()->with('affiliate.customer');
    }

    public static function table(Table $table): Table
    {
        $tone = ['requested' => 'amber', 'paid' => 'green', 'rejected' => 'gray'];

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('affiliate.customer.name')->label('Affiliate')->weight('bold')
                    ->description(fn (AffiliatePayout $p) => $p->affiliate?->code.' · '.$p->affiliate?->customer?->phone),
                Tables\Columns\TextColumn::make('amount')->label('Amount')->formatStateUsing(fn ($state) => Ui::money((float) $state))->weight('bold'),
                Tables\Columns\TextColumn::make('method')->label('To')->formatStateUsing(fn ($state) => AffiliatePayout::METHODS[$state] ?? $state)
                    ->description(fn (AffiliatePayout $p) => $p->account_no),
                Tables\Columns\TextColumn::make('status')->label('Status')->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(AffiliatePayout::STATUSES[$state] ?? $state, $tone[$state] ?? 'gray'))
                    ->description(fn (AffiliatePayout $p) => $p->reference ?: $p->note),
                Tables\Columns\TextColumn::make('created_at')->label('Asked')->date('M j, Y')->sortable()
                    ->description(fn (AffiliatePayout $p) => $p->paid_at ? 'Paid '.$p->paid_at->format('M j, Y') : null),
            ])
            ->actions([
                Tables\Actions\Action::make('pay')->label('Mark paid')->icon('heroicon-o-check')->color('success')->button()
                    ->visible(fn (AffiliatePayout $p) => $p->status === AffiliatePayout::REQUESTED && AffiliateResource::editable())
                    ->modalDescription(fn (AffiliatePayout $p) => 'Send '.Ui::money((float) $p->amount).' to '.(AffiliatePayout::METHODS[$p->method] ?? $p->method).' '.$p->account_no.', then save here.')
                    ->fillForm(fn (AffiliatePayout $p) => ['method' => $p->method])
                    ->form([
                        Forms\Components\Select::make('method')->label('Paid by')->options(AffiliatePayout::METHODS)->required(),
                        Forms\Components\TextInput::make('reference')->label('TrxID / reference')->maxLength(100),
                    ])
                    ->action(fn (AffiliatePayout $p, array $data) => AffiliateResource::run(fn () => app(Affiliates::class)->pay($p, $data['method'], $data['reference'] ?? null, auth()->user()), 'Payout saved')),
                Tables\Actions\Action::make('reject')->label('Reject')->iconButton()->icon('heroicon-o-x-mark')->color('danger')->tooltip('Reject (amount goes back to their balance)')
                    ->visible(fn (AffiliatePayout $p) => $p->status === AffiliatePayout::REQUESTED && AffiliateResource::editable())
                    ->form([Forms\Components\TextInput::make('note')->label('Reason (they see it)')->maxLength(255)])
                    ->action(fn (AffiliatePayout $p, array $data) => AffiliateResource::run(fn () => app(Affiliates::class)->rejectPayout($p, $data['note'] ?? null), 'Request rejected')),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAffiliatePayouts::route('/')];
    }
}
