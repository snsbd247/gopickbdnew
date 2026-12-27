<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rental;
use App\Services\Rentals\Rentals;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** ভাড়ার কাগজ (A4) */
class RentalPrintController extends Controller
{
    public function __invoke(Request $r, int $id, SettingsRepository $s): Response
    {
        abort_unless(Rentals::on() && Permissions::allows($r->user(), 'rentals', 'view'), 403);
        $x = Rental::with('customer', 'lines', 'order')->findOrFail($id);
        $m = fn ($v) => '৳'.number_format((float) $v, 2);

        return response()->view('print.doc', [
            'title' => 'RENTAL AGREEMENT', 'no' => $x->rental_no, 'date' => $x->created_at->format('d M Y'),
            'party' => ['Customer', $x->customer->name, collect([$x->customer->phone, $x->customer->address])->filter()->implode(' · ')],
            'meta' => array_filter(['From' => $x->starts_at->format('d M Y, g:i A'), 'Return by' => $x->ends_at->format('d M Y, g:i A'), 'Time' => $x->length(), 'Bill' => $x->order ? '#'.$x->order->order_no : null]),
            'head' => ['Item', 'Quantity', $x->unit === 'hour' ? 'An hour' : 'A day', 'Rent'],
            'rows' => $x->lines->map(fn ($l) => [$l->name, $l->qty, $m($l->price), $m($l->qty * $l->price * $x->units)])->all(),
            'totals' => array_filter(['Discount' => $x->discount > 0 ? $m($x->discount) : null, 'Rent' => $m(Rentals::total($x)), 'Deposit' => $x->deposit > 0 ? $m($x->deposit_paid ?: $x->deposit).($x->deposit_paid > 0 ? ' (taken)' : '') : null]),
            'note' => $x->note, 'sign' => ['Customer', 'For '.Brand::name()],
            'site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'phone' => $s->get('general.phone'), 'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')],
        ]);
    }
}
