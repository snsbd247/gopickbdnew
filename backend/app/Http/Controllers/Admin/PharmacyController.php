<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\PrescriptionResource;
use App\Http\Controllers\Controller;
use App\Models\CompanyReturn;
use App\Models\Prescription;
use App\Services\Pharmacy\Pharmacy;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\Qty;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** ফার্মেসির কাগজ: কোম্পানি ফেরত, প্রেসক্রিপশন রেজিস্টার; প্রেসক্রিপশনের ছবি (private) */
class PharmacyController extends Controller
{
    public function __construct(private SettingsRepository $s, private Pharmacy $ph) {}

    private function gate(Request $r, string $area): void
    {
        abort_unless(Pharmacy::on() && Permissions::allows($r->user(), $area, 'view'), 403);
    }

    private function doc(array $doc): Response
    {
        return response()->view('print.doc', $doc + ['site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $this->s->get('general.phone'), 'email' => $this->s->get('general.email'),
            'address' => collect([$this->s->get('general.address_en'), $this->ph->licence() ? 'Drug licence: '.$this->ph->licence() : null])->filter()->implode(' · ')]]);
    }

    public function photo(Request $r, int $id): StreamedResponse
    {
        $this->gate($r, 'prescriptions');
        $p = Prescription::findOrFail($id);
        abort_unless($p->photo && Storage::disk('local')->exists($p->photo), 404);

        return Storage::disk('local')->response($p->photo, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function register(Request $r): Response
    {
        $this->gate($r, 'prescriptions');
        $m = (string) $r->query('month');
        $from = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? Carbon::parse($m.'-01') : now()->startOfMonth();
        $rows = Prescription::with('order.items', 'customer')->whereBetween('created_at', [$from, $from->copy()->endOfMonth()])->orderBy('id')->limit(5000)->get();

        return $this->doc([
            'title' => 'PRESCRIPTION REGISTER', 'no' => $from->format('F Y'), 'date' => 'Printed '.now()->format('d M Y'), 'party' => ['Shop', Brand::name(), null], 'meta' => ['Prescriptions' => $rows->count()],
            'head' => ['Date', 'Bill', 'Patient', 'Doctor', 'Medicines'],
            'rows' => $rows->map(fn ($p) => [$p->created_at->format('d M'), $p->order?->order_no, $p->patient.($p->patient_age ? ' ('.$p->patient_age.')' : ''), $p->doctor, PrescriptionResource::medicines($p)])->all(),
            'totals' => [], 'note' => null, 'sign' => ['Pharmacist', 'Owner'],
        ]);
    }

    public function companyReturn(Request $r, int $id): Response
    {
        $this->gate($r, 'pharmacy_returns');
        $c = CompanyReturn::with('supplier', 'warehouse')->findOrFail($id);
        $lines = $c->lines()->withoutGlobalScopes()->with('product')->orderBy('id')->get();
        $med = Pharmacy::of($lines->pluck('product_id'));

        return $this->doc([
            'title' => 'RETURN TO COMPANY', 'no' => $c->return_no, 'date' => $c->sent_on->format('d M Y'), 'party' => ['Sent to', $c->supplier->name, collect([$c->supplier->phone, $c->supplier->address])->filter()->implode(' · ')],
            'meta' => ['From' => $c->warehouse?->name, 'Batches' => $lines->count()], 'head' => ['#', 'Medicine', 'Batch', 'Expiry', 'Pieces', 'Pack'],
            'rows' => $lines->values()->map(fn ($d, $i) => [$i + 1, $d->product?->name, $d->batch_no, $d->expiry_date?->format('m/Y'), Qty::fmt($d->qty), $med->get($d->product_id)?->pack((float) $d->qty) ?? '—'])->all(),
            'totals' => [], 'note' => $c->note, 'sign' => ['Received by the company', 'For '.Brand::name()],
        ]);
    }
}
