<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FixedAsset;
use App\Services\Accounting\FixedAssets;
use App\Services\Settings\SettingsRepository;
use App\Support\Brand;
use App\Support\Permissions;
use App\Support\SimpleXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Asset register: ?on=2026-12-31 তারিখে কী কী সম্পদ, খাতায় দাম কত; ?format=xlsx দিলে Excel */
class AssetRegisterController extends Controller
{
    public function __invoke(Request $r, FixedAssets $svc, SettingsRepository $s)
    {
        abort_unless(FixedAssets::on() && Permissions::allows($r->user(), 'fixed_assets', 'view'), 403);
        $on = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $r->query('on')) ? Carbon::parse($r->query('on')) : today();
        $reg = $svc->register($on);

        if ($r->query('format') === 'xlsx') {
            $line = fn ($x) => [$x->asset->asset_no, $x->asset->name, FixedAsset::CATEGORIES[$x->asset->category] ?? $x->asset->category, (string) $x->asset->serial, $x->asset->branch?->name ?? '',
                $x->asset->employee?->name ?? '', $x->asset->purchase_date->toDateString(), $x->asset->life_years ?: '', $x->asset->cost, $x->asset->salvage, $x->accumulated, $x->value];
            $rows = [['Asset no.', 'Name', 'Type', 'Serial / number', 'Branch', 'With', 'Bought on', 'Life (years)', 'Price', 'Value at the end', 'Depreciation so far', 'Book value'],
                ...$reg['owned']->map($line)->all(),
                ['Total', '', '', '', '', '', '', '', round($reg['owned']->sum(fn ($x) => $x->asset->cost), 2), '', round($reg['owned']->sum('accumulated'), 2), round($reg['owned']->sum('value'), 2)]];
            if ($reg['gone']->isNotEmpty()) {
                $rows[] = [];
                $rows[] = ['Sold or written off from '.$reg['from']->toDateString(), '', '', '', '', '', 'Date', '', 'Price', '', 'Received', 'Gain / loss'];
                foreach ($reg['gone'] as $x) {
                    $rows[] = [$x->asset->asset_no, $x->asset->name, FixedAsset::STATES[$x->asset->status][0], '', '', '', $x->asset->disposed_on->toDateString(), '', $x->asset->cost, '', (float) $x->asset->disposal_amount, $x->result];
                }
            }
            $bin = SimpleXlsx::build($rows, 'Asset register');

            return response()->streamDownload(fn () => print ($bin), 'asset-register-'.$on->toDateString().'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        return response()->view('print.asset-register', $reg + ['on' => $on,
            'site' => ['name' => Brand::name(), 'logo' => Brand::logo(), 'address' => $s->get('general.address_en'), 'phone' => $s->get('general.phone')]]);
    }
}
