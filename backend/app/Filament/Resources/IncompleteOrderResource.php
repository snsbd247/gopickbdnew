<?php

namespace App\Filament\Resources;

use App\Filament\Resources\IncompleteOrderResource\Pages;
use App\Models\IncompleteOrder;
use App\Services\Settings\SettingsRepository;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;
use Illuminate\Database\Eloquent\Collection;

/**
 * নম্বর দিয়ে অর্ডার শেষ করেনি এমন কাস্টমার — স্টাফ কল/WhatsApp করে অর্ডার নেবে।
 * (ম্যানুয়াল অর্ডারে রূপান্তর ফেজ ৪-এ)
 */
class IncompleteOrderResource extends Resource
{
    protected static ?string $model = IncompleteOrder::class;
    protected static ?string $navigationIcon = 'heroicon-o-phone-arrow-up-right';
    protected static ?string $navigationGroup = 'Orders';
    protected static ?string $navigationLabel = 'Incomplete orders';
    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = IncompleteOrder::where('status', IncompleteOrder::NEW)->count();

        return $n ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        $wanted = fn (IncompleteOrder $r) => collect($r->cart ?? [])->map(fn ($i) => ($i['name'] ?? '#'.$i['product_id']).' × '.($i['qty'] ?? 1))->implode(', ');
        $statusTone = ['new' => 'amber', 'contacted' => 'blue', 'converted' => 'green', 'ignored' => 'gray'];

        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with('landingPage:id,slug'))
            ->columns([
                Tables\Columns\TextColumn::make('phone')->label('Customer')->html()
                    ->formatStateUsing(fn ($state, IncompleteOrder $r) => Ui::two($r->name ?: 'Unknown', $r->phone)),
                Tables\Columns\TextColumn::make('cart')->label('Wanted')->wrap()->limit(60)
                    ->formatStateUsing(fn ($state, IncompleteOrder $r) => $wanted($r) ?: '—')->extraAttributes(['class' => 'nr-bn']),
                Tables\Columns\TextColumn::make('source')->html()->alignCenter()
                    ->formatStateUsing(fn ($state, IncompleteOrder $r) => $state === 'landing_page'
                        ? new \Illuminate\Support\HtmlString('<span class="nr-pill src-landing_page">Landing Page</span>')
                        : new \Illuminate\Support\HtmlString('<span class="nr-pill src-website">Website</span>')),
                Tables\Columns\TextColumn::make('address')->limit(32)->placeholder('—')->extraAttributes(['class' => 'nr-bn']),
                Tables\Columns\TextColumn::make('status')->html()->alignCenter()
                    ->formatStateUsing(fn ($state) => Ui::pill(ucfirst($state), $statusTone[$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('updated_at')->label('Last seen')->sortable()->html()
                    ->formatStateUsing(fn ($state, IncompleteOrder $r) => new \Illuminate\Support\HtmlString(e($r->updated_at->format('M j, Y')).'<span class="nr-sub-line muted">'.e($r->updated_at->diffForHumans()).'</span>')),
            ])
            ->actions([
                Tables\Actions\Action::make('view')->iconButton()->icon('heroicon-o-eye')->color('gray')->tooltip('View')
                    ->modalHeading(fn (IncompleteOrder $r) => 'Abandoned cart · '.$r->phone)->modalSubmitAction(false)->modalCancelActionLabel('Close')
                    ->modalContent(fn (IncompleteOrder $r) => view('filament.partials.abandoned-cart', ['r' => $r, 'wanted' => $wanted($r)])),
                Tables\Actions\Action::make('call')->iconButton()->icon('heroicon-o-phone')->color('gray')->tooltip('Call')
                    ->url(fn (IncompleteOrder $r) => 'tel:'.$r->phone),
                Tables\Actions\Action::make('whatsapp')->iconButton()->icon('heroicon-o-chat-bubble-oval-left-ellipsis')->color('success')->tooltip('WhatsApp')
                    ->url(fn (IncompleteOrder $r) => 'https://wa.me/88'.$r->phone)->openUrlInNewTab(),
                Tables\Actions\Action::make('createOrder')->iconButton()->icon('heroicon-o-shopping-cart')->color('primary')->tooltip('Create order')
                    ->visible(fn (IncompleteOrder $r) => in_array($r->status, [IncompleteOrder::NEW, IncompleteOrder::CONTACTED], true))
                    ->url(fn (IncompleteOrder $r) => OrderResource::getUrl('create', ['incomplete' => $r->id])),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('contacted')->label('Mark contacted')->icon('heroicon-o-check')
                        ->visible(fn (IncompleteOrder $r) => $r->status === IncompleteOrder::NEW)
                        ->form([Forms\Components\Textarea::make('note')->rows(2)])
                        ->action(function (IncompleteOrder $r, array $data) {
                            $r->update(['status' => IncompleteOrder::CONTACTED, 'contacted_by' => auth()->id(), 'note' => $data['note'] ?? null]);
                            Notification::make()->title('Marked as contacted')->success()->send();
                        }),
                    Tables\Actions\Action::make('ignore')->label('Ignore')->icon('heroicon-o-x-mark')
                        ->visible(fn (IncompleteOrder $r) => in_array($r->status, [IncompleteOrder::NEW, IncompleteOrder::CONTACTED], true))
                        ->action(fn (IncompleteOrder $r) => $r->update(['status' => IncompleteOrder::IGNORED])),
                    Tables\Actions\DeleteAction::make()->label('Delete'),
                ])->icon('heroicon-m-ellipsis-vertical')->color('gray')->tooltip('More'),
            ], position: Tables\Enums\ActionsPosition::AfterColumns)
            ->bulkActions([
                Tables\Actions\BulkAction::make('ignore')->label('Ignore')->icon('heroicon-o-x-mark')
                    ->action(fn (Collection $records) => $records->each->update(['status' => IncompleteOrder::IGNORED]))->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncompleteOrders::route('/'),
        ];
    }
}
