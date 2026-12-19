<?php

namespace App\Filament\Resources;

use App\Filament\Resources\GiftCardResource\Pages;
use App\Filament\Support\Ui;
use App\Models\GiftCard;
use App\Services\GiftCard\GiftCards;
use App\Support\Permissions;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use RuntimeException;

/** Gift cards & vouchers (মডিউল gift_cards): তৈরি, ছাপা, বন্ধ/চালু, কার ব্যবহারে গেল */
class GiftCardResource extends Resource
{
    protected static ?string $model = GiftCard::class;
    protected static ?string $navigationIcon = 'heroicon-o-gift';
    protected static ?string $navigationLabel = 'Gift cards';
    protected static ?string $modelLabel = 'gift card';
    protected static bool $shouldRegisterNavigation = false;

    public static function canAccess(): bool
    {
        return GiftCards::on() && Permissions::canOpen(static::class);
    }

    public static function canCreate(): bool
    {
        return false; // "Make gift cards" পপ-আপ দিয়ে (একসাথে অনেকগুলো)
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false; // টাকার জিনিস — মোছা নয়, বন্ধ করা যায়
    }

    public static function stateHtml(GiftCard $r): HtmlString
    {
        [$label, $tone] = match ($r->state()) {
            'active' => ['Active', 'green'], 'expired' => ['Expired', 'red'], 'redeemed' => ['Used', 'blue'], default => ['Disabled', 'gray'],
        };

        return Ui::pill($label, $tone);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->paginated([25, 50, 100])->defaultPaginationPageOption(25)
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Code')->searchable()->copyable()->copyableState(fn (GiftCard $r) => $r->pretty())
                    ->formatStateUsing(fn (GiftCard $r) => $r->pretty())->extraAttributes(['class' => 'nr-mono']),
                Tables\Columns\TextColumn::make('amount')->label('Amount')->sortable()->formatStateUsing(fn ($state) => Ui::money((float) $state))->weight('bold'),
                Tables\Columns\TextColumn::make('is_paid')->label('Type')->html()
                    ->formatStateUsing(fn (GiftCard $r) => $r->is_paid
                        ? new HtmlString(Ui::pill('Sold', 'violet')->toHtml().'<span class="nr-sub-line muted">'.e(GiftCards::METHODS[$r->payment_method] ?? '').'</span>')
                        : Ui::pill('Free voucher', 'pink')),
                Tables\Columns\TextColumn::make('recipient_name')->label('For')->placeholder('—')->searchable(['recipient_name', 'recipient_phone'])
                    ->description(fn (GiftCard $r) => $r->recipient_phone),
                Tables\Columns\TextColumn::make('status')->label('Status')->html()->state(fn (GiftCard $r) => self::stateHtml($r)),
                Tables\Columns\TextColumn::make('expires_at')->label('Expires')->date('M j, Y')->placeholder('Never')->sortable(),
                Tables\Columns\TextColumn::make('redeemed_at')->label('Used by')->html()->placeholder('—')
                    ->formatStateUsing(fn (GiftCard $r) => new HtmlString(e($r->customer?->name ?? '—').'<span class="nr-sub-line muted">'.e($r->customer?->phone.' · '.$r->redeemed_at?->format('M j, Y')).'</span>')),
                Tables\Columns\TextColumn::make('created_at')->label('Made')->date('M j, Y')->sortable()->visibleFrom('xl')
                    ->description(fn (GiftCard $r) => $r->creator?->name),
            ])
            ->actions([
                Tables\Actions\Action::make('print')->iconButton()->icon('heroicon-o-printer')->color('gray')->tooltip('Print card')
                    ->url(fn (GiftCard $r) => route('admin.gift-cards.print', ['ids' => $r->id]))->openUrlInNewTab(),
                Tables\Actions\Action::make('disable')->label('Disable')->iconButton()->icon('heroicon-o-no-symbol')->color('danger')->tooltip('Disable')
                    ->visible(fn (GiftCard $r) => $r->status === GiftCard::ACTIVE && Permissions::can('gift_cards', 'edit'))
                    ->requiresConfirmation()->modalDescription('The code will not work until you turn it on again.')
                    ->action(fn (GiftCard $r) => self::run(fn () => app(GiftCards::class)->disable($r), 'Disabled')),
                Tables\Actions\Action::make('enable')->label('Turn on')->iconButton()->icon('heroicon-o-check-circle')->color('success')->tooltip('Turn on')
                    ->visible(fn (GiftCard $r) => $r->status === GiftCard::DISABLED && Permissions::can('gift_cards', 'edit'))
                    ->action(fn (GiftCard $r) => self::run(fn () => app(GiftCards::class)->enable($r), 'Turned on')),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('printMany')->label('Print selected')->icon('heroicon-o-printer')
                    ->action(fn (Collection $records, $livewire) => $livewire->js('window.open('.json_encode(route('admin.gift-cards.print', ['ids' => $records->pluck('id')->implode(',')])).', "_blank")'))
                    ->deselectRecordsAfterCompletion(),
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
        return ['index' => Pages\ListGiftCards::route('/')];
    }
}
