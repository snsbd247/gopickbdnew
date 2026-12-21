<?php

namespace App\Filament\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Supplier;
use App\Services\Payments\CustomerPayments;
use App\Services\Payments\SupplierPayments;
use App\Support\Permissions;
use Filament\Forms;
use Filament\Forms\Get;
use Filament\Notifications\Actions\Action as NotificationAction;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * টাকা নেয়া/দেয়ার বাটন (v1.36.0): ইনভয়েসে, কাস্টমার ধরে (পুরনো বিল আগে), সাপ্লায়ার ধরে।
 * Sales তালিকা, বিক্রির পাতা, কাস্টমার আর সাপ্লায়ারের প্রোফাইল — সব জায়গায় একই ফর্ম আর একই সার্ভিস।
 *
 * @template T of \Filament\Actions\Action|\Filament\Tables\Actions\Action
 */
class PartyPayment
{
    /** টাকা নেয়ার অনুমতি: Sales বা Due book-এ Edit */
    public static function canReceive(): bool
    {
        return Permissions::can('sales', 'edit') || Permissions::can('due_book', 'edit') || Permissions::can('customers', 'edit');
    }

    public static function canPaySupplier(): bool
    {
        return Permissions::can('purchases', 'edit') || Permissions::can('suppliers', 'edit');
    }

    private static function box(array $pairs, ?string $note = null): HtmlString
    {
        $cells = collect($pairs)->map(fn ($v, $k) => '<div><span>'.e($k).'</span><b'.(str_starts_with($k, 'Due') ? ' class="d"' : '').'>'.e($v).'</b></div>')->implode('');

        return new HtmlString('<div class="nr-paybox">'.$cells.'</div>'.($note ? '<p class="nr-paynote">'.e($note).'</p>' : '')
            .'<style>.nr-paybox{display:grid;grid-template-columns:repeat(auto-fit,minmax(110px,1fr));gap:.5rem}.nr-paybox div{border:1px solid #eadfe5;border-radius:.6rem;padding:.5rem .7rem}'
            .'.nr-paybox span{display:block;font-size:.72rem;color:#8a7480}.nr-paybox b{font-size:1rem}.nr-paybox b.d{color:#B3261E}.nr-paynote{font-size:.78rem;color:#6b5e66;margin:.4rem 0 0}'
            .'.nr-alloc{width:100%;border-collapse:collapse;font-size:.82rem}.nr-alloc th,.nr-alloc td{padding:.35rem .5rem;border-bottom:1px solid #f0e6eb;text-align:right}.nr-alloc th:first-child,.nr-alloc td:first-child{text-align:left}'
            .'.nr-alloc tr.full td{color:#1E7B46}.nr-alloc tr.part td{color:#9a5b00}.nr-alloc tr.none td{color:#9b8f96}.nr-alloc tfoot td{font-weight:700}</style>');
    }

    private static function methodFields(): array
    {
        return [
            Forms\Components\Select::make('method')->label('Method')->options(CustomerPayments::methods())->default('cash')->required()->native(false)->live(),
            Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100)
                ->visible(fn (Get $get) => $get('method') !== 'cash'),
            Forms\Components\TextInput::make('note')->label('Note')->maxLength(255),
        ];
    }

    private static function done(string $title, string $receipt, ?string $body = null): void
    {
        Notification::make()->title($title)->body($body)->success()->persistent()
            ->actions([NotificationAction::make('print')->label('Print money receipt')->button()
                ->url(route('admin.payments.receipt', ['no' => $receipt]), shouldOpenInNewTab: true)])
            ->send();
    }

    // ------------------------------------------------------------------ ইনভয়েসে

    /** @param  class-string  $class  Filament\Actions\Action বা Tables\Actions\Action */
    public static function invoice(string $class, ?callable $record = null)
    {
        $get = fn ($r) => $record ? $record() : $r;

        return $class::make('receivePayment')->label('Receive payment')->icon('heroicon-o-banknotes')->color('success')
            ->tooltip('Receive payment')
            ->visible(fn ($record = null) => static::canReceive() && ($o = $get($record)) instanceof Order && CustomerPayments::canReceiveOn($o))
            ->modalHeading(fn ($record = null) => 'Receive payment — '.$get($record)->order_no)
            ->modalSubmitActionLabel('Save payment')->modalWidth('lg')
            ->form(function ($record = null) use ($get) {
                $o = $get($record);
                $due = $o->posDue();

                return [
                    Forms\Components\Placeholder::make('sum')->hiddenLabel()->content(static::box([
                        'Total' => Ui::money($o->total), 'Paid' => Ui::money((float) $o->total - $due), 'Due now' => Ui::money($due),
                    ], $o->name.' · '.$o->phone)),
                    Forms\Components\TextInput::make('amount')->label('Amount')->numeric()->required()->prefix('৳')
                        ->minValue(1)->maxValue($due)->default($due),
                    ...static::methodFields(),
                ];
            })
            ->action(function (array $data, $record = null) use ($get) {
                $o = $get($record);
                try {
                    $p = app(CustomerPayments::class)->receiveOnInvoice($o, (float) $data['amount'], $data['method'], $data['reference'] ?? null, $data['note'] ?? null, auth()->user());
                    $left = $o->fresh()->posDue();
                    static::done('Payment saved — '.$p->receipt_no, $p->receipt_no, $left > 0 ? 'Still due: '.Ui::money($left) : 'Invoice fully paid.');
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    // ------------------------------------------------------------------ কাস্টমার ধরে (পুরনো বিল আগে)

    public static function allocationTable(array $plan, string $noKey = 'order'): HtmlString
    {
        if ($plan['rows'] === []) {
            return new HtmlString('<p class="nr-paynote">No due bills.</p>');
        }
        $html = '<table class="nr-alloc"><thead><tr><th>Bill</th><th>Due</th><th>Pay now</th><th>Left</th></tr></thead><tbody>';
        foreach ($plan['rows'] as $r) {
            $m = $r[$noKey];
            $no = $noKey === 'order' ? $m->order_no : $m->purchase_no;
            $date = $noKey === 'order' ? $m->created_at?->format('d M Y') : $m->purchase_date?->format('d M Y');
            $cls = $r['take'] <= 0 ? 'none' : ($r['left'] <= 0 ? 'full' : 'part');
            $html .= '<tr class="'.$cls.'"><td><b>'.e($no).'</b> <small>'.e($date).'</small></td><td>'.e(Ui::money($r['due'])).'</td><td>'.e($r['take'] > 0 ? Ui::money($r['take']) : '—')
                .'</td><td>'.e($r['left'] > 0 ? Ui::money($r['left']) : 'Paid').'</td></tr>';
        }
        $html .= '</tbody><tfoot><tr><td>Total</td><td>'.e(Ui::money($plan['total_due'])).'</td><td>'.e(Ui::money($plan['applied'])).'</td><td>'.e(Ui::money($plan['total_due'] - $plan['applied'])).'</td></tr></tfoot></table>';

        return new HtmlString($html);
    }

    public static function customer(string $class, callable $customer)
    {
        return $class::make('receiveCustomerPayment')->label('Receive payment')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn () => static::canReceive() && $customer() instanceof Customer
                && (CustomerPayments::dueBills($customer())->isNotEmpty() || CustomerPayments::canTakeAdvance()))
            ->modalHeading(fn () => 'Receive payment — '.$customer()->name)
            ->modalDescription('The money pays the oldest bill first.')
            ->modalSubmitActionLabel('Save payment')->modalWidth('2xl')
            ->form(function () use ($customer) {
                $c = $customer();
                $bills = CustomerPayments::dueBills($c);
                $due = round($bills->sum(fn (Order $o) => $o->posDue()), 2);
                $advance = CustomerPayments::canTakeAdvance();

                return [
                    Forms\Components\Placeholder::make('sum')->hiddenLabel()->content(static::box([
                        'Due bills' => (string) $bills->count(), 'Due now' => Ui::money($due),
                    ], $advance ? 'If more than the due is paid, the extra is kept in the customer\'s wallet as advance.' : 'Amount cannot be more than the due.')),
                    Forms\Components\TextInput::make('amount')->label('Amount')->numeric()->required()->prefix('৳')->minValue(1)
                        ->maxValue($advance ? null : $due)->default($due > 0 ? $due : null)->live(debounce: 400),
                    Forms\Components\Placeholder::make('preview')->label('How it will be paid')
                        ->content(function (Get $get) use ($c) {
                            $plan = CustomerPayments::plan(CustomerPayments::dueBills($c), (float) $get('amount'));
                            $extra = $plan['extra'] > 0.009
                                ? '<p class="nr-paynote"><b>'.e(Ui::money($plan['extra'])).'</b> '.(CustomerPayments::canTakeAdvance() ? 'extra → kept in wallet as advance.' : 'is more than the due — not allowed.').'</p>'
                                : '';

                            return new HtmlString(static::allocationTable($plan)->toHtml().$extra);
                        }),
                    ...static::methodFields(),
                ];
            })
            ->action(function (array $data) use ($customer) {
                try {
                    $r = app(CustomerPayments::class)->receive($customer(), (float) $data['amount'], $data['method'], $data['reference'] ?? null, $data['note'] ?? null, auth()->user());
                    static::done('Payment saved — '.$r['receipt_no'], $r['receipt_no'],
                        $r['payments']->count().' bill(s) paid: '.Ui::money($r['applied']).($r['advance'] > 0 ? ' · advance to wallet: '.Ui::money($r['advance']) : ''));
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    // ------------------------------------------------------------------ সাপ্লায়ার ধরে

    public static function supplier(string $class, callable $supplier)
    {
        return $class::make('paySupplier')->label('Pay supplier')->icon('heroicon-o-banknotes')->color('success')
            ->visible(fn () => static::canPaySupplier() && $supplier() instanceof Supplier && $supplier()->due() > 0.009)
            ->modalHeading(fn () => 'Pay '.$supplier()->name)
            ->modalDescription('The money pays the oldest purchase first.')
            ->modalSubmitActionLabel('Save payment')->modalWidth('2xl')
            ->form(function () use ($supplier) {
                $s = $supplier();
                $bills = SupplierPayments::dueBills($s);
                $due = round($bills->sum(fn ($p) => $p->due()), 2);

                return [
                    Forms\Components\Placeholder::make('sum')->hiddenLabel()->content(static::box([
                        'Unpaid purchases' => (string) $bills->count(), 'Due now' => Ui::money($due),
                    ])),
                    Forms\Components\TextInput::make('amount')->label('Amount')->numeric()->required()->prefix('৳')
                        ->minValue(1)->maxValue($due)->default($due)->live(debounce: 400),
                    Forms\Components\Placeholder::make('preview')->label('How it will be paid')
                        ->content(fn (Get $get) => static::allocationTable(SupplierPayments::plan(SupplierPayments::dueBills($s), (float) $get('amount')), 'purchase')),
                    Forms\Components\Select::make('account_id')->label('Paid from')->options(fn () => \App\Models\Account::cashBankOptions())
                        ->default(fn () => array_key_first(\App\Models\Account::cashBankOptions()))->required()->native(false),
                    Forms\Components\DatePicker::make('paid_on')->label('Date')->default(now())->required()->native(false),
                    Forms\Components\TextInput::make('reference')->label('Reference / TrxID')->maxLength(100),
                    Forms\Components\TextInput::make('note')->label('Note')->maxLength(255),
                ];
            })
            ->action(function (array $data) use ($supplier) {
                try {
                    $r = app(SupplierPayments::class)->pay($supplier(), (float) $data['amount'], (int) $data['account_id'], $data['reference'] ?? null,
                        $data['note'] ?? null, auth()->user(), $data['paid_on'] ?? null);
                    static::done('Payment saved — '.$r['receipt_no'], $r['receipt_no'], $r['payments']->count().' purchase(s) paid: '.Ui::money($r['applied']));
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }
}
