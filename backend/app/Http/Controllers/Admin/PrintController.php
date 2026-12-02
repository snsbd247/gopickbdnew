<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Support\Ui;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\Purchase;
use App\Services\Settings\SettingsRepository;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** অ্যাডমিনের প্রিন্ট: পারচেজ অর্ডার, খরচের ভাউচার, বিকাশ রসিদ (HTML — বাংলা ঠিক দেখায়) */
class PrintController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, string $type, int $id): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless($user->canManageCatalog(), 403); // হিসাবের কাগজ — শুধু ম্যানেজার/সুপার অ্যাডমিন

        $doc = match ($type) {
            'purchase' => $this->purchase(Purchase::with(['supplier', 'items'])->findOrFail($id)),
            'expense' => $this->expense(Expense::with(['category', 'creator'])->findOrFail($id)),
            'payment' => $this->payment(Payment::with('order')->findOrFail($id)),
            default => abort(404),
        };

        return response()->view('print.doc', $doc + ['site' => [
            'name' => \App\Support\Brand::name(),
                'logo' => \App\Support\Brand::logo(),
            'phone' => $settings->get('general.phone'),
            'email' => $settings->get('general.email'),
            'address' => $settings->get('general.address_en'),
        ]]);
    }

    private function purchase(Purchase $p): array
    {
        return [
            'title' => 'PURCHASE ORDER', 'no' => $p->purchase_no, 'date' => $p->purchase_date?->format('d M Y'),
            'party' => ['Supplier', $p->supplier?->name, collect([$p->supplier?->contact_person, $p->supplier?->phone, $p->supplier?->address])->filter()->implode(' · ')],
            'meta' => ['Status' => \App\Models\Purchase::STATUSES[$p->status] ?? $p->status, 'Received' => $p->received_at?->format('d M Y, h:i A') ?? '—'],
            'head' => ['#', 'Item', 'Qty', 'Unit cost', 'Total'],
            'rows' => $p->items->values()->map(fn ($i, $k) => [$k + 1, $i->description, $i->qty, Ui::money($i->unit_cost), Ui::money($i->line_total)])->all(),
            'totals' => array_filter([
                'Subtotal' => Ui::money($p->subtotal),
                'Other cost' => (float) $p->other_cost > 0 ? Ui::money($p->other_cost) : null,
                'Total' => Ui::money($p->total),
                'Paid' => Ui::money($p->paid),
                'Due' => Ui::money($p->due()),
            ]),
            'note' => $p->note,
            'sign' => ['Prepared by', 'Received by', 'Supplier'],
        ];
    }

    private function expense(Expense $e): array
    {
        return [
            'title' => 'EXPENSE VOUCHER', 'no' => 'EX-'.str_pad((string) $e->id, 5, '0', STR_PAD_LEFT), 'date' => $e->expense_date?->format('d M Y'),
            'party' => ['Category', $e->category?->name, null],
            'meta' => ['Method' => Expense::METHODS[$e->method] ?? $e->method, 'Reference' => $e->reference ?: '—', 'Entered by' => $e->creator?->name ?? '—'],
            'head' => ['Description', 'Amount'],
            'rows' => [[$e->note ?: $e->category?->name, Ui::money($e->amount)]],
            'totals' => ['Total' => Ui::money($e->amount)],
            'note' => null,
            'sign' => ['Paid by', 'Approved by', 'Received by'],
        ];
    }

    private function payment(Payment $p): array
    {
        $purpose = ['full' => 'Full payment', 'advance' => 'Advance', 'delivery_charge' => 'Delivery charge'][$p->purpose] ?? $p->purpose;

        return [
            'title' => 'PAYMENT RECEIPT', 'no' => $p->trx_id ?: 'PAY-'.$p->id, 'date' => $p->created_at?->format('d M Y, h:i A'),
            'party' => ['Received from', $p->order?->name, $p->order?->phone],
            'meta' => ['Order' => $p->order?->order_no ?? '—', 'Method' => 'bKash', 'Status' => ucfirst($p->status), 'TrxID' => $p->trx_id ?: '—'],
            'head' => ['Description', 'Amount'],
            'rows' => [[$purpose.' for order '.($p->order?->order_no ?? ''), Ui::money($p->amount)]],
            'totals' => ['Total received' => Ui::money($p->amount)],
            'note' => $p->status === 'refunded' ? 'Refunded'.($p->refund_trx_id ? ' · TrxID '.$p->refund_trx_id : '') : null,
            'sign' => ['Received by'],
        ];
    }
}
