<?php

namespace App\Filament\Resources;

use App\Filament\Resources\OrderCancellationResource\Pages;
use App\Filament\Support\Ui;
use App\Jobs\SendCustomSms;
use App\Models\OrderCancellation;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;

/** কাস্টমার নিজে বাতিল করা অর্ডার: কারণ, আর পরে কল/SMS/WhatsApp-এর লগ (তারিখ অনুযায়ী) */
class OrderCancellationResource extends Resource
{
    protected static ?string $model = OrderCancellation::class;
    protected static ?string $navigationIcon = 'heroicon-o-x-circle';
    protected static ?string $navigationLabel = 'Cancellations';
    protected static ?string $modelLabel = 'cancellation';
    protected static ?string $slug = 'order-cancellations';

    public static function canCreate(): bool
    {
        return false;
    }

    public const TONES = ['new' => 'red', 'contacted' => 'blue', 'recovered' => 'green', 'closed' => 'gray'];

    /** একটা যোগাযোগ লগে যোগ করা + স্ট্যাটাস বদল */
    public static function logContact(OrderCancellation $r, string $method, ?string $note, ?string $followUp = null): void
    {
        $contacts = $r->contacts ?? [];
        $contacts[] = ['at' => now()->toIso8601String(), 'by' => auth()->user()?->name, 'method' => $method, 'note' => $note];
        $r->update([
            'contacts' => $contacts,
            'last_contacted_at' => now(),
            'follow_up' => $followUp ?: ($r->follow_up === 'new' ? 'contacted' : $r->follow_up),
        ]);
    }

    public static function historyHtml(OrderCancellation $r): HtmlString
    {
        $rows = collect($r->contacts ?? [])->reverse()->map(fn ($c) => '<li style="padding:6px 0;border-bottom:1px solid #eee"><b>'.e(OrderCancellation::METHODS[$c['method']] ?? $c['method']).'</b> · '
            .e(\Illuminate\Support\Carbon::parse($c['at'])->format('M j, Y h:i A')).' · '.e($c['by'] ?? '—')
            .($c['note'] ? '<br>'.nl2br(e($c['note'])) : '').'</li>')->implode('');

        return new HtmlString($rows ? '<ul>'.$rows.'</ul>' : '<span style="color:#888">No contact logged yet.</span>');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('order:id,order_no,name,phone,total,source,created_at'))
            ->columns([
                Tables\Columns\TextColumn::make('created_at')->label('Cancelled')->sortable()->html()
                    ->formatStateUsing(fn ($state, OrderCancellation $r) => new HtmlString(e($r->created_at->format('M j, Y')).'<span class="nr-sub-line muted">'.e($r->created_at->format('h:i A')).'</span>')),
                Tables\Columns\TextColumn::make('order.order_no')->label('Order')->formatStateUsing(fn ($state) => '#'.$state)
                    ->description(fn (OrderCancellation $r) => Ui::money($r->order?->total))->extraAttributes(['class' => 'nr-col-id'])
                    ->url(fn (OrderCancellation $r) => OrderResource::getUrl('view', ['record' => $r->order_id])),
                Tables\Columns\TextColumn::make('order.name')->label('Customer')
                    ->description(fn (OrderCancellation $r) => $r->order?->phone)
                    ->url(fn (OrderCancellation $r) => $r->order?->phone ? 'tel:'.$r->order->phone : null),
                Tables\Columns\TextColumn::make('reason')->wrap()->html()
                    ->formatStateUsing(fn ($state, OrderCancellation $r) => new HtmlString(e($r->reasonLabel()).($r->note ? '<span class="nr-sub-line muted">'.e(\Illuminate\Support\Str::limit($r->note, 80)).'</span>' : ''))),
                Tables\Columns\TextColumn::make('channel')->label('From')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => Ui::pill($state === 'account' ? 'Account' : 'Guest', $state === 'account' ? 'blue' : 'gray')),
                Tables\Columns\TextColumn::make('follow_up')->label('Follow-up')->alignCenter()->html()
                    ->formatStateUsing(fn ($state) => Ui::pill(OrderCancellation::FOLLOW_UP[$state] ?? $state, self::TONES[$state] ?? 'gray')),
                Tables\Columns\TextColumn::make('last_contacted_at')->label('Last contact')->sortable()->placeholder('—')
                    ->formatStateUsing(fn ($state, OrderCancellation $r) => $r->last_contacted_at?->format('M j, h:i A').' · '.(OrderCancellation::METHODS[collect($r->contacts)->last()['method'] ?? ''] ?? '')),
            ])
            ->actions([
                Tables\Actions\Action::make('call')->iconButton()->icon('heroicon-o-phone')->color('gray')->tooltip('Call')
                    ->url(fn (OrderCancellation $r) => $r->order?->phone ? 'tel:'.$r->order->phone : null),
                Tables\Actions\Action::make('log')->iconButton()->icon('heroicon-o-chat-bubble-left-ellipsis')->color('gray')->tooltip('Log contact')
                    ->authorize(fn (OrderCancellation $r) => static::canEdit($r))
                    ->modalHeading('Log contact')
                    ->form(fn (OrderCancellation $r) => [
                        Forms\Components\Placeholder::make('history')->label('Contact history')->content(self::historyHtml($r)),
                        Forms\Components\Radio::make('method')->options(OrderCancellation::METHODS)->inline()->default('call')->required(),
                        Forms\Components\Textarea::make('note')->label('What happened?')->rows(2)->maxLength(1000),
                        Forms\Components\Select::make('follow_up')->label('Follow-up status')->options(OrderCancellation::FOLLOW_UP)->default($r->follow_up === 'new' ? 'contacted' : $r->follow_up)->required(),
                    ])
                    ->action(fn (OrderCancellation $r, array $data) => self::logContact($r, $data['method'], $data['note'] ?? null, $data['follow_up'])),
                Tables\Actions\Action::make('sms')->iconButton()->icon('heroicon-o-envelope')->color('gray')->tooltip('Send SMS')
                    ->authorize(fn (OrderCancellation $r) => static::canEdit($r))
                    ->form([Forms\Components\Textarea::make('message')->required()->rows(3)->maxLength(480)])
                    ->action(function (OrderCancellation $r, array $data) {
                        SendCustomSms::dispatch($r->order_id, $data['message']);
                        self::logContact($r, 'sms', $data['message']);
                        Notification::make()->title('SMS queued')->success()->send();
                    }),
                Tables\Actions\Action::make('wa')->iconButton()->icon('heroicon-o-chat-bubble-oval-left')->color('gray')->tooltip('WhatsApp')
                    ->url(fn (OrderCancellation $r) => $r->order?->phone ? 'https://wa.me/88'.$r->order->phone : null, true),
            ], position: Tables\Enums\ActionsPosition::AfterColumns);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListOrderCancellations::route('/')];
    }
}
