<?php

namespace App\Filament\Resources;

use App\Filament\Resources\AffiliateResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Affiliate;
use App\Models\AffiliatePayout;
use App\Services\Affiliate\Affiliates;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/** Affiliate / Reseller (মডিউল affiliate, v1.44.0): আবেদন, অনুমোদন, নিজস্ব %, কমিশন আর টাকা দেয়া */
class AffiliateResource extends Resource
{
    protected static ?string $model = Affiliate::class;
    protected static ?string $navigationIcon = 'heroicon-o-share';
    protected static ?string $navigationLabel = 'Affiliates';
    protected static ?string $modelLabel = 'affiliate';
    protected static ?string $slug = 'marketing/affiliates';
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

    public static function editable(): bool
    {
        return Permissions::can('affiliates', 'edit');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('customer')
            ->withSum(['referrals as available_sum' => fn ($q) => $q->where('status', 'available')], 'amount')
            ->withSum(['referrals as waiting_sum' => fn ($q) => $q->whereIn('status', ['pending', 'earned'])], 'amount')
            ->withSum(['payouts as paid_sum' => fn ($q) => $q->whereIn('status', [AffiliatePayout::PAID, AffiliatePayout::REQUESTED])], 'amount')
            ->withCount(['referrals as orders_count' => fn ($q) => $q->where('status', '!=', 'cancelled')]);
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

    public static function table(Table $table): Table
    {
        $tone = ['approved' => 'green', 'pending' => 'amber', 'suspended' => 'red'];

        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('customer.name')->label('Affiliate')->weight('bold')
                    ->description(fn (Affiliate $a) => $a->customer?->phone),
                Tables\Columns\TextColumn::make('code')->label('Code')->fontFamily('mono')->copyable()->copyMessage('Code copied'),
                Tables\Columns\TextColumn::make('status')->label('Status')->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(Affiliate::STATUSES[$state] ?? $state, $tone[$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('rate')->label('Commission')->state(fn (Affiliate $a) => ($a->rate !== null ? rtrim(rtrim(number_format((float) $a->rate, 2), '0'), '.') : 'Default').($a->rate !== null ? '%' : ''))
                    ->description(fn (Affiliate $a) => $a->rate === null ? Affiliates::defaultRate().'% / category' : null),
                Tables\Columns\TextColumn::make('clicks')->label('Clicks')->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('orders_count')->label('Orders')->alignCenter(),
                Tables\Columns\TextColumn::make('waiting_sum')->label('Waiting')->formatStateUsing(fn ($state) => (float) $state > 0 ? Ui::money((float) $state) : '—')
                    ->tooltip('Not delivered yet, or still inside the return time'),
                Tables\Columns\TextColumn::make('balance')->label('To pay')->weight('bold')
                    ->state(fn (Affiliate $a) => max(0, (float) $a->available_sum - (float) $a->paid_sum))
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? Ui::money((float) $state) : '—'),
                Tables\Columns\TextColumn::make('payout_account')->label('Pay to')->placeholder('—')
                    ->description(fn (Affiliate $a) => Affiliate::PAYOUT_METHODS[$a->payout_method] ?? null),
                Tables\Columns\TextColumn::make('applied_at')->label('Joined')->date('M j, Y')->sortable(),
            ])
            ->actions([
                Tables\Actions\Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')->button()
                    ->visible(fn (Affiliate $a) => in_array($a->status, [Affiliate::PENDING, Affiliate::REJECTED, Affiliate::SUSPENDED], true) && self::editable())
                    ->form([Forms\Components\TextInput::make('rate')->label('Own commission (%)')->numeric()->minValue(0)->maxValue(50)->placeholder('Default / category')])
                    ->fillForm(fn (Affiliate $a) => ['rate' => $a->rate])
                    ->action(fn (Affiliate $a, array $data) => self::run(fn () => app(Affiliates::class)->approve($a, filled($data['rate'] ?? null) ? (float) $data['rate'] : null, auth()->user()), 'Affiliate approved')),
                Tables\Actions\Action::make('pay')->label('Pay')->icon('heroicon-o-banknotes')->color('primary')->button()
                    ->visible(fn (Affiliate $a) => $a->status === Affiliate::APPROVED && self::editable() && max(0, (float) $a->available_sum - (float) $a->paid_sum) > 0)
                    ->modalDescription(fn (Affiliate $a) => 'Can be paid now: '.Ui::money(app(Affiliates::class)->balance($a)))
                    ->fillForm(fn (Affiliate $a) => ['amount' => app(Affiliates::class)->balance($a), 'method' => $a->payout_method ?? 'bkash'])
                    ->form([
                        Forms\Components\TextInput::make('amount')->numeric()->required()->minValue(1)->prefix('৳'),
                        Forms\Components\Select::make('method')->label('Paid by')->options(AffiliatePayout::METHODS)->required(),
                        Forms\Components\TextInput::make('reference')->label('TrxID / reference')->maxLength(100),
                    ])
                    ->action(fn (Affiliate $a, array $data) => self::run(fn () => app(Affiliates::class)->payNow($a, (float) $data['amount'], $data['method'], $data['reference'] ?? null, auth()->user()), 'Payment saved')),
                Tables\Actions\Action::make('details')->label('Details')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('Orders and payouts')
                    ->modalHeading(fn (Affiliate $a) => ($a->customer?->name ?? 'Affiliate').' · '.$a->code)->modalWidth('4xl')
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (Affiliate $a) => view('filament.affiliate.details', [
                        'a' => $a, 'stats' => app(Affiliates::class)->stats($a),
                        'referrals' => $a->referrals()->with('order:id,order_no,status,total,created_at')->latest('id')->limit(50)->get(),
                        'payouts' => $a->payouts()->latest('id')->limit(30)->get(),
                    ])),
                Tables\Actions\Action::make('edit')->label('Edit')->iconButton()->icon('heroicon-o-pencil-square')->color('gray')->tooltip('Edit')
                    ->visible(fn () => self::editable())
                    ->fillForm(fn (Affiliate $a) => $a->only(['rate', 'payout_method', 'payout_account', 'note']))
                    ->form([
                        Forms\Components\TextInput::make('rate')->label('Own commission (%)')->numeric()->minValue(0)->maxValue(50)->placeholder('Default / category'),
                        Forms\Components\Select::make('payout_method')->label('Gets paid by')->options(Affiliate::PAYOUT_METHODS),
                        Forms\Components\TextInput::make('payout_account')->label('Account / number')->maxLength(150),
                        Forms\Components\TextInput::make('note')->maxLength(255),
                    ])
                    ->action(fn (Affiliate $a, array $data) => $a->update([
                        'rate' => filled($data['rate'] ?? null) ? (float) $data['rate'] : null,
                        'payout_method' => $data['payout_method'] ?? null, 'payout_account' => $data['payout_account'] ?? null, 'note' => $data['note'] ?? null,
                    ])),
                Tables\Actions\Action::make('stop')->iconButton()->icon('heroicon-o-no-symbol')->color('danger')
                    ->tooltip(fn (Affiliate $a) => $a->status === Affiliate::PENDING ? 'Reject' : 'Suspend (link stops working)')
                    ->visible(fn (Affiliate $a) => in_array($a->status, [Affiliate::PENDING, Affiliate::APPROVED], true) && self::editable())
                    ->requiresConfirmation()->modalDescription('New orders from this link get no commission. Commission already earned stays.')
                    ->action(fn (Affiliate $a) => app(Affiliates::class)->setStatus($a, $a->status === Affiliate::PENDING ? Affiliate::REJECTED : Affiliate::SUSPENDED)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAffiliates::route('/')];
    }
}
