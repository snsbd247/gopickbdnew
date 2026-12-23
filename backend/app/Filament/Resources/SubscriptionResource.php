<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SubscriptionResource\Pages;
use App\Filament\Support\Ui;
use App\Models\Subscription;
use App\Services\Subscription\Subscriptions;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;
use RuntimeException;

/** Subscription (মডিউল preorder): নিয়মিত অর্ডার — থামানো, চালু, একবার বাদ, বাতিল, এখনই অর্ডার */
class SubscriptionResource extends Resource
{
    protected static ?string $model = Subscription::class;
    protected static ?string $navigationIcon = 'heroicon-o-arrow-path';
    protected static ?string $navigationLabel = 'Subscriptions';
    protected static ?string $modelLabel = 'subscription';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return Subscriptions::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false; // "New subscription" পপ-আপ দিয়ে (অর্ডার নম্বর থেকে)
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function statusHtml(Subscription $s): HtmlString
    {
        [$label, $tone] = match ($s->status) {
            Subscription::ACTIVE => ['Active', 'green'], Subscription::PAUSED => ['Paused', 'amber'], default => ['Cancelled', 'gray'],
        };

        return Ui::pill($label, $tone);
    }

    private static function editable(Subscription $s): bool
    {
        return $s->status !== Subscription::CANCELLED && Permissions::can('subscriptions', 'edit');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Customer')->searchable(['name', 'phone'])->description(fn (Subscription $s) => $s->phone),
                Tables\Columns\TextColumn::make('items')->label('Products')->wrap()->state(fn (Subscription $s) => Subscriptions::itemsLabel($s)),
                Tables\Columns\TextColumn::make('every')->label('How often')->formatStateUsing(fn ($state) => Subscription::EVERY[$state] ?? $state),
                Tables\Columns\TextColumn::make('next_on')->label('Next order')->sortable()
                    ->formatStateUsing(fn (Subscription $s) => $s->status === Subscription::ACTIVE ? $s->next_on->format('M j, Y') : '—'),
                Tables\Columns\TextColumn::make('status')->label('Status')->html()->state(fn (Subscription $s) => self::statusHtml($s))
                    ->description(fn (Subscription $s) => $s->last_error ? 'Last time: '.$s->last_error : null),
                Tables\Columns\TextColumn::make('orders_count')->label('Orders')->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('lastOrder.order_no')->label('Last order')->placeholder('—')
                    ->url(fn (Subscription $s) => $s->last_order_id ? OrderResource::getUrl('view', ['record' => $s->last_order_id]) : null)
                    ->description(fn (Subscription $s) => $s->last_run_at?->format('M j, Y')),
                Tables\Columns\TextColumn::make('created_at')->label('Started')->date('M j, Y')->visibleFrom('xl')
                    ->description(fn (Subscription $s) => $s->fromOrder ? 'From #'.$s->fromOrder->order_no : null),
            ])
            ->actions([
                Tables\Actions\Action::make('orderNow')->label('Order now')->iconButton()->icon('heroicon-o-shopping-cart')->color('success')->tooltip('Place the next order now')
                    ->visible(fn (Subscription $s) => self::editable($s))
                    ->requiresConfirmation()->modalDescription('Places an order with these products now (today\'s prices, cash on delivery). The next date does not change.')
                    ->action(function (Subscription $s) {
                        try {
                            $o = app(Subscriptions::class)->placeNow($s);
                            $o ? Notification::make()->title('Order #'.$o->order_no.' placed')->success()->send()
                                : Notification::make()->title('Not placed: '.$s->fresh()->last_error)->danger()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
                Tables\Actions\Action::make('every')->label('Change')->iconButton()->icon('heroicon-o-calendar-days')->color('gray')->tooltip('How often / next date')
                    ->visible(fn (Subscription $s) => self::editable($s))
                    ->fillForm(fn (Subscription $s) => ['every' => $s->every, 'next_on' => $s->next_on->toDateString()])
                    ->form([
                        Forms\Components\Select::make('every')->label('How often')->options(Subscription::EVERY)->required(),
                        Forms\Components\DatePicker::make('next_on')->label('Next order on')->native(false)->minDate(today()->addDay())->required(),
                    ])
                    ->action(fn (Subscription $s, array $data) => self::run(function () use ($s, $data) {
                        app(Subscriptions::class)->setEvery($s, $data['every']);
                        $s->update(['next_on' => $data['next_on']]);
                    }, 'Saved')),
                Tables\Actions\Action::make('skip')->label('Skip next')->iconButton()->icon('heroicon-o-forward')->color('gray')->tooltip('Skip the next order')
                    ->visible(fn (Subscription $s) => self::editable($s) && $s->status === Subscription::ACTIVE)
                    ->action(fn (Subscription $s) => self::run(fn () => app(Subscriptions::class)->skip($s), 'Skipped — next order '.$s->fresh()?->next_on?->format('M j'))),
                Tables\Actions\Action::make('pause')->label('Pause')->iconButton()->icon('heroicon-o-pause')->color('warning')->tooltip('Pause')
                    ->visible(fn (Subscription $s) => self::editable($s) && $s->status === Subscription::ACTIVE)
                    ->action(fn (Subscription $s) => self::run(fn () => app(Subscriptions::class)->pause($s), 'Paused')),
                Tables\Actions\Action::make('resume')->label('Resume')->iconButton()->icon('heroicon-o-play')->color('success')->tooltip('Resume')
                    ->visible(fn (Subscription $s) => self::editable($s) && $s->status === Subscription::PAUSED)
                    ->action(fn (Subscription $s) => self::run(fn () => app(Subscriptions::class)->resume($s), 'Resumed')),
                Tables\Actions\Action::make('cancel')->label('Cancel')->iconButton()->icon('heroicon-o-x-mark')->color('danger')->tooltip('Cancel subscription')
                    ->authorize(fn () => Permissions::can('subscriptions', 'edit'))
                    ->visible(fn (Subscription $s) => self::editable($s))
                    ->requiresConfirmation()->modalDescription('No more orders will be created. Orders already placed are not changed.')
                    ->action(fn (Subscription $s) => self::run(fn () => app(Subscriptions::class)->cancel($s), 'Cancelled')),
            ]);
    }

    private static function run(callable $fn, string $ok): void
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
        return ['index' => Pages\ListSubscriptions::route('/')];
    }
}
