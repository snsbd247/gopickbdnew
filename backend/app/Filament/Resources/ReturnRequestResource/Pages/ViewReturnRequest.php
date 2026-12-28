<?php

namespace App\Filament\Resources\ReturnRequestResource\Pages;

use App\Filament\Resources\ReturnRequestResource;
use App\Models\Account;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use App\Models\Warehouse;
use App\Services\Inventory\StockService;
use App\Services\Returns\ReturnService;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Throwable;

/** একটা রিটার্নের পাতা: তথ্য, ছবি, আইটেম — আর ধাপের বাটন (অনুমোদন → গ্রহণ + QC → টাকা ফেরত) */
class ViewReturnRequest extends Page
{
    use InteractsWithRecord;

    protected static string $resource = ReturnRequestResource::class;
    protected static string $view = 'filament.pages.return-view';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Return '.$this->record->return_no;
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn(app(ReturnService::class));
            $this->record->refresh();
            Notification::make()->title($ok)->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        /** @var ReturnRequest $r */
        $r = $this->record;

        return [
            Action::make('back')->label('All returns')->color('gray')->url(ReturnRequestResource::getUrl()),
            Action::make('approve')->label('Approve')->icon('heroicon-o-check')->color('success')
                ->visible(fn () => $r->status === 'requested')->requiresConfirmation()
                ->action(fn () => $this->run(fn ($s) => $s->approve($this->record, auth()->user()), 'Approved — waiting for the parcel')),
            Action::make('reject')->label('Reject')->icon('heroicon-o-x-mark')->color('danger')
                ->visible(fn () => in_array($r->status, ['requested', 'approved'], true))
                ->form([Forms\Components\Textarea::make('note')->label('Reason (customer can see the status)')->rows(2)])
                ->action(fn (array $data) => $this->run(fn ($s) => $s->reject($this->record, $data['note'] ?? null, auth()->user()), 'Return rejected')),
            Action::make('receive')->label('Receive & check items')->icon('heroicon-o-inbox-arrow-down')->color('primary')
                ->visible(fn () => in_array($r->status, ['requested', 'approved'], true))
                ->modalDescription('Choose what happens to each item. Good items go back to stock now.')
                ->form(fn () => array_merge([
                    Forms\Components\Select::make('warehouse_id')->label('Receive into')->options(Warehouse::options())->required()
                        ->default(app(StockService::class)->currentWarehouse()->id),
                ], $this->record->items->map(fn (ReturnItem $i) => Forms\Components\Select::make('cond_'.$i->id)
                    ->label($i->product_name.' × '.$i->qty)->required()->default('restock')
                    ->options(collect(ReturnItem::CONDITIONS)->except('pending')->all()))->all()))
                ->action(function (array $data) {
                    $conds = $this->record->items->mapWithKeys(fn ($i) => [$i->id => $data['cond_'.$i->id] ?? 'restock'])->all();
                    $this->run(fn ($s) => $s->receive($this->record, (int) $data['warehouse_id'], $conds, auth()->user()), 'Received — items checked');
                }),
            Action::make('complete')->label('Refund & complete')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn () => $r->status === 'received')
                ->form(fn () => [
                    Forms\Components\Select::make('method')->label('Refund by')->required()->live()->default(fn () => $this->record->order?->isCounterSale() ? 'cash' : 'bkash')
                        ->options(collect(ReturnRequest::REFUND_METHODS)->when(! \App\Support\Modules::enabled('wallet'), fn ($c) => $c->except('wallet'))->all()),
                    Forms\Components\TextInput::make('amount')->numeric()->minValue(0)->prefix('৳')->default(\App\Services\Returns\ReturnService::suggestedRefund($this->record))
                        ->visible(fn (Forms\Get $get) => ! in_array($get('method'), ['none', 'exchange'], true))
                        ->helperText('Items value '.number_format($this->record->creditValue(), 2).' after discount. The customer has paid '.number_format(\App\Services\Returns\ReturnService::receivedFor($this->record), 2).'.'),
                    Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => Account::cashBankOptions())
                        ->visible(fn (Forms\Get $get) => in_array($get('method'), ['cash', 'bkash', 'bank'], true) && \App\Support\Modules::enabled('accounting'))
                        ->placeholder('Same as method'),
                    Forms\Components\Select::make('pos_session_id')->label('Taken from the drawer of')
                        ->options(fn () => \App\Models\PosSession::with(['terminal', 'user'])->whereNull('closed_at')->latest('id')->get()
                            ->mapWithKeys(fn ($s) => [$s->id => ($s->terminal?->name ?? 'Counter').' — '.($s->user?->name ?? '')])->all())
                        ->default(fn () => app(\App\Services\Pos\PosService::class)->currentSession(auth()->user())?->id)
                        ->visible(fn (Forms\Get $get) => $get('method') === 'cash' && \App\Support\Modules::enabled('pos'))
                        ->placeholder('Not from a POS drawer')->helperText('The shift then expects this much less cash.'),
                    Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100)
                        ->visible(fn (Forms\Get $get) => ! in_array($get('method'), ['none', 'exchange', 'wallet'], true)),
                    Forms\Components\TextInput::make('exchange_order_no')->label('New order no. (exchange)')
                        ->visible(fn (Forms\Get $get) => $get('method') === 'exchange')
                        ->helperText('Create the replacement as a manual order first, then enter its number.'),
                ])
                ->action(function (array $data) {
                    $ex = ! empty($data['exchange_order_no']) ? \App\Models\Order::where('order_no', trim($data['exchange_order_no']))->value('id') : null;
                    $this->run(fn ($s) => $s->complete($this->record, $data['method'], (float) ($data['amount'] ?? 0),
                        ! empty($data['account_id']) ? (int) $data['account_id'] : null, $data['reference'] ?? null, $ex,
                        ! empty($data['pos_session_id']) ? (int) $data['pos_session_id'] : null), 'Return completed');
                }),
            Action::make('cancel')->label('Cancel')->color('gray')->visible(fn () => in_array($r->status, ['requested', 'approved'], true))->requiresConfirmation()
                ->action(fn () => $this->run(fn ($s) => $s->cancel($this->record), 'Return cancelled')),
        ];
    }
}
