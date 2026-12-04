<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Pages\MisReports;
use App\Http\Controllers\Controller;
use App\Services\Report\MisReport;
use App\Services\Settings\SettingsRepository;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * MIS রিপোর্টের A4 প্রিন্ট পাতা (মালিকের অনুরোধ 2026-12-04): ব্রাউজারের "Save as PDF" দিয়ে PDF।
 * বাংলা লেখা ঠিক রাখতে সার্ভারে PDF বানানো হয় না, ব্রাউজারই বানায়।
 */
class MisPrintController extends Controller
{
    public function __invoke(Request $request, SettingsRepository $settings): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return redirect()->guest(Filament::getPanel('admin')->getLoginUrl());
        }
        abort_unless(MisReports::canAccess(), 403);

        $cat = (string) $request->query('cat', 'summary');
        $r = (string) $request->query('r', array_key_first(MisReport::CATALOG[$cat][2] ?? []) ?? '');
        abort_unless(MisReports::allowed($cat, $r), 404);

        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
        $report = new MisReport($date($request->query('from')), $date($request->query('to')), MisReports::ownOnly() ? $user->id : null);
        [$from, $to] = $report->range();

        return response()->view('print.mis', [
            't' => $report->run($cat, $r),
            'title' => MisReport::title($cat, $r),
            'group' => MisReport::CATALOG[$cat][0],
            'from' => $from, 'to' => $to,
            'own' => MisReports::ownOnly() ? $user->name : null,
            'by' => $user->name,
            'auto' => $request->boolean('auto'),
            'site' => [
                'name' => \App\Support\Brand::name(),
                'logo' => \App\Support\Brand::logo(),
                'phone' => $settings->get('general.phone'),
                'email' => $settings->get('general.email'),
                'address' => $settings->get('general.address_en'),
            ],
        ]);
    }
}
