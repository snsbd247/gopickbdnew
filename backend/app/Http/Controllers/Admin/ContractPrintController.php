<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractBill;
use App\Models\RepairJob;
use App\Services\Contracts\Contracts;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** চুক্তির কাগজ আর বিল (A4) */
class ContractPrintController extends Controller
{
    public function __construct(private SettingsRepository $s) {}

    private function doc(Request $r, array $doc): Response
    {
        return response()->view('print.doc', $doc + ['site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $this->s->get('general.phone'), 'email' => $this->s->get('general.email'), 'address' => $this->s->get('general.address_en')]]);
    }

    private function gate(Request $r): void
    {
        abort_unless(Contracts::on() && Permissions::allows($r->user(), 'contracts', 'view'), 403);
    }

    private static function m(float $v): string
    {
        return '৳'.number_format($v, 2);
    }

    public function contract(Request $r, int $id): Response
    {
        $this->gate($r);
        $c = Contract::with('customer', 'vehicles')->findOrFail($id);

        return $this->doc($r, [
            'title' => 'SERVICE CONTRACT', 'no' => $c->contract_no, 'date' => $c->created_at->format('d M Y'), 'party' => ['Customer', $c->customer->name, collect([$c->customer->phone, $c->customer->address])->filter()->implode(' · ')],
            'meta' => ['Starts' => $c->starts_on->format('d M Y'), 'Ends' => $c->ends_on?->format('d M Y') ?? 'No end date'],
            'head' => ['Item', 'Details'],
            'rows' => collect(['Service' => $c->title, 'Bill' => $c->kind === 'garage' ? 'All job cards of the vehicles below, one bill each month' : self::m($c->amount).', '.lcfirst(Contract::EVERY[$c->every_months]), 'Bill day' => 'Day '.$c->bill_day.' of the month',
                'Vehicles' => $c->vehicles->pluck('plate')->implode(', ')])->filter()->map(fn ($v, $k) => [$k, $v])->values()->all(),
            'totals' => [], 'note' => $c->terms, 'sign' => ['Customer', 'For '.Brand::name()],
        ]);
    }

    public function bill(Request $r, int $id): Response
    {
        $this->gate($r);
        $b = ContractBill::with('contract.customer')->findOrFail($id);
        $orders = $b->orders()->load('items');
        $c = $b->contract;
        $due = $b->due();
        $jobs = $c->kind === 'garage' ? RepairJob::with('card.vehicle')->whereIn('order_id', $orders->modelKeys())->get()->keyBy('order_id') : collect();
        $rows = $orders->values()->map(fn ($o, $i) => $c->kind === 'garage'
            ? [$i + 1, $o->created_at->format('d M Y'), ($jobs->get($o->id)?->card->vehicle->plate ?? '').' · '.($jobs->get($o->id)?->job_no ?? ''), mb_strimwidth($o->items->pluck('product_name')->implode(', '), 0, 160, '…'), self::m((float) $o->total)]
            : [$i + 1, $o->created_at->format('d M Y'), $o->order_no, $o->items->pluck('product_name')->implode(', '), self::m((float) $o->total)])->all();

        return $this->doc($r, [
            'title' => 'BILL', 'no' => $b->bill_no, 'date' => $b->created_at->format('d M Y'), 'party' => ['Bill to', $c->customer->name, collect([$c->customer->phone, $c->customer->address])->filter()->implode(' · ')],
            'meta' => ['Contract' => $c->contract_no.' · '.$c->title, 'Period' => $b->period()], 'head' => ['#', 'Date', $c->kind === 'garage' ? 'Vehicle' : 'Invoice', 'Details', 'Amount'], 'rows' => $rows,
            'totals' => ['Total' => self::m($b->amount), 'Paid' => self::m(max(0, $b->amount - $due)), 'Due' => self::m($due)], 'note' => $c->terms, 'sign' => ['Customer', 'Authorised signature'],
        ]);
    }
}
