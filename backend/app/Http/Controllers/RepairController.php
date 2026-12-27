<?php

namespace App\Http\Controllers;

use App\Models\RepairJob;
use App\Services\Repair\Repairs;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\Phone;
use App\Support\Qty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** মেরামত: জমার স্লিপ, বিল (A4), কাস্টমারের পাতা /job/{token} আর /repair (জব নম্বর + ফোন) */
class RepairController extends Controller
{
    public function slip(Request $r, SettingsRepository $s, int $id): Response
    {
        $j = $this->job($r, $id);
        $m = fn (float $v) => '৳'.number_format($v, 2);

        return response()->view('print.doc', [
            'title' => 'REPAIR JOB CARD', 'no' => $j->job_no, 'date' => $j->created_at->format('d M Y, g:i A'),
            'party' => ['Customer', $j->name, collect([$j->phone, $j->address])->filter()->implode(' · ')],
            'meta' => array_filter(['Ready by' => $j->promised_on?->format('d M Y'), 'Received by' => $j->creator?->name]),
            'head' => ['Item', 'Details'],
            'rows' => collect(['Item' => $j->device(), 'Serial number' => $j->serial, 'Problem' => $j->problem, 'Received with it' => $j->accessories, 'Warranty' => $j->in_warranty ? 'In warranty' : null])
                ->filter()->map(fn ($v, $k) => [$k, $v])->values()->all(),
            'totals' => array_filter(['Estimated cost' => $j->estimate ? $m($j->estimate) : null, 'Advance paid' => $j->advance() > 0 ? $m($j->advance()) : null]),
            'note' => trim($s->get(Repairs::TERMS)."\n".'Check the status: '.$j->publicUrl()), 'sign' => ['Customer', 'Received by'], 'site' => $this->site($s),
        ]);
    }

    public function bill(Request $r, SettingsRepository $s, int $id): Response
    {
        $j = $this->job($r, $id);
        abort_unless($o = $j->order, 404);
        $m = fn (float $v) => '৳'.number_format($v, 2);
        $paid = (float) $o->orderPayments()->where('method', '!=', 'advance')->sum('amount');
        $adv = (float) $o->orderPayments()->where('method', 'advance')->sum('amount');

        return response()->view('print.doc', [
            'title' => 'REPAIR BILL', 'no' => $o->order_no, 'date' => $o->created_at->format('d M Y'),
            'party' => ['Customer', $j->name, collect([$j->phone, $j->address])->filter()->implode(' · ')],
            'meta' => array_filter(['Job card' => $j->job_no, 'Item' => $j->device(), 'Serial number' => $j->serial]),
            'head' => ['#', 'Description', 'Qty', 'Unit price', 'Amount'],
            'rows' => $o->items->values()->map(fn ($i, $k) => [$k + 1, $i->product_name, Qty::label($i->qty, $i->unit), $m((float) $i->unit_price), $m((float) $i->line_total)])->all(),
            'totals' => array_filter(['Subtotal' => $m((float) $o->subtotal), 'Discount' => $o->discount > 0 ? '−'.$m((float) $o->discount) : null, 'VAT' => $o->vat_amount > 0 ? $m((float) $o->vat_amount) : null,
                'Total' => $m((float) $o->total), 'Advance' => $adv > 0 ? '−'.$m($adv) : null, 'Paid' => $m($paid), 'Due' => $m($o->posDue())]),
            'note' => $s->get(Repairs::TERMS), 'sign' => ['Customer', 'Authorised signature'], 'site' => $this->site($s),
        ]);
    }

    /** কাস্টমারের পাতা — ফোন, দাম-ভাঙা, ভেতরের নোট দেখায় না */
    public function show(string $token): Response
    {
        abort_unless(Repairs::on(), 404);

        return $this->page(RepairJob::where('token', $token)->with('parts', 'payments', 'events', 'card.vehicle', 'works')->firstOrFail());
    }

    public function form(): Response
    {
        abort_unless(Repairs::on(), 404);

        return $this->page(null);
    }

    public function find(Request $r): RedirectResponse
    {
        abort_unless(Repairs::on(), 404);
        $d = $r->validate(['job' => ['required', 'string', 'max:20'], 'phone' => ['required', 'string', 'max:20']]);
        $no = strtoupper(trim($d['job']));
        $no = ctype_digit($no) ? Repairs::PREFIX.str_pad($no, 5, '0', STR_PAD_LEFT) : $no;
        $j = RepairJob::where('job_no', $no)->where('phone', Phone::normalize($d['phone']) ?: '-')->first();

        return $j ? redirect('/job/'.$j->token) : redirect('/repair')->withInput()->withErrors(['job' => 'No job found with this number and phone.']);
    }

    private function page(?RepairJob $j): Response
    {
        $ask = $j?->card && $j->isOpen() ? $j->approvals()->where('status', 'waiting')->first() : null; // গ্যারেজ: উত্তরের অপেক্ষায় থাকা এস্টিমেট

        return response()->view('repair-status', ['j' => $j, 'ask' => $ask, 'bill' => $j?->isOpen() ? app(Repairs::class)->bill($j) : null])
            ->header('X-Robots-Tag', 'noindex, nofollow')->header('Cache-Control', 'no-store, private');
    }

    private function job(Request $r, int $id): RepairJob
    {
        abort_unless(Repairs::on() && Permissions::allows($r->user(), 'repairs', 'view'), 403);

        return RepairJob::with('payments', 'parts', 'creator', 'order.items')->findOrFail($id);
    }

    private function site(SettingsRepository $s): array
    {
        return ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $s->get('general.phone'), 'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')];
    }
}
