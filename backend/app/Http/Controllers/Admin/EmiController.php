<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmiPlan;
use App\Services\Due\DueBook;
use App\Services\Emi\Emi;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** কিস্তির চুক্তিপত্র (A4) আর private কাগজ */
class EmiController extends Controller
{
    private function plan(Request $r, int $id): EmiPlan
    {
        abort_unless(Emi::on() && Permissions::allows($r->user(), 'emi', 'view'), 403);

        return EmiPlan::with('customer', 'order.items')->findOrFail($id);
    }

    public function file(Request $r, int $id, int $i): StreamedResponse
    {
        $f = $this->plan($r, $id)->photos[$i] ?? null;
        abort_unless($f && Storage::disk('local')->exists($f), 404);

        return Storage::disk('local')->response($f, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function paper(Request $r, int $id, SettingsRepository $s): Response
    {
        $p = $this->plan($r, $id);
        $m = fn ($v) => '৳'.number_format((float) $v, 2);
        $terms = trim((string) $s->get(Emi::TERMS));
        $g = $p->guarantor_name ? 'Guarantor: '.collect([$p->guarantor_name.($p->guarantor_relation ? ' ('.$p->guarantor_relation.')' : ''), $p->guarantor_phone, $p->guarantor_nid ? 'NID '.$p->guarantor_nid : null, $p->guarantor_address])->filter()->implode(', ') : null;
        $items = $p->order?->items->map(fn ($i) => $i->product_name.($i->variant_label ? ' ('.$i->variant_label.')' : '').' × '.Qty::fmt($i->qty))->implode(', ');

        return response()->view('print.doc', [
            'title' => 'EMI AGREEMENT', 'no' => $p->plan_no, 'date' => $p->created_at->format('d M Y'),
            'party' => ['Customer', $p->customer->name, collect([$p->customer->phone, $p->customer_nid ? 'NID '.$p->customer_nid : null, $p->customer->address])->filter()->implode(' · ')],
            'meta' => ['Bill' => '#'.$p->order?->order_no, 'Goods' => mb_strimwidth((string) $items, 0, 200, '…'), 'Months' => $p->months, 'Late fine' => $p->late_fee > 0 ? $m($p->late_fee).' for each instalment, '.$p->grace_days.' days after its date' : 'None'],
            'head' => ['#', 'Pay by', 'Amount', 'Received', 'Signature'],
            'rows' => collect($p->order ? DueBook::plan($p->order) : [])->map(fn ($x) => [$x['i']->seq, $x['i']->due_date->format('d M Y'), $m($x['i']->amount), $x['paid'] > 0 ? $m($x['paid']) : '', ''])->all(),
            'totals' => ['Price' => $m($p->order?->total), 'Down payment' => $m($p->down_payment), 'On EMI' => $m($p->financed)],
            'note' => collect([$g, $terms])->filter()->implode("\n\n") ?: null, 'sign' => ['Customer', 'Guarantor', 'For '.Brand::name()],
            'site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $s->get('general.phone'), 'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')],
        ]);
    }
}
