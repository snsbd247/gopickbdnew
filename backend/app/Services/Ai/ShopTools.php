<?php

namespace App\Services\Ai;

use App\Filament\Pages\MisReports;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Report\MisReport;
use App\Support\Permissions;
use App\Support\ProductSearch;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * AI যা যা দেখতে পারে — শুধু এই কটা ফাংশন, শুধু পড়া, আর ব্যবহারকারীর নিজের অনুমতি মেনে।
 * কাঁচা SQL নেই; রিপোর্ট হুবহু MIS Reports পাতার (`MisReports::allowed`)।
 */
class ShopTools
{
    private const MAX_ROWS = 60;

    /** এই ইউজার যেসব রিপোর্ট দেখতে পারে: "sales.product" => "Sales: Sales by product" */
    public static function reports(): array
    {
        $out = [];
        if (MisReports::canAccess()) {
            foreach (MisReports::menu() as $cat => $list) {
                foreach ($list as $slug => $title) {
                    $out["$cat.$slug"] = MisReport::CATALOG[$cat][0].': '.$title;
                }
            }
        }

        return $out;
    }

    /** Ask পাতার টুল */
    public static function forUser(User $u): array
    {
        $tools = [];
        if ($reports = self::reports()) {
            $tools[] = self::tool('run_report', "Runs one of the shop's reports for a date range and returns its table. Use it for every question about sales, stock, purchases, customers, dues, delivery, cash, expenses, profit or staff. "
                ."Stock valuation, low stock, expiring batches and customer dues show today's position; the dates do not matter for them. Reports:\n".collect($reports)->map(fn ($t, $k) => "$k = $t")->implode("\n"), [
                    'report' => ['type' => 'string', 'enum' => array_keys($reports)],
                    'from' => ['type' => 'string', 'description' => 'First day, YYYY-MM-DD'],
                    'to' => ['type' => 'string', 'description' => 'Last day, YYYY-MM-DD'],
                ]);
        }
        if (Permissions::allows($u, 'products', 'view')) {
            $tools[] = self::findProducts();
        }
        if (Permissions::allows($u, 'orders', 'view')) {
            $tools[] = self::tool('order_status', 'Looks up one order by its order number: status, date, total, products and courier.', ['order_no' => ['type' => 'string']]);
        }

        return $tools;
    }

    /** শুধু যা কাস্টমার নিজেও ওয়েবসাইটে দেখে */
    public static function findProducts(): array
    {
        return self::tool('find_products', 'Finds products of the shop by words in the name or by SKU: price now, regular price, and whether it is in stock. Use a short word, in English if the name is likely in English.', ['query' => ['type' => 'string']]);
    }

    private static function tool(string $name, string $description, array $props): array
    {
        return ['name' => $name, 'description' => $description, 'strict' => true,
            'inputSchema' => ['type' => 'object', 'properties' => $props, 'required' => array_keys($props), 'additionalProperties' => false]];
    }

    /** @return array{0:string, 1:bool} [লেখা, ভুল কিনা] — শুধু $allowed নামগুলো চলে */
    public function run(string $name, array $in, array $allowed): array
    {
        if (! in_array($name, $allowed, true)) {
            return ['This tool is not available.', true];
        }
        try {
            return [AiClient::mask(match ($name) {
                'run_report' => $this->report((string) ($in['report'] ?? ''), (string) ($in['from'] ?? ''), (string) ($in['to'] ?? '')),
                'find_products' => $this->products((string) ($in['query'] ?? '')),
                'order_status' => $this->order((string) ($in['order_no'] ?? '')),
            }), false];
        } catch (Throwable $e) {
            report($e);

            return ['This could not be looked up.', true];
        }
    }

    private function report(string $key, string $from, string $to): string
    {
        [$cat, $slug] = explode('.', $key, 2) + ['', ''];
        if (! MisReports::canAccess() || ! MisReports::allowed($cat, $slug)) {
            return 'This user may not see this report.';
        }
        foreach ([$from, $to] as $d) {
            if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return 'Give both dates as YYYY-MM-DD.';
            }
        }
        if (abs(Carbon::parse($from)->diffInDays(Carbon::parse($to))) > 1100) {
            return 'Use at most 3 years at a time.';
        }
        $r = new MisReport($from, $to, MisReports::ownOnly() ? auth()->id() : null);
        $t = $r->run($cat, $slug);
        $cols = $t['cols'];
        $cell = fn ($row, $k) => str_replace(['|', "\n"], ['/', ' '], strip_tags(MisReport::format(is_array($row[$k] ?? null) ? implode(', ', array_filter($row[$k], 'is_scalar')) : ($row[$k] ?? null), $t['types'][$k] ?? null)));
        $line = fn ($row) => collect(array_keys($cols))->map(fn ($k) => $cell($row, $k))->implode(' | ');
        $out = [MisReport::title($cat, $slug).", $from to $to".(MisReports::ownOnly() ? ' (only this user\'s own sales)' : '')];
        foreach ($t['cards'] ?? [] as $c) {
            $out[] = $c[0].': '.strip_tags(MisReport::format($c[1], $c[2] ?? null)).(($c[3] ?? '') !== '' ? ' ('.strip_tags((string) $c[3]).')' : '');
        }
        $out[] = implode(' | ', $cols);
        $rows = array_slice($t['rows'], 0, self::MAX_ROWS);
        foreach ($rows as $row) {
            $out[] = $line((array) $row);
        }
        if (! $rows) {
            $out[] = '(no rows)';
        }
        if (count($t['rows']) > self::MAX_ROWS) {
            $out[] = '('.(count($t['rows']) - self::MAX_ROWS).' more rows are not shown; the total below covers all rows)';
        }
        if ($t['total']) {
            $out[] = 'TOTAL: '.$line((array) $t['total']);
        }
        if ($t['note']) {
            $out[] = 'Note: '.strip_tags((string) $t['note']);
        }

        return implode("\n", $out);
    }

    private function products(string $q): string
    {
        if (trim($q) === '') {
            return 'Give a word to search.';
        }
        $rows = ProductSearch::apply(Product::visible(), mb_substr($q, 0, 80))->with('variants')->limit(12)->get();

        return $rows->isEmpty() ? 'No product found.' : $rows->map(function (Product $p) {
            $now = $p->effectivePrice();
            $options = $p->has_variants ? $p->variants->map(fn ($v) => collect($v->options)->filter()->implode('/').($v->stock > 0 ? '' : ' (out of stock)'))->filter()->implode(', ') : '';

            return $p->name.' | price '.number_format($now).' Tk'.($now < (float) $p->price ? ' (regular '.number_format((float) $p->price).' Tk)' : '').' | '.($p->totalStock() > 0 ? 'in stock' : ($p->preorder ? 'pre-order' : 'out of stock')).($options ? ' | options: '.$options : '');
        })->implode("\n");
    }

    private function order(string $no): string
    {
        $o = Order::with(['items', 'shipments'])->where('order_no', ltrim(trim($no), '#'))->first();
        if (! $o || (\App\Support\Branches::apply(Order::whereKey($o->id), 'branch_id')->doesntExist())) {
            return 'Order not found.';
        }

        return self::orderLine($o)."\nProducts: ".$o->items->map(fn ($i) => $i->product_name.' x '.\App\Support\Qty::label($i->qty, $i->unit ?? null))->implode(', ');
    }

    public static function orderLine(Order $o): string
    {
        $s = $o->shipments->sortByDesc('id')->first();

        return 'Order '.$o->order_no.' | '.$o->created_at->format('Y-m-d').' | '.(Order::STATUSES[$o->status] ?? $o->status).' | total '.number_format((float) $o->total).' Tk'
            .($s ? ' | courier '.$s->courier.($s->status ? ' ('.$s->status.')' : '') : '');
    }
}
