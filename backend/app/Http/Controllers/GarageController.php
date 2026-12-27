<?php

namespace App\Http\Controllers;

use App\Models\GaragePhoto;
use App\Models\RepairJob;
use App\Models\Vehicle;
use App\Services\Garage\Garage;
use App\Services\Repair\Repairs;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\Qty;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** গ্যারেজ: প্রিন্ট (কাস্টমার কপি, ওয়ার্কশপ কপি, এস্টিমেট, বিল, গেট পাস), ছবি, কাস্টমারের Approve / Reject */
class GarageController extends Controller
{
    public function print(Request $r, SettingsRepository $s, int $id, string $what): Response
    {
        abort_unless(Garage::on() && Permissions::allows($r->user(), 'garage', 'view'), 403);
        $j = RepairJob::whereHas('card')->with(['card.vehicle', 'card.gateBy', 'works.mechanic', 'garageParts', 'parts', 'payments', 'creator', 'order.items'])->findOrFail($id);
        $doc = match ($what) {
            'card' => $this->card($j, $s), 'workshop' => $this->workshop($j), 'estimate' => $this->estimate($j, $s), 'bill' => $this->bill($j, $s), 'gate' => $this->gate($j),
        };

        return response()->view('print.doc', $doc + ['site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $s->get('general.phone'), 'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')]]);
    }

    private static function m(float $v): string
    {
        return '৳'.number_format($v, 2);
    }

    private function party(RepairJob $j): array
    {
        return ['Customer', $j->name, collect([$j->phone, $j->address])->filter()->implode(' · ')];
    }

    private function vehicle(RepairJob $j): array
    {
        $v = $j->card->vehicle;

        return array_filter(['Vehicle' => $v->plate, 'Model' => $v->title(), 'Kilometres' => $j->card->km_in !== null ? number_format($j->card->km_in) : null]);
    }

    /** কাস্টমারের কপি — সইয়ের জায়গাসহ */
    private function card(RepairJob $j, SettingsRepository $s): array
    {
        $c = $j->card;
        $v = $c->vehicle;

        return [
            'title' => 'JOB CARD', 'no' => $j->job_no, 'date' => $j->created_at->format('d M Y, g:i A'), 'party' => $this->party($j),
            'meta' => $this->vehicle($j) + array_filter(['Ready by' => $j->promised_on?->format('d M Y'), 'Received by' => $j->creator?->name]),
            'head' => ['Item', 'Details'],
            'rows' => collect(['What to do' => $j->problem, 'Type and colour' => collect([Vehicle::KINDS[$v->kind] ?? null, $v->color])->filter()->implode(', '), 'Engine no.' => $v->engine_no, 'Chassis no.' => $v->chassis_no,
                'Fuel' => $c->fuelLabel(), 'Came with the vehicle' => implode(', ', $c->items ?? []), 'Photos taken' => ($n = $j->photos()->count()) ? (string) $n : null])->filter()->map(fn ($x, $k) => [$k, $x])->values()->all(),
            'totals' => array_filter(['Estimate' => $j->estimate ? self::m($j->estimate) : null, 'Advance paid' => $j->advance() > 0 ? self::m($j->advance()) : null]),
            'note' => trim($s->get(Repairs::TERMS)."\n".'Check the status: '.$j->publicUrl()), 'sign' => ['Customer', 'Received by'],
        ];
    }

    /** মিস্ত্রির কপি — দাম আর কাস্টমারের ফোন ছাড়া */
    private function workshop(RepairJob $j): array
    {
        return [
            'title' => 'WORKSHOP COPY', 'no' => $j->job_no, 'date' => $j->created_at->format('d M Y, g:i A'), 'party' => ['Vehicle', $j->card->vehicle->plate, $j->card->vehicle->title()],
            'meta' => array_filter(['Kilometres' => $j->card->km_in !== null ? number_format($j->card->km_in) : null, 'Bay' => $j->card->bay, 'Ready by' => $j->promised_on?->format('d M Y'), 'Engine no.' => $j->card->vehicle->engine_no, 'Chassis no.' => $j->card->vehicle->chassis_no]),
            'head' => ['Work or part', 'Mechanic / quantity', 'Done'],
            'rows' => [...$j->works->map(fn ($w) => [$w->name.($w->note ? ' ('.$w->note.')' : ''), $w->mechanic?->name ?? '', $w->status === 'done' ? 'Yes' : '☐'])->all(),
                ...$j->garageParts->map(fn ($p) => ['Part: '.$p->name, Qty::label($p->qty, $p->unit), $p->repair_part_id ? 'Taken' : '☐'])->all()],
            'totals' => [], 'note' => trim('Customer says: '.$j->problem.($j->card->inspection ? "\n\nInspection: ".$j->card->inspection : '')), 'sign' => ['Mechanic', 'Foreman'],
        ];
    }

    private function estimate(RepairJob $j, SettingsRepository $s): array
    {
        $lines = collect(app(Garage::class)->lines($j));
        $total = $lines->sum('amount');

        return [
            'title' => 'ESTIMATE', 'no' => $j->job_no, 'date' => now()->format('d M Y'), 'party' => $this->party($j), 'meta' => $this->vehicle($j),
            'head' => ['#', 'Work or part', 'Qty', 'Amount'], 'rows' => $lines->values()->map(fn ($l, $k) => [$k + 1, $l['name'], $l['qty'] ?? 'Labour', self::m($l['amount'])])->all(),
            'totals' => ['Labour' => self::m($lines->where('type', 'work')->sum('amount')), 'Parts' => self::m($lines->where('type', 'part')->sum('amount')), 'Total' => self::m($total)],
            'note' => $s->get(Repairs::TERMS), 'sign' => ['Customer agrees', 'Prepared by'],
        ];
    }

    /** বিল: পার্টস আর মজুরি আলাদা */
    private function bill(RepairJob $j, SettingsRepository $s): array
    {
        abort_unless($o = $j->order, 404);
        $paid = (float) $o->orderPayments()->where('method', '!=', 'advance')->sum('amount');
        $adv = (float) $o->orderPayments()->where('method', 'advance')->sum('amount');
        [$parts, $labour] = $o->items->partition(fn ($i) => $i->product_id !== null);
        $n = 0;
        $row = function ($i) use (&$n) {
            return [++$n, $i->product_name, Qty::label($i->qty, $i->unit), self::m((float) $i->unit_price), self::m((float) $i->line_total)];
        };
        $rows = [...($parts->isNotEmpty() ? [['', 'PARTS', '', '', '']] : []), ...$parts->map($row)->all(), ...($labour->isNotEmpty() ? [['', 'LABOUR', '', '', '']] : []), ...$labour->map($row)->all()];
        $v = $j->card->vehicle;

        return [
            'title' => 'BILL', 'no' => $o->order_no, 'date' => $o->created_at->format('d M Y'), 'party' => $this->party($j), 'meta' => $this->vehicle($j) + ['Job card' => $j->job_no],
            'head' => ['#', 'Description', 'Qty', 'Unit price', 'Amount'], 'rows' => $rows,
            'totals' => array_filter(['Parts' => $parts->isNotEmpty() ? self::m((float) $parts->sum('line_total')) : null, 'Labour' => $labour->isNotEmpty() ? self::m((float) $labour->sum('line_total')) : null,
                'Discount' => $o->discount > 0 ? '−'.self::m((float) $o->discount) : null, 'VAT' => $o->vat_amount > 0 ? self::m((float) $o->vat_amount) : null, 'Total' => self::m((float) $o->total),
                'Advance' => $adv > 0 ? '−'.self::m($adv) : null, 'Paid' => self::m($paid), 'Due' => self::m($o->posDue())]),
            'note' => trim(($v->next_service_on || $v->next_service_km ? 'Next service: '.collect([$v->next_service_on?->format('d M Y'), $v->next_service_km ? number_format($v->next_service_km).' km' : null])->filter()->implode(' or ').', whichever comes first.' : '')."\n".$s->get(Repairs::TERMS)),
            'sign' => ['Customer', 'Authorised signature'],
        ];
    }

    private function gate(RepairJob $j): array
    {
        $c = $j->card;
        abort_unless($c->gate_pass_no, 404);

        return [
            'title' => 'GATE PASS', 'no' => $c->gate_pass_no, 'date' => $c->gate_out_at->format('d M Y, g:i A'), 'party' => ['Vehicle', $c->vehicle->plate, $c->vehicle->title()],
            'meta' => array_filter(['Job card' => $j->job_no, 'Bill' => $j->order?->order_no, 'Allowed by' => $c->gateBy?->name]),
            'head' => ['Item', 'Details'], 'rows' => collect(['Customer' => $j->name.' ('.$j->phone.')', 'Given back' => implode(', ', $c->items ?? []), 'Note' => $c->gate_note])->filter()->map(fn ($x, $k) => [$k, $x])->values()->all(),
            'totals' => [], 'note' => 'This vehicle may leave the garage.', 'sign' => ['Customer', 'Gate / security', 'Authorised signature'],
        ];
    }

    public function photo(Request $r, int $id): StreamedResponse
    {
        abort_unless(Garage::on() && Permissions::allows($r->user(), 'garage', 'view'), 403);
        $p = GaragePhoto::findOrFail($id);
        abort_unless(Storage::disk('local')->exists($p->path), 404);

        return Storage::disk('local')->response($p->path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** পাবলিক: /job/{token}-এ Approve / Reject */
    public function answer(Request $r, Garage $g, string $token): RedirectResponse
    {
        abort_unless(Garage::on(), 404);
        $j = RepairJob::where('token', $token)->whereHas('card')->firstOrFail();
        $d = $r->validate(['approval' => ['required', 'integer'], 'answer' => ['required', 'in:approve,reject'], 'note' => ['nullable', 'string', 'max:500']]);
        try {
            $g->answer($j, (int) $d['approval'], $d['answer'] === 'approve', $d['note'] ?? null, $r->ip());
        } catch (RuntimeException $e) {
            return redirect('/job/'.$token)->with('msg', $e->getMessage());
        }

        return redirect('/job/'.$token)->with('msg', $d['answer'] === 'approve' ? 'Thank you. We will start the work.' : 'Thank you for telling us. We will call you.');
    }
}
