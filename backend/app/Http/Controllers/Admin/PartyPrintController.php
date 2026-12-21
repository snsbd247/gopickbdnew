<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Support\Ui;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\OrderPayment;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Services\Ledger\PartyLedger;
use App\Services\Settings\SettingsRepository;
use App\Support\AmountInWords;
use App\Support\Permissions;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

/**
 * v1.36.0: মানি রিসিট (MR-…), সাপ্লায়ার পেমেন্ট ভাউচার (PV-…), সাপ্লায়ারকে মাল ফেরতের কাগজ (PR-…),
 * কাস্টমার/সাপ্লায়ারের স্টেটমেন্ট — A4 HTML (ব্রাউজারে Print / Save as PDF) আর Excel-এর জন্য CSV।
 */
class PartyPrintController extends Controller
{
    private function guard(Request $r, array $areas): \App\Models\User
    {
        $u = $r->user();
        abort_unless($u && $u->canAccessPanel(Filament::getPanel('admin')), 403);
        abort_unless(collect($areas)->contains(fn ($a) => Permissions::allows($u, $a)), 403);

        return $u;
    }

    private function site(SettingsRepository $s): array
    {
        return ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'phone' => $s->get('general.phone'),
            'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')];
    }

    public function receipt(Request $r, SettingsRepository $s, string $no)
    {
        if (str_starts_with($no, 'PV-')) {
            $this->guard($r, ['suppliers', 'purchases']);
            $rows = SupplierPayment::with(['supplier', 'purchase' => fn ($q) => $q->withoutGlobalScope('branch'), 'account', 'creator'])->where('receipt_no', $no)->get();
            abort_if($rows->isEmpty(), 404);
            $sup = $rows->first()->supplier;
            $total = round((float) $rows->sum('amount'), 2);

            return response()->view('print.doc', [
                'title' => 'PAYMENT VOUCHER', 'no' => $no, 'date' => $rows->first()->paid_on?->format('d M Y'),
                'party' => ['Paid to', $sup?->name, collect([$sup?->contact_person, $sup?->phone, $sup?->address])->filter()->implode(' · ')],
                'meta' => array_filter(['Paid from' => $rows->first()->account?->name ?? 'Cash', 'Reference' => $rows->first()->reference ?: null,
                    'Entered by' => $rows->first()->creator?->name ?? '—']),
                'head' => ['#', 'Purchase', 'Purchase date', 'Amount'],
                'rows' => $rows->values()->map(fn ($p, $k) => [$k + 1, $p->purchase?->purchase_no ?? '—', $p->purchase?->purchase_date?->format('d M Y') ?? '—', Ui::money($p->amount)])->all(),
                'totals' => ['Total paid' => Ui::money($total), 'Due now' => Ui::money($sup?->due() ?? 0)],
                'note' => trim('In words: '.AmountInWords::taka($total).($rows->first()->note ? ' — '.$rows->first()->note : '')),
                'sign' => ['Paid by', 'Approved by', 'Received by (supplier)'],
                'site' => $this->site($s),
            ]);
        }

        $this->guard($r, ['sales', 'due_book', 'customers', 'orders']);
        $rows = OrderPayment::with(['order' => fn ($q) => $q->withoutGlobalScope('branch'), 'receiver'])->where('receipt_no', $no)->get();
        $wallet = \App\Models\WalletTransaction::where('type', 'advance')->where('note', 'like', '%'.$no.'%')->first();
        abort_if($rows->isEmpty() && ! $wallet, 404);
        $first = $rows->first();
        $c = $first?->order?->customer ?? ($wallet ? \App\Models\Wallet::find($wallet->wallet_id)?->owner : null);
        $total = round((float) $rows->sum('amount') + (float) ($wallet?->amount ?? 0), 2);
        $lines = $rows->values()->map(fn ($p, $k) => [$k + 1, $p->order?->order_no ?? '—', $p->order?->created_at?->format('d M Y') ?? '—', Ui::money($p->amount)])->all();
        if ($wallet) {
            $lines[] = [count($lines) + 1, 'Advance (kept in wallet)', '', Ui::money($wallet->amount)];
        }
        $method = $first ? (OrderPayment::METHODS[$first->method] ?? $first->method) : '—';

        return response()->view('print.doc', [
            'title' => 'MONEY RECEIPT', 'no' => $no, 'date' => ($first?->created_at ?? $wallet?->created_at)?->format('d M Y, h:i A'),
            'party' => ['Received from', $c?->name, $c?->phone],
            'meta' => array_filter(['Method' => $method, 'Reference' => $first?->reference ?: null, 'Received by' => $first?->receiver?->name ?? '—']),
            'head' => ['#', 'Invoice', 'Invoice date', 'Amount'],
            'rows' => $lines,
            'totals' => array_filter(['Total received' => Ui::money($total),
                'Due now' => $c instanceof Customer ? Ui::money(\App\Services\Pos\PosService::customerDue($c)) : null]),
            'note' => trim('In words: '.AmountInWords::taka($total).($first?->note ? ' — '.$first->note : '')),
            'sign' => ['Customer', 'Received by'],
            'site' => $this->site($s),
        ]);
    }

    public function purchaseReturn(Request $r, SettingsRepository $s, int $id)
    {
        $this->guard($r, ['purchases', 'suppliers']);
        $pr = PurchaseReturn::with(['items', 'supplier', 'purchase', 'creator', 'refundAccount'])->findOrFail($id);

        return response()->view('print.doc', [
            'title' => 'PURCHASE RETURN', 'no' => $pr->return_no, 'date' => $pr->return_date?->format('d M Y'),
            'party' => ['Returned to', $pr->supplier?->name, collect([$pr->supplier?->contact_person, $pr->supplier?->phone, $pr->supplier?->address])->filter()->implode(' · ')],
            'meta' => array_filter(['Purchase' => $pr->purchase?->purchase_no, 'Reason' => $pr->reason ?: null, 'Entered by' => $pr->creator?->name ?? '—']),
            'head' => ['#', 'Item', 'Qty', 'Unit cost', 'Total'],
            'rows' => $pr->items->values()->map(fn ($i, $k) => [$k + 1, $i->description.($i->serials ? ' (S/N: '.implode(', ', $i->serials).')' : ''),
                \App\Support\Qty::fmt($i->qty), Ui::money($i->unit_cost), Ui::money($i->line_total)])->all(),
            'totals' => array_filter(['Return value' => Ui::money($pr->amount),
                'Money back from supplier' => (float) $pr->refund_amount > 0 ? Ui::money($pr->refund_amount).($pr->refundAccount ? ' ('.$pr->refundAccount->name.')' : '') : null,
                'Purchase due now' => Ui::money($pr->purchase?->due() ?? 0)]),
            'note' => null,
            'sign' => ['Prepared by', 'Approved by', 'Supplier'],
            'site' => $this->site($s),
        ]);
    }

    /** স্টেটমেন্ট: ?from=&to=&format=csv */
    public function statement(Request $r, SettingsRepository $s, PartyLedger $ledger, string $type, int $id)
    {
        $this->guard($r, [$type === 'supplier' ? 'suppliers' : 'customers']);
        $from = $r->date('from')?->toDateString() ?? now()->startOfYear()->toDateString();
        $to = $r->date('to')?->toDateString() ?? now()->toDateString();
        $party = $type === 'supplier' ? Supplier::findOrFail($id) : Customer::findOrFail($id);
        $l = $type === 'supplier' ? $ledger->supplier($party, $from, $to) : $ledger->customer($party, $from, $to);
        [$dr, $cr] = $type === 'supplier' ? ['Paid / returned', 'Purchased'] : ['Sale / charge', 'Paid / credit'];

        if ($r->query('format') === 'csv') {
            $name = 'statement-'.\Illuminate\Support\Str::slug($party->name ?: $type).'-'.$from.'-to-'.$to.'.csv';

            return response()->streamDownload(function () use ($l, $dr, $cr, $party, $from, $to) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF"); // Excel-এ বাংলা ঠিক দেখাতে
                fputcsv($out, ['Statement', $party->name, $party->phone ?? '', $from.' to '.$to]);
                fputcsv($out, ['Date', 'Details', 'Ref', $dr, $cr, 'Balance']);
                fputcsv($out, [$from, 'Opening balance', '', '', '', number_format($l['opening'], 2, '.', '')]);
                foreach ($l['rows'] as $row) {
                    fputcsv($out, [$row->date->format('Y-m-d H:i'), $row->text, $row->ref, $row->debit ?: '', $row->credit ?: '', number_format($row->balance, 2, '.', '')]);
                }
                fputcsv($out, ['', 'Total', '', number_format($l['debit'], 2, '.', ''), number_format($l['credit'], 2, '.', ''), number_format($l['closing'], 2, '.', '')]);
                fclose($out);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $rows = [['', 'Opening balance', '', '', '', Ui::money($l['opening'])]];
        foreach ($l['rows'] as $row) {
            $rows[] = [$row->date->format('d M Y'), $row->text, $row->ref ?? '', $row->debit ? Ui::money($row->debit) : '', $row->credit ? Ui::money($row->credit) : '', Ui::money($row->balance)];
        }

        return response()->view('print.doc', [
            'title' => 'STATEMENT', 'no' => '', 'date' => \Carbon\Carbon::parse($from)->format('d M Y').' – '.\Carbon\Carbon::parse($to)->format('d M Y'),
            'party' => [$type === 'supplier' ? 'Supplier' : 'Customer', $party->name, collect([$party->phone ?? null, $party->address ?? null])->filter()->implode(' · ')],
            'meta' => ['Opening balance' => Ui::money($l['opening']), 'Closing balance' => Ui::money($l['closing']),
                'Balance means' => $type === 'supplier' ? 'what we owe the supplier' : 'what the customer owes us'],
            'head' => ['Date', 'Details', 'Ref', $dr, $cr, 'Balance'],
            'rows' => $rows,
            'totals' => [$dr => Ui::money($l['debit']), $cr => Ui::money($l['credit']), 'Closing balance' => Ui::money($l['closing'])],
            'note' => null,
            'sign' => [],
            'site' => $this->site($s),
        ]);
    }
}
