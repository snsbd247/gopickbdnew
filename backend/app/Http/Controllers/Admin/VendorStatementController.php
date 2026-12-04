<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Support\Ui;
use App\Http\Controllers\Controller;
use App\Models\Vendor;
use App\Models\WalletTransaction;
use App\Services\Marketplace\VendorService;
use App\Services\Settings\SettingsRepository;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * ভেন্ডরের স্টেটমেন্ট (ফেজ ১৫) — A4 প্রিন্ট। অ্যাডমিন (ম্যানেজার+) যেকোনো ভেন্ডরের, ভেন্ডর শুধু নিজেরটা।
 * ?from=YYYY-MM-DD&to=YYYY-MM-DD (ডিফল্ট: এই মাস)
 */
class VendorStatementController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings, VendorService $svc, Vendor $vendor): Response|RedirectResponse
    {
        $u = $request->user();
        if (! $u) {
            return redirect()->guest(url('/vendor/login'));
        }
        $asAdmin = $u->isAdmin() && $u->canAccessPanel(\Filament\Facades\Filament::getPanel('admin')) && \App\Support\Permissions::allows($u, 'vendors');
        $asVendor = $u->isVendor() && $u->canAccessPanel(\Filament\Facades\Filament::getPanel('vendor')) && $u->vendor?->id === $vendor->id;
        abort_unless(VendorService::on() && ($asAdmin || $asVendor), 403);

        $from = $this->date($request->query('from')) ?? now()->startOfMonth()->toDateString();
        $to = $this->date($request->query('to')) ?? now()->toDateString();
        $s = $svc->statement($vendor, $from, $to);
        $bal = $s['opening'];
        $rows = [['', date('d M Y', strtotime($from)), 'Opening balance', '', '', Ui::money($bal)]];
        foreach ($s['rows'] as $t) {
            $bal += (float) $t->amount;
            $rows[] = [count($rows), $t->created_at?->format('d M Y'), (WalletTransaction::TYPES[$t->type] ?? $t->type).($t->note ? ' — '.$t->note : ''),
                $t->amount > 0 ? Ui::money($t->amount) : '', $t->amount < 0 ? Ui::money(-$t->amount) : '', Ui::money($bal)];
        }

        return response()->view('print.doc', [
            'title' => 'VENDOR STATEMENT', 'no' => $vendor->slug, 'date' => date('d M Y', strtotime($from)).' – '.date('d M Y', strtotime($to)),
            'party' => ['Vendor', $vendor->shop_name, collect([$vendor->phone, $vendor->email, $vendor->address])->filter()->implode(' · ')],
            'meta' => [
                'Sales delivered' => Ui::money($s['sales']), 'Commission' => Ui::money($s['commission']), 'Vendor share' => Ui::money($s['earning']),
                'Waiting (holding)' => Ui::money($svc->pendingEarnings($vendor)),
            ],
            'head' => ['#', 'Date', 'Details', 'In', 'Out', 'Balance'],
            'rows' => $rows,
            'totals' => ['Opening' => Ui::money($s['opening']), 'Closing balance' => Ui::money($s['closing'])],
            'note' => 'Wallet = settled earnings minus withdrawals. New sales wait '.$svc->settleDays().' day(s) after delivery for returns.',
            'sign' => ['Prepared by', 'Vendor'],
            'site' => ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'phone' => $settings->get('general.phone'),
                'email' => $settings->get('general.email'), 'address' => $settings->get('general.address_en')],
        ]);
    }

    private function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }
}
