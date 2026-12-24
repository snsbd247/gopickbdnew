<?php

namespace App\Filament\Resources;

use App\Filament\Resources\IncompleteOrderResource\Pages;
use App\Jobs\SendCartSms;
use App\Models\IncompleteOrder;
use App\Models\MessageTemplate;
use App\Services\Sms\SmsManager;
use App\Services\Settings\SettingsRepository;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use App\Filament\Support\Ui;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as BaseCollection;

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
            ->modifyQueryUsing(fn ($query) => $query->with('landingPage:id,slug')->withSmsInfo())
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
                    // নিচে SMS-এর চিহ্ন (মালিক 2026-12-24): সবুজ = গেছে (তারিখ, কয়বার), লাল = যায়নি (কারণ টুলটিপে)
                    ->formatStateUsing(function ($state, IncompleteOrder $r) use ($statusTone) {
                        $sms = '';
                        if ((int) $r->sms_sent > 0) {
                            $sms = '<span class="nr-pill" style="background:#dcfce7;color:#166534;margin-top:4px" title="SMS sent '.(int) $r->sms_sent.' time(s)">✓ SMS '
                                .e(\Illuminate\Support\Carbon::parse($r->sms_last_at)->format('j M')).((int) $r->sms_sent > 1 ? ' ×'.(int) $r->sms_sent : '').'</span>';
                        } elseif ((int) $r->sms_failed > 0) {
                            $sms = '<span class="nr-pill" style="background:#fee2e2;color:#991b1b;margin-top:4px" title="'.e(\Illuminate\Support\Str::limit((string) $r->sms_last_error, 150)).'">✕ SMS failed</span>';
                        }

                        return new \Illuminate\Support\HtmlString('<div style="display:flex;flex-direction:column;align-items:center">'.Ui::pill(ucfirst($state), $statusTone[$state] ?? 'gray').$sms.'</div>');
                    }),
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
                Tables\Actions\Action::make('sms')->label('Send SMS')->iconButton()->icon('heroicon-o-envelope')->color('info')->tooltip('Send SMS')
                    ->visible(fn (IncompleteOrder $r) => $r->status !== IncompleteOrder::CONVERTED)
                    ->modalHeading(fn (IncompleteOrder $r) => 'Send SMS to '.$r->phone)->modalSubmitActionLabel('Send SMS')->modalWidth('lg')
                    ->form(fn (IncompleteOrder $record) => self::smsForm(new Collection([$record])))
                    ->action(fn (IncompleteOrder $record, array $data) => self::sendSms(new Collection([$record]), (string) $data['message'])),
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
                Tables\Actions\BulkAction::make('sendSms')->label('Send SMS')->icon('heroicon-o-envelope')->color('info')
                    ->modalHeading('Send SMS to selected customers')->modalSubmitActionLabel('Send SMS')->modalWidth('lg')
                    ->form(fn (Collection $records) => self::smsForm($records))
                    ->action(fn (Collection $records, array $data) => self::sendSms($records, (string) $data['message']))
                    ->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkAction::make('ignore')->label('Ignore')->icon('heroicon-o-x-mark')
                    ->action(fn (Collection $records) => $records->each->update(['status' => IncompleteOrder::IGNORED]))->deselectRecordsAfterCompletion(),
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    /**
     * কাকে SMS যাবে: অর্ডার হয়ে যায়নি (Converted নয়), ডেমো নয়, একই নম্বরে একবারই (নতুনটা ধরে)।
     *
     * @return array{0: BaseCollection<int, IncompleteOrder>, 1: array{ordered:int, repeated:int, demo:int}}
     */
    public static function smsTargets(Collection $records): array
    {
        $open = $records->filter(fn (IncompleteOrder $r) => $r->status !== IncompleteOrder::CONVERTED);
        $demoIds = $open->isEmpty() ? [] : \Illuminate\Support\Facades\DB::table('demo_records')   // এক কোয়েরিতে, প্রতি সারিতে নয়
            ->where('record_type', (new IncompleteOrder)->getMorphClass())->whereIn('record_id', $open->modelKeys())->pluck('record_id')->all();
        $real = $open->reject(fn (IncompleteOrder $r) => in_array($r->getKey(), $demoIds));
        $targets = $real->sortByDesc('updated_at')->unique('phone')->values();

        return [$targets, [
            'ordered' => $records->count() - $open->count(),
            'demo' => $open->count() - $real->count(),
            'repeated' => $real->count() - $targets->count(),
        ]];
    }

    private static function skipText(array $skip): string
    {
        $parts = array_filter([
            $skip['ordered'] ? $skip['ordered'].' already ordered' : null,
            $skip['repeated'] ? $skip['repeated'].' repeated number'.($skip['repeated'] > 1 ? 's' : '') : null,
            $skip['demo'] ? $skip['demo'].' demo' : null,
        ]);

        return $parts ? 'Skipped: '.implode(', ', $parts).'.' : '';
    }

    /** একজন বা অনেকজন — একই ফর্ম: মেসেজ (টেমপ্লেট থেকে), প্রথম জনের জন্য প্রিভিউ, অক্ষর আর SMS সংখ্যা */
    public static function smsForm(Collection $records): array
    {
        [$targets, $skip] = self::smsTargets($records);
        // প্রিভিউ: যে পাবে তার জন্য; কেউ না পেলে (ডেমো) তবু প্রথম জনের জন্য — লেখা কেমন হবে দেখা যায়
        $first = $targets->first() ?? $records->first(fn (IncompleteOrder $r) => $r->status !== IncompleteOrder::CONVERTED);

        return [
            Forms\Components\Placeholder::make('recipients')->label('Recipients')
                ->visible($records->count() > 1 && $targets->isNotEmpty())
                ->content(trim($targets->count().' customer'.($targets->count() === 1 ? '' : 's').' will get one SMS each. '.self::skipText($skip))),
            Forms\Components\Placeholder::make('notice')->hiddenLabel()
                ->visible($targets->isEmpty())
                ->content(new \Illuminate\Support\HtmlString('<span style="color:#b45309;font-weight:600">'.e($skip['demo']
                    ? 'Demo data — no SMS will be sent to '.($records->count() > 1 ? 'these customers' : 'this customer').'.'
                    : 'Already ordered — no SMS will be sent.').'</span>')),
            Forms\Components\Textarea::make('message')->required()->rows(4)->maxLength(480)->live(debounce: 500)
                ->default(MessageTemplate::abandonedCartText())
                ->helperText('{name} {product} {link} {site} are filled in for each customer. Change the default text in Message templates.'),
            Forms\Components\Placeholder::make('preview')->label(fn () => 'Preview'.($first ? ' · '.$first->phone : ''))
                ->content(function (Forms\Get $get) use ($first) {
                    if (! $first) {
                        return '—';
                    }
                    $text = MessageTemplate::render((string) $get('message'), $first->smsVars());
                    $n = SmsManager::parts($text);

                    return $text.' ('.mb_strlen($text).' characters · '.$n.' SMS'.(SmsManager::isPlain($text) ? '' : ' — Bangla or special letters cost more').')';
                }),
        ];
    }

    /** queue-তে পাঠায় (বাইরের API) — প্রতি জনের জন্য আলাদা job, ভেরিয়েবল বসানো লেখা */
    public static function sendSms(Collection $records, string $message): void
    {
        if (! app(SmsManager::class)->ready()) {
            Notification::make()->title('SMS is not set up')->body('Add an SMS gateway in Settings → Integrations first.')->danger()->send();

            return;
        }
        [$targets, $skip] = self::smsTargets($records);
        if ($targets->isEmpty()) {
            Notification::make()->title('No SMS sent')
                ->body($skip['demo'] && ! $skip['ordered'] ? 'Demo data — SMS is not sent to demo customers.' : 'These customers have already ordered.')
                ->warning()->send();

            return;
        }
        foreach ($targets as $cart) {
            SendCartSms::dispatch($cart->id, MessageTemplate::render($message, $cart->smsVars()), auth()->id());
        }
        Notification::make()->title('SMS queued for '.$targets->count().' customer'.($targets->count() === 1 ? '' : 's'))
            ->body(trim('Sends within a minute — see Message log. '.self::skipText($skip)))->success()->send();
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListIncompleteOrders::route('/'),
        ];
    }
}
