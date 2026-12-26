<?php

namespace App\Http\Controllers;

use App\Models\Quotation;
use App\Services\Quotation\Quotations;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\Qty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** Quotation: অ্যাডমিনের A4 প্রিন্ট আর কাস্টমারের পাতা /q/{token} (দেখা, Accept / Reject) */
class QuotationController extends Controller
{
    public function print(Request $r, SettingsRepository $s, int $id): Response
    {
        abort_unless(Quotations::on() && Permissions::allows($r->user(), 'quotations', 'view'), 403);

        return response()->view('print.doc', $this->doc(Quotation::findOrFail($id), $s));
    }

    public function show(SettingsRepository $s, string $token): Response
    {
        $q = $this->find($token);

        return response()->view('print.doc', ['top' => 'print.quotation-answer', 'autoprint' => false, 'q' => $q, 'state' => $q->state()] + $this->doc($q, $s))
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    public function answer(Request $r, Quotations $svc, string $token): RedirectResponse
    {
        $q = $this->find($token);
        $data = $r->validate(['answer' => ['required', 'in:accept,reject']]);
        try {
            $svc->answer($q, $data['answer'] === 'accept');
        } catch (RuntimeException $e) {
            return redirect('/q/'.$token)->with('msg', $e->getMessage());
        }

        return redirect('/q/'.$token)->with('msg', $data['answer'] === 'accept' ? 'Thank you! We will contact you soon.' : 'Thank you for letting us know.');
    }

    private function find(string $token): Quotation
    {
        abort_unless(Quotations::on(), 404);
        $q = Quotation::where('token', $token)->firstOrFail();
        abort_if($q->status === Quotation::DRAFT && ! $q->sent_at, 404); // এখনো পাঠানো হয়নি

        return $q;
    }

    private function doc(Quotation $q, SettingsRepository $s): array
    {
        $m = fn (float $v) => '৳'.number_format($v, 2);

        return [
            'title' => 'QUOTATION', 'no' => $q->quote_no, 'date' => $q->created_at->format('d M Y'),
            'party' => ['Quotation for', $q->name, collect([$q->phone, $q->address])->filter()->implode(' · ')],
            'meta' => array_filter(['Valid until' => $q->valid_until?->format('d M Y'), 'Prepared by' => $q->creator?->name]),
            'head' => ['#', 'Product', 'Qty', 'Unit price', 'Amount'],
            'rows' => collect($q->items)->values()->map(fn ($i, $k) => [$k + 1, $i['name'].(! empty($i['variant_label']) ? ' ('.$i['variant_label'].')' : ''),
                Qty::label($i['qty'], $i['unit'] ?? null), $m((float) $i['unit_price']), $m((float) $i['line_total'])])->all(),
            'totals' => array_filter(['Subtotal' => $m($q->subtotal), 'Discount' => $q->discount > 0 ? '−'.$m($q->discount) : null,
                'VAT' => $q->vat > 0 && ! $q->vat_inclusive ? $m($q->vat) : null, 'Total' => $m($q->total)]),
            'note' => $q->terms, 'sign' => ['Customer', 'Authorised signature'],
            'site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $s->get('general.phone'), 'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')],
        ];
    }
}
