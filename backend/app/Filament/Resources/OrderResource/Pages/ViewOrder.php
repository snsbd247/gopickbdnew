<?php

namespace App\Filament\Resources\OrderResource\Pages;

use App\Filament\Resources\OrderResource;
use App\Filament\Support\CourierActions;
use App\Filament\Support\LogCallAction;
use App\Jobs\RunFraudCheck;
use App\Jobs\SendCustomSms;
use App\Models\Order;
use App\Services\Fraud\FraudCheckService;
use App\Services\Order\OrderStatusService;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\IconPosition;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/** Order Details — মালিকের স্যাম্পল (design/Order Details Page UI.png, UI.md §৩.খ) */
class ViewOrder extends ViewRecord
{
    protected static string $resource = OrderResource::class;
    protected static string $view = 'filament.resources.order-resource.pages.view-order';

    /** টেস্ট মোড: অটো কলে কাস্টমার কী চাপলেন, তা নকল করা (আসল কল নয়) */
    public function simulateAutoCall(int $id, string $digit): void
    {
        $svc = app(\App\Services\AutoCall\AutoCallService::class);
        abort_unless($svc->testMode() && \App\Support\Permissions::can('orders', 'edit'), 403);
        $c = \App\Models\AutoCall::where('order_id', $this->record->id)->whereKey($id)->firstOrFail();
        $svc->result($c, $digit === 'none' ? 'no_answer' : 'answered', $digit === 'none' ? null : $digit);
        $this->record->refresh();
        Notification::make()->title('Test result saved')->success()->send();
    }

    public function mount(int|string $record): void
    {
        parent::mount($record);
        $this->autoFraudCheck();
    }

    /**
     * Customer Information-এ ফ্রড তথ্য নিজে থেকে (মালিকের নির্দেশ 2026-12-12):
     * চেক না থাকলে — ক্যাশ থাকলে সাথে সাথে লাগায়, নইলে queue-তে চেক (১০ মিনিটে একবার), শুধু তথ্য, অ্যাকশন নয়।
     */
    private function autoFraudCheck(): void
    {
        $o = $this->record;
        $fraud = app(FraudCheckService::class);
        if ($o->fraud_check_id || ! $o->phone || ! $fraud->enabled()) {
            return;
        }
        if ($fraud->cached($o->phone)) {
            $fraud->attach($o);
            $o->refresh();

            return;
        }
        if (Cache::add('fraud-view:'.$o->id, 1, now()->addMinutes(10))) {
            RunFraudCheck::dispatch($o->id, false);
        }
    }

    /** স্বাভাবিক ধাপ (স্টেপার আর "Mark as …") */
    public const FLOW = [Order::PENDING, Order::CONFIRMED, Order::SHIPPED, Order::PROCESSING, Order::DELIVERED];

    public function getHeading(): string
    {
        return 'Order Details';
    }

    public function getBreadcrumb(): string
    {
        return 'Order Details';
    }

    public function getBreadcrumbs(): array
    {
        return [OrderResource::getUrl() => 'Orders', 'Order Details'];
    }

    protected function applyStatus(string $to, ?string $note = null): void
    {
        try {
            app(OrderStatusService::class)->change($this->record, $to, $note, auth()->user());
            $this->record->refresh();
            Notification::make()->title($this->record->order_no.' → '.Order::STATUSES[$to])->success()->send();
        } catch (InvalidArgumentException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    /** পরের স্বাভাবিক ধাপ (Pending → Confirmed → Shipped → Processing → Delivered) */
    public function nextStatus(): ?string
    {
        $allowed = $this->record->allowedNextStatuses();
        $i = array_search($this->record->status, self::FLOW, true);
        if ($this->record->status === Order::ON_HOLD) {
            return in_array(Order::CONFIRMED, $allowed, true) ? Order::CONFIRMED : null;
        }
        if ($i === false || ! isset(self::FLOW[$i + 1])) {
            return null;
        }
        $next = self::FLOW[$i + 1];

        return in_array($next, $allowed, true) ? $next : null;
    }

    protected function getHeaderActions(): array
    {
        $statusActions = collect(Order::STATUSES)->map(fn ($label, $status) => Actions\Action::make('status_'.$status)
            ->label($label)
            ->visible(fn () => in_array($status, $this->record->allowedNextStatuses(), true))
            ->requiresConfirmation()
            ->modalHeading('Change status to '.$label.'?')
            ->form([Forms\Components\Textarea::make('note')->rows(2)->maxLength(500)])
            ->action(fn (array $data) => $this->applyStatus($status, $data['note'] ?? null)))->values()->all();

        // ভুল করে Delivered হলে উল্টানো (v1.18.0) — শুধু Super Admin / Manager, কারণ বাধ্যতামূলক
        $statusActions[] = Actions\Action::make('undoDelivery')->label('Undo delivery')->icon('heroicon-o-arrow-uturn-left')->color('danger')
            ->visible(fn () => in_array($this->record->status, [Order::DELIVERED, Order::PARTIAL_DELIVERED], true)
                && auth()->user()?->hasAnyRole([\App\Models\User::ROLE_SUPER_ADMIN, \App\Models\User::ROLE_MANAGER]))
            ->modalHeading('Undo delivery?')
            ->modalDescription('Use this only if the order was marked Delivered by mistake. Customer delivered count, the accounting entry, cashback and vendor earning for this delivery are reversed. No message is sent to the customer.')
            ->form([
                Forms\Components\ToggleButtons::make('to')->label('Move back to')->inline()->required()
                    ->options([Order::SHIPPED => 'Shipped (with courier)', Order::CONFIRMED => 'Confirmed (send again)'])
                    ->default(fn () => $this->record->shipments()->exists() ? Order::SHIPPED : Order::CONFIRMED),
                Forms\Components\Textarea::make('reason')->label('Why?')->required()->rows(2)->maxLength(300),
            ])
            ->action(function (array $data) {
                try {
                    app(\App\Services\Order\OrderStatusService::class)->undoDelivery($this->record, $data['to'], $data['reason'], auth()->user());
                    \Filament\Notifications\Notification::make()->title('Delivery undone — order is '.Order::STATUSES[$data['to']].' now')->success()->send();
                } catch (\InvalidArgumentException $e) {
                    \Filament\Notifications\Notification::make()->title($e->getMessage())->danger()->persistent()->send();
                }
                $this->record->refresh();
            });

        return [
            // POS বিক্রি: থার্মাল রসিদ আবার প্রিন্ট (plan.md §১৪.ঘ)
            Actions\Action::make('printReceipt')->label('Print POS receipt')->icon('heroicon-o-receipt-percent')->color('gray')
                ->visible(fn () => $this->record->source === Order::SOURCE_POS && \App\Services\Pos\PosService::on())
                ->url(fn () => route('admin.pos.receipt', $this->record))->openUrlInNewTab(),
            Actions\Action::make('printInvoice')->label('Print Invoice')->icon('heroicon-o-printer')->color('gray')
                ->url(fn () => route('admin.invoices', ['ids' => $this->record->id]))->openUrlInNewTab(),
            Actions\Action::make('mushak63')->label('Mushak 6.3 (tax invoice)')->icon('heroicon-o-document-text')->color('gray')
                ->visible(fn () => \App\Services\Vat\Mushak::on())
                ->url(fn () => route('admin.print', ['type' => 'mushak63', 'id' => $this->record->id]))->openUrlInNewTab(),
            Actions\Action::make('printSlip')->label('Print Packing Slip')->icon('heroicon-o-cube')->color('gray')
                ->url(fn () => route('admin.invoices', ['ids' => $this->record->id, 'slip' => 1]))->openUrlInNewTab(),
            Actions\EditAction::make()->label('Edit Order')->icon('heroicon-o-pencil')->color('gray'),
            // একই কাস্টমার + পণ্য দিয়ে নতুন অর্ডার (v1.18.0) — New Order পেজে আগে থেকে পূরণ
            Actions\Action::make('reorder')->label('Reorder')->icon('heroicon-o-arrow-path')->color('gray')
                ->visible(fn () => OrderResource::canCreate() && $this->record->source !== Order::SOURCE_POS)
                ->url(fn () => OrderResource::getUrl('create', ['reorder' => $this->record->id])),
            Actions\ActionGroup::make($statusActions)
                ->label('Update Status')->button()->color('primary')
                ->icon('heroicon-m-chevron-down')->iconPosition(IconPosition::After)
                ->visible(fn () => $this->record->allowedNextStatuses() !== []),
        ];
    }

    // ---- পেজের ভেতরের বাটনগুলোর অ্যাকশন (blade থেকে mountAction) ----

    /** অর্ডার কার্ডের স্ট্যাটাস সিলেক্ট: mountAction('setStatus', { status }) */
    public function setStatusAction(): Actions\Action
    {
        return Actions\Action::make('setStatus')
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments) => 'Change status to '.(Order::STATUSES[$arguments['status'] ?? ''] ?? '?').'?')
            ->form([Forms\Components\Textarea::make('note')->rows(2)->maxLength(500)])
            ->action(fn (array $arguments, array $data) => $this->applyStatus((string) ($arguments['status'] ?? ''), $data['note'] ?? null));
    }

    public function markNextAction(): Actions\Action
    {
        return Actions\Action::make('markNext')
            ->requiresConfirmation()
            ->modalHeading(fn () => 'Mark as '.(Order::STATUSES[$this->nextStatus() ?? ''] ?? '').'?')
            ->disabled(fn () => $this->nextStatus() === null)
            ->action(fn () => $this->nextStatus() && $this->applyStatus($this->nextStatus()));
    }

    public function cancelOrderAction(): Actions\Action
    {
        return Actions\Action::make('cancelOrder')->color('danger')
            ->requiresConfirmation()->modalHeading('Cancel this order?')
            ->modalDescription('Stock goes back. The customer gets a cancellation message (if turned on in settings).')
            ->form([Forms\Components\Textarea::make('note')->label('Reason')->required()->rows(2)->maxLength(500)])
            ->action(fn (array $data) => $this->applyStatus(Order::CANCELLED, $data['note']));
    }

    /** সিরিয়াল নম্বর বসানো (মডিউল serials): প্যাকিংয়ের সময় প্রতিটা পিস স্ক্যান — কুরিয়ারে পাঠানোর আগে লাগবে */
    public function assignSerialsAction(): Actions\Action
    {
        $items = fn () => $this->record->items()->get()->filter(fn ($it) => \App\Services\Serial\Serials::tracked($it->product_id))->values();

        return Actions\Action::make('assignSerials')->modalHeading('Serial numbers')->modalSubmitActionLabel('Save')
            ->modalDescription('Scan the serial number on each box (one per line). Needed before sending to the courier.')
            ->visible(fn () => \App\Services\Serial\Serials::on() && \App\Support\Permissions::can('orders', 'edit'))
            ->fillForm(fn () => $items()->mapWithKeys(fn ($it) => ['i'.$it->id => \App\Services\Serial\Serials::assignedTo($it)->pluck('serial')->implode("\n")])->all())
            ->form(fn () => $items()->map(fn ($it) => Forms\Components\Textarea::make('i'.$it->id)
                ->label($it->product_name.($it->variant_label ? ' ('.$it->variant_label.')' : '').' × '.$it->qtyLabel())->rows(max(2, min(8, (int) $it->qty)))
                ->placeholder('Scan '.(int) $it->qty.' serial number(s)')
                ->helperText(fn () => 'In stock: '.\App\Models\ProductSerial::where('product_id', $it->product_id)
                    ->when($it->product_variant_id, fn ($q) => $q->where('product_variant_id', $it->product_variant_id))
                    ->where('status', \App\Models\ProductSerial::IN_STOCK)->limit(6)->pluck('serial')->implode(', ').' …'))->all())
            ->action(function (array $data) use ($items) {
                $svc = app(\App\Services\Serial\Serials::class);
                try {
                    \Illuminate\Support\Facades\DB::transaction(function () use ($items, $data, $svc) {
                        foreach ($items() as $it) {
                            $svc->assign($it, \App\Services\Serial\Serials::parse($data['i'.$it->id] ?? ''), auth()->user(), $this->record->warehouse_id ?: null);
                        }
                    });
                } catch (\RuntimeException $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                $miss = \App\Services\Serial\Serials::missing($this->record);
                Notification::make()->title($miss ? 'Saved — still missing: '.$miss : 'Serial numbers saved')->{$miss ? 'warning' : 'success'}()->send();
            });
    }

    public function addNoteAction(): Actions\Action
    {
        return Actions\Action::make('addNote')->modalHeading('Add note (staff only)')
            ->form([Forms\Components\Textarea::make('note')->required()->rows(3)->maxLength(1000)])
            ->action(function (array $data) {
                $line = now()->format('d M, h:i A').' · '.(auth()->user()?->name ?? 'Staff').': '.trim($data['note']);
                $this->record->update(['admin_note' => trim(($this->record->admin_note ? $this->record->admin_note."\n" : '').$line)]);
                Notification::make()->title('Note added')->success()->send();
            });
    }

    public function sendSmsAction(): Actions\Action
    {
        return Actions\Action::make('sendSms')->modalHeading(fn () => 'Send SMS to '.$this->record->phone)
            ->modalSubmitActionLabel('Send')
            ->form([Forms\Components\Textarea::make('message')->required()->rows(4)->maxLength(480)
                ->default(fn () => 'Dear '.$this->record->name.', your order '.$this->record->order_no.' — ')])
            ->action(function (array $data) {
                if ($this->record->isDemo()) {
                    Notification::make()->title('Demo order — SMS is not sent to demo customers.')->warning()->send();

                    return;
                }
                SendCustomSms::dispatch($this->record->id, $data['message']);
                Notification::make()->title('SMS queued')->body('Sends within a few seconds — see Message log.')->success()->send();
            });
    }

    /** আগের "Change status" অ্যাকশন (ফর্মে স্ট্যাটাস বাছাই) — পুরনো লিংক/টেস্টের জন্য */
    public function changeStatusAction(): Actions\Action
    {
        return \App\Filament\Support\ChangeStatusAction::page();
    }

    public function sendCourierAction(): Actions\Action
    {
        return CourierActions::sendPage();
    }

    public function logCallAction(): Actions\Action
    {
        return LogCallAction::page();
    }

    public function fraudCheckAction(): Actions\Action
    {
        return CourierActions::fraudPage();
    }

    public function refundAction(): Actions\Action
    {
        // বিকাশ: API দিয়ে টাকা ফেরত। SSLCommerz/Nagad: ওদের প্যানেল থেকে ফেরত দিয়ে এখানে রেফারেন্স লিখে রাখা
        return Actions\Action::make('refund')->label('Refund')->color('danger')
            ->visible(fn () => auth()->user()?->isSuperAdmin() && $this->record->payments()->where('status', 'completed')->exists())
            ->requiresConfirmation()
            ->form([
                Forms\Components\Select::make('payment_id')->label('Payment')->required()
                    ->options(fn () => $this->record->payments()->where('status', 'completed')->get()
                        ->mapWithKeys(fn ($p) => [$p->id => \App\Services\Payment\OnlinePayments::label($p->method).' · ৳'.number_format((float) $p->amount).' · '.$p->trx_id]))
                    ->live(),
                Forms\Components\Placeholder::make('gateway_note')->hiddenLabel()
                    ->visible(fn (Forms\Get $get) => $get('payment_id') && $this->record->payments()->whereKey($get('payment_id'))->value('method') !== 'bkash_pgw')
                    ->content('Send the money back from your SSLCommerz / Nagad merchant panel first, then write its refund reference here. This only records it.'),
                Forms\Components\TextInput::make('reason')->label(fn (Forms\Get $get) => $get('payment_id') && $this->record->payments()->whereKey($get('payment_id'))->value('method') !== 'bkash_pgw' ? 'Refund reference / note' : 'Reason')
                    ->required()->maxLength(200),
            ])
            ->action(function (array $data) {
                try {
                    $p = $this->record->payments()->findOrFail($data['payment_id']);
                    $p->method === 'bkash_pgw'
                        ? app(\App\Services\Payment\BkashPaymentService::class)->refund($p, $data['reason'], auth()->id())
                        : app(\App\Services\Payment\OnlinePayments::class)->markRefunded($p, $data['reason'], auth()->id());
                    Notification::make()->title('Refunded')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
