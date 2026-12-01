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
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('phone')->copyable()->searchable()->weight('bold')
                    ->url(fn (IncompleteOrder $r) => 'tel:'.$r->phone)
                    ->description(fn (IncompleteOrder $r) => $r->name),
                Tables\Columns\TextColumn::make('source')->badge()
                    ->formatStateUsing(fn ($state, IncompleteOrder $r) => $state === 'landing_page' ? 'Landing: '.($r->landingPage?->slug ?? '?') : 'Website')
                    ->color(fn ($state) => $state === 'landing_page' ? 'warning' : 'info'),
                Tables\Columns\TextColumn::make('cart')->label('Wanted')->wrap()
                    ->formatStateUsing(fn ($state, IncompleteOrder $r) => collect($r->cart ?? [])
                        ->map(fn ($i) => ($i['name'] ?? '#'.$i['product_id']).' × '.$i['qty'])->implode(', ') ?: '—'),
                Tables\Columns\TextColumn::make('address')->limit(40)->placeholder('—'),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                    'new' => 'warning', 'contacted' => 'info', 'converted' => 'success', default => 'gray',
                }),
                Tables\Columns\TextColumn::make('updated_at')->label('Last seen')->since(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->options([
                    'new' => 'New', 'contacted' => 'Contacted', 'converted' => 'Converted', 'ignored' => 'Ignored',
                ])->default('new'),
            ])
            ->actions([
                Tables\Actions\Action::make('createOrder')->label('Create order')->icon('heroicon-o-shopping-cart')->color('primary')
                    ->visible(fn (IncompleteOrder $r) => in_array($r->status, [IncompleteOrder::NEW, IncompleteOrder::CONTACTED], true))
                    ->url(fn (IncompleteOrder $r) => OrderResource::getUrl('create', ['incomplete' => $r->id])),
                Tables\Actions\Action::make('whatsapp')->icon('heroicon-o-chat-bubble-oval-left')->color('success')
                    ->url(fn (IncompleteOrder $r) => 'https://wa.me/88'.$r->phone)->openUrlInNewTab(),
                Tables\Actions\Action::make('contacted')->icon('heroicon-o-check')
                    ->visible(fn (IncompleteOrder $r) => $r->status === IncompleteOrder::NEW)
                    ->form([Forms\Components\Textarea::make('note')->rows(2)])
                    ->action(function (IncompleteOrder $r, array $data) {
                        $r->update(['status' => IncompleteOrder::CONTACTED, 'contacted_by' => auth()->id(), 'note' => $data['note'] ?? null]);
                        Notification::make()->title('Marked as contacted')->success()->send();
                    }),
                Tables\Actions\Action::make('ignore')->icon('heroicon-o-x-mark')->color('gray')
                    ->visible(fn (IncompleteOrder $r) => in_array($r->status, [IncompleteOrder::NEW, IncompleteOrder::CONTACTED], true))
                    ->action(fn (IncompleteOrder $r) => $r->update(['status' => IncompleteOrder::IGNORED])),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('ignore')->icon('heroicon-o-x-mark')
                    ->action(fn (Collection $records) => $records->each->update(['status' => IncompleteOrder::IGNORED])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncompleteOrders::route('/'),
        ];
    }
}
