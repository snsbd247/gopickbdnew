<?php

namespace App\Filament\Support;

use App\Models\Purchase;
use App\Services\Inventory\PurchaseReturnService;
use Filament\Forms;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Throwable;

/** "Return to supplier" বাটন (v1.36.0) — পারচেজের তালিকা আর সাপ্লায়ার প্রোফাইলে */
class PurchaseReturnAction
{
    public static function make(string $class, ?callable $record = null)
    {
        $get = fn ($r) => $record ? $record() : $r;

        return $class::make('returnToSupplier')->label('Return to supplier')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->tooltip('Return goods to supplier')
            ->visible(fn ($record = null) => PartyPayment::canPaySupplier() && ($p = $get($record)) instanceof Purchase
                && $p->status === Purchase::RECEIVED && app(PurchaseReturnService::class)->returnable($p) !== [])
            ->modalHeading(fn ($record = null) => 'Return goods — '.$get($record)->purchase_no)
            ->modalDescription('Stock goes out and the supplier due goes down by the purchase price.')
            ->modalSubmitActionLabel('Save return')->modalWidth('2xl')
            ->form(function ($record = null) use ($get) {
                $p = $get($record);
                $svc = app(PurchaseReturnService::class);
                $items = $p->items()->get()->keyBy('id');
                $fields = [];
                foreach ($svc->returnable($p) as $id => $left) {
                    $item = $items[$id];
                    $serials = $svc->serialOptions($p, $item);
                    $fields[] = Forms\Components\Fieldset::make($item->description)->columns(2)->schema(array_filter([
                        Forms\Components\TextInput::make('qty_'.$id)->label('Qty to return')->numeric()->minValue(0)->maxValue($left)->default(0)
                            ->helperText('Up to '.\App\Support\Qty::fmt($left).' · '.Ui::money($item->unit_cost).' each')->live(onBlur: true),
                        $serials ? Forms\Components\Select::make('serials_'.$id)->label('Serial numbers')->multiple()->options($serials)->searchable()
                            ->helperText('Pick the same number of pieces.') : null,
                    ]));
                }

                return [
                    ...$fields,
                    Forms\Components\TextInput::make('reason')->label('Reason')->maxLength(255)->placeholder('Damaged, wrong item, extra stock...'),
                    Forms\Components\Grid::make(2)->schema([
                        Forms\Components\DatePicker::make('date')->label('Date')->default(now())->required()->native(false),
                        Forms\Components\Select::make('refund_account_id')->label('If already paid, money back into')
                            ->options(fn () => \App\Models\Account::cashBankOptions())->default(fn () => array_key_first(\App\Models\Account::cashBankOptions()))
                            ->native(false)->helperText('Used only when the return is more than the purchase due ('.Ui::money($p->due()).').'),
                    ]),
                ];
            })
            ->action(function (array $data, $record = null) use ($get) {
                $p = $get($record);
                $lines = [];
                foreach ($data as $k => $v) {
                    if (str_starts_with($k, 'qty_') && (float) $v > 0) {
                        $id = (int) substr($k, 4);
                        $lines[] = ['purchase_item_id' => $id, 'qty' => (float) $v, 'serials' => $data['serials_'.$id] ?? []];
                    }
                }
                try {
                    $r = app(PurchaseReturnService::class)->create($p, $lines, $data['reason'] ?? null,
                        ! empty($data['refund_account_id']) ? (int) $data['refund_account_id'] : null, auth()->user(), $data['date'] ?? null);
                    Notification::make()->title('Return '.$r->return_no.' saved')->success()->persistent()
                        ->body('Value '.Ui::money($r->amount).((float) $r->refund_amount > 0 ? ' · money back '.Ui::money($r->refund_amount) : ''))
                        ->actions([NotificationAction::make('print')->label('Print')->button()
                            ->url(route('admin.purchase-returns.print', ['id' => $r->id]), shouldOpenInNewTab: true)])
                        ->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
