<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\ProductResource\RelationManagers\StockMovementsRelationManager;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Settings\SettingsRepository;
use App\Support\Permissions;
use App\Support\SimpleXlsx;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * v1.39.0: প্রোডাক্টের Stock movement রিপোর্ট — A4 প্রিন্ট/PDF, CSV আর Excel।
 * টেবিলের ফিল্টারই নেয়: ?from=&until=&type[]=&warehouse=&direction=in|out&format=csv|xlsx
 */
class StockMovementPrintController extends Controller
{
    public function __invoke(Request $r, SettingsRepository $s, int $product)
    {
        $u = $r->user();
        abort_unless($u && $u->canAccessPanel(Filament::getPanel('admin')), 403);
        abort_unless(Permissions::allows($u, 'stock_movements') || Permissions::allows($u, 'stock'), 403);

        $p = Product::withTrashed()->findOrFail($product);
        $types = array_values(array_intersect((array) $r->query('type', []), array_keys(StockMovement::TYPES)));
        $from = $r->date('from')?->toDateString();
        $until = $r->date('until')?->toDateString();
        $wh = $r->integer('warehouse') ?: null;
        $dir = in_array($r->query('direction'), ['in', 'out'], true) ? $r->query('direction') : null;

        $rows = $p->stockMovements()->with(['warehouse', 'variant', 'creator'])
            ->when($types, fn ($q) => $q->whereIn('type', $types))
            ->when($wh, fn ($q) => $q->where('warehouse_id', $wh))
            ->when($dir === 'in', fn ($q) => $q->where('qty', '>', 0))
            ->when($dir === 'out', fn ($q) => $q->where('qty', '<', 0))
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($until, fn ($q) => $q->whereDate('created_at', '<=', $until))
            ->orderBy('id')->get();

        $num = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
        $in = (float) $rows->where('qty', '>', 0)->sum('qty');
        $out = (float) -$rows->where('qty', '<', 0)->sum('qty');
        $period = ($from ? \Carbon\Carbon::parse($from)->format('d M Y') : 'Beginning').' – '.($until ? \Carbon\Carbon::parse($until)->format('d M Y') : 'Today');
        $filters = collect([
            $types ? implode(', ', array_map(fn ($t) => StockMovement::TYPES[$t], $types)) : null,
            $wh ? Warehouse::whereKey($wh)->value('name') : null,
            $dir ? ($dir === 'in' ? 'Stock in only' : 'Stock out only') : null,
        ])->filter()->implode(' · ') ?: 'All movements';

        $head = ['Date', 'What happened', 'Warehouse', 'Variant', 'Reference', 'Note', 'By', 'In / out', 'Stock after'];
        $line = fn (StockMovement $m, string $date) => [
            $date, StockMovement::TYPES[$m->type] ?? $m->type, $m->warehouse?->name ?? '', $m->variant?->label() ?? '',
            StockMovementsRelationManager::refLabel($m) ?? '', (string) $m->note, $m->creator?->name ?? 'System',
            ($m->qty > 0 ? '+' : '').$num($m->qty), $num($m->stock_after),
        ];

        $format = $r->query('format');
        if (in_array($format, ['csv', 'xlsx'], true)) {
            $matrix = [
                ['Stock movement', $p->name, 'SKU: '.($p->sku ?: '—'), $period, $filters],
                $head,
                ...$rows->map(fn ($m) => $line($m, $m->created_at->format('Y-m-d H:i')))->all(),
                ['', 'Total in', '', '', '', '', '', '+'.$num($in), ''],
                ['', 'Total out', '', '', '', '', '', '-'.$num($out), ''],
                ['', 'Current stock', '', '', '', '', '', '', $num($p->totalStock())],
            ];
            $name = 'stock-movement-'.Str::slug($p->sku ?: $p->name).'-'.now()->format('Y-m-d').'.'.$format;
            if ($format === 'xlsx') {
                $bin = SimpleXlsx::build($matrix, 'Stock movement');

                return response()->streamDownload(fn () => print ($bin), $name,
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
            }

            return response()->streamDownload(function () use ($matrix) {
                $h = fopen('php://output', 'w');
                fwrite($h, "\xEF\xBB\xBF");
                foreach ($matrix as $row) {
                    fputcsv($h, $row);
                }
                fclose($h);
            }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        // A4: নোট আর কে করেছে বাদ (কাগজে জায়গা কম)
        return response()->view('print.doc', [
            'title' => 'STOCK MOVEMENT', 'no' => '', 'date' => $period,
            'party' => ['Product', $p->name, collect(['SKU '.($p->sku ?: '—'), $p->category?->name])->filter()->implode(' · ')],
            'meta' => ['Showing' => $filters, 'Entries' => $rows->count(), 'Current stock' => $num($p->totalStock()).' '.$p->unitLabel()],
            'head' => ['Date', 'What happened', 'Warehouse', 'Reference', 'In / out', 'Stock after'],
            'rows' => $rows->map(fn ($m) => [
                $m->created_at->format('d M Y, h:i A'),
                (StockMovement::TYPES[$m->type] ?? $m->type).($m->variant ? ' · '.$m->variant->label() : ''),
                $m->warehouse?->name ?? '—', StockMovementsRelationManager::refLabel($m) ?? '—',
                ($m->qty > 0 ? '+' : '').$num($m->qty), $num($m->stock_after) ?: '—',
            ])->all(),
            'totals' => ['Total in' => '+'.$num($in), 'Total out' => '-'.$num($out), 'Net change' => (($in - $out) >= 0 ? '+' : '').$num($in - $out)],
            'note' => null,
            'sign' => [],
            'site' => ['name' => \App\Support\Brand::name(), 'logo' => \App\Support\Brand::logo(), 'phone' => $s->get('general.phone'),
                'email' => $s->get('general.email'), 'address' => $s->get('general.address_en')],
        ]);
    }
}
