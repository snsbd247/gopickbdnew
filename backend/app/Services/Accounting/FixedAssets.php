<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\FixedAsset;
use App\Models\FixedAssetDepreciation;
use App\Models\FixedAssetPayment;
use App\Models\User;
use App\Support\Modules;
use App\Sync\Node;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * স্থায়ী সম্পদ (plan.md §১৪.ট-৮)। Straight-line: বাকি অবচয় ÷ বাকি মাস — শেষ মাসে পয়সা মেলে, মেয়াদ বদলালেও ঠিক থাকে।
 * কেনার মাস পুরো মাস ধরা হয়, বিক্রির মাস ধরা হয় না। এক মাসের অবচয় মাস শেষ হলে সেই মাসের শেষ তারিখে বসে।
 */
class FixedAssets
{
    public const MODULE = 'fixed_assets';
    public const PREFIX = 'FA-';

    public function __construct(private Ledger $ledger, private ChartOfAccounts $coa) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && AutoPoster::on() && ! Node::isLocal();
    }

    /** আগে থেকে থাকা সম্পদে খাতায় ওঠার আগে কত অবচয় হয়ে গেছে (পরামর্শ) */
    public static function usedUp(float $cost, float $salvage, float $years, CarbonInterface|string $bought, CarbonInterface|string $book): float
    {
        $total = (int) round($years * 12);
        if ($total < 1 || $cost <= $salvage) {
            return 0.0;
        }

        return round(($cost - $salvage) * min(max(self::months($bought, $book), 0), $total) / $total, 2);
    }

    private static function months(CarbonInterface|string $from, CarbonInterface|string $to): int
    {
        $a = Carbon::parse($from);
        $b = Carbon::parse($to);

        return ($b->year - $a->year) * 12 + $b->month - $a->month;
    }

    /** এক মাসে কত অবচয় বসবে (0 = আর নেই) */
    public function amountFor(FixedAsset $a, CarbonInterface $month): float
    {
        $left = round($a->cost - $a->salvage - $a->accumulated, 2);
        $total = (int) round($a->life_years * 12);
        if ($left <= 0 || $total < 1) {
            return 0.0;
        }
        $remaining = max(1, $total - self::months($a->purchase_date, $month));

        return $remaining === 1 ? $left : min($left, round($left / $remaining, 2));
    }

    /** @param  array<string, mixed>  $d */
    public function create(array $d, ?User $by): FixedAsset
    {
        $with = (string) ($d['bought_with'] ?? FixedAsset::MONEY);
        $cost = round((float) $d['cost'], 2);
        $salvage = round((float) ($d['salvage'] ?? 0), 2);
        $years = (float) ($d['life_years'] ?? 0);
        $bought = Carbon::parse($d['purchase_date'])->startOfDay();
        $opening = $with === FixedAsset::OPENING;
        $book = $opening ? Carbon::parse($d['book_date'] ?? today())->startOfDay() : $bought;
        $used = $opening ? round((float) ($d['opening_depreciation'] ?? 0), 2) : 0.0;

        $this->must($cost > 0, 'Enter the price.');
        $this->must($salvage >= 0 && $salvage <= $cost, 'The value at the end cannot be more than the price.');
        $this->must(! $bought->isFuture() && ! $book->isFuture(), 'The date cannot be in the future.');
        $this->must($book->gte($bought), 'It cannot enter the books before it was bought.');
        $this->must($used >= 0 && $used <= round($cost - $salvage, 2), 'Depreciation so far is more than the price minus the value at the end.');
        $this->must($with !== FixedAsset::MONEY || Account::postable()->where('is_cash_bank', true)->whereKey($d['account_id'] ?? 0)->exists(), 'Choose the account the money came from.');
        $this->must($with !== FixedAsset::SUPPLIER || ! empty($d['supplier_id']), 'Choose the supplier.');

        $asset = DB::transaction(function () use ($d, $with, $cost, $salvage, $years, $bought, $book, $used, $by) {
            $last = FixedAsset::withoutGlobalScope('branch')->lockForUpdate()->orderByDesc('id')->value('asset_no');
            $a = FixedAsset::create([
                'asset_no' => self::PREFIX.str_pad((string) ($last ? (int) substr((string) $last, strlen(self::PREFIX)) + 1 : 1), 5, '0', STR_PAD_LEFT),
                'purchase_date' => $bought, 'book_date' => $book, 'cost' => $cost, 'salvage' => $salvage, 'life_years' => $years,
                'opening_depreciation' => $used, 'accumulated' => $used, 'bought_with' => $with, 'created_by' => $by?->id,
                'account_id' => $with === FixedAsset::MONEY ? $d['account_id'] : null, 'supplier_id' => $with === FixedAsset::SUPPLIER ? $d['supplier_id'] : null,
            ] + $this->details($d));

            $lines = [['account' => $this->coa->get('fixed_assets'), 'debit' => $cost, 'memo' => $a->asset_no]];
            if ($with === FixedAsset::OPENING) {
                $lines[] = ['account' => $this->coa->get('accumulated_depreciation'), 'credit' => $used, 'memo' => $a->asset_no];
                $lines[] = ['account' => $this->coa->get('opening_equity'), 'credit' => round($cost - $used, 2)];
            } else {
                $lines[] = $with === FixedAsset::SUPPLIER
                    ? ['account' => $this->coa->get('supplier_payable'), 'credit' => $cost, 'supplier_id' => $a->supplier_id, 'memo' => $a->asset_no]
                    : ['account' => (int) $a->account_id, 'credit' => $cost, 'memo' => $a->asset_no];
            }
            $this->post($book, $lines, $a, 'asset.bought', 'Asset '.$a->asset_no.' — '.$a->name, $a);

            return $a;
        });
        $this->catchUp($asset, today()->startOfMonth()->subMonth());

        return $asset->refresh();
    }

    /** নাম, ধরন, কার কাছে, মেয়াদ — দাম আর কেনার ধরন নয় (ভুল হলে মুছে আবার) */
    public function update(FixedAsset $a, array $d): FixedAsset
    {
        return DB::transaction(function () use ($a, $d) {
            $a = $this->lock($a);
            $data = $this->details($d);
            if ($a->isActive()) {
                $data['salvage'] = round((float) ($d['salvage'] ?? $a->salvage), 2);
                $data['life_years'] = (float) ($d['life_years'] ?? $a->life_years);
                $this->must($data['salvage'] >= 0 && $data['salvage'] <= $a->cost, 'The value at the end cannot be more than the price.');
            }
            $a->update($data);

            return $a;
        });
    }

    private function details(array $d): array
    {
        return array_intersect_key($d, array_flip(['name', 'category', 'serial', 'employee_id', 'note'])) + (empty($d['branch_id']) ? [] : ['branch_id' => (int) $d['branch_id']]);
    }

    /** শেষ হওয়া সব মাসের অবচয় — বাদ পড়া মাসও ধরে। ফেরত: কয়টা এন্ট্রি বসল। */
    public function runDue(): int
    {
        if (! self::on()) {
            return 0;
        }
        $until = today()->startOfMonth()->subMonth();
        $n = 0;
        FixedAsset::withoutGlobalScope('branch')->where('status', FixedAsset::ACTIVE)->where('life_years', '>', 0)
            ->whereRaw('cost - salvage - accumulated > 0')->eachById(function (FixedAsset $a) use ($until, &$n) {
                try {
                    $n += $this->catchUp($a, $until);
                } catch (Throwable $e) {
                    report($e); // একটার সমস্যা বাকিগুলো আটকায় না
                }
            });

        return $n;
    }

    public function catchUp(FixedAsset $asset, CarbonInterface $until): int
    {
        return DB::transaction(function () use ($asset, $until) {
            $a = $this->lock($asset);
            if (! $a->isActive()) {
                return 0;
            }
            $last = $a->depreciations()->max('month');
            $m = $last ? Carbon::parse($last)->addMonthNoOverflow()->startOfMonth() : $a->book_date->copy()->startOfMonth();
            for ($n = 0; $m->lte($until) && ($amt = $this->amountFor($a, $m)) > 0; $m = $m->copy()->addMonth()) {
                $dep = $a->depreciations()->create(['month' => $m, 'amount' => $amt]);
                $this->post($m->copy()->endOfMonth(), [
                    ['account' => $this->coa->get('depreciation'), 'debit' => $amt, 'memo' => $a->asset_no],
                    ['account' => $this->coa->get('accumulated_depreciation'), 'credit' => $amt, 'memo' => $a->asset_no],
                ], $dep, 'asset.depreciation', 'Depreciation '.$m->format('M Y').' — '.$a->name.' ('.$a->asset_no.')', $a);
                $a->accumulated = round($a->accumulated + $amt, 2);
                $n++;
            }
            $a->save();

            return $n;
        });
    }

    public function paySupplier(FixedAsset $asset, float $amount, int $accountId, CarbonInterface|string $on, ?string $ref, ?User $by): FixedAssetPayment
    {
        return DB::transaction(function () use ($asset, $amount, $accountId, $on, $ref, $by) {
            $a = $this->lock($asset);
            $amount = round($amount, 2);
            $this->must($amount > 0 && $amount <= $a->due(), 'Enter an amount up to the due (৳'.number_format($a->due(), 2).').');
            $this->must(Account::postable()->where('is_cash_bank', true)->whereKey($accountId)->exists(), 'Choose the account the money came from.');
            $p = $a->payments()->create(['paid_on' => $on, 'amount' => $amount, 'account_id' => $accountId, 'reference' => $ref, 'created_by' => $by?->id]);
            $a->update(['supplier_paid' => round($a->supplier_paid + $amount, 2)]);
            $this->post($on, [
                ['account' => $this->coa->get('supplier_payable'), 'debit' => $amount, 'supplier_id' => $a->supplier_id, 'memo' => $a->asset_no],
                ['account' => $accountId, 'credit' => $amount, 'memo' => $ref],
            ], $p, 'asset.supplier_paid', 'Payment to '.$a->supplier?->name.' for '.$a->asset_no, $a);

            return $p;
        });
    }

    /** বিক্রি (টাকা আসে) বা বাতিল (নষ্ট/হারানো): খাতার দামের সাথে পার্থক্য লাভ বা ক্ষতি */
    public function dispose(FixedAsset $asset, CarbonInterface|string $on, float $amount, ?int $accountId, ?string $note): FixedAsset
    {
        $on = Carbon::parse($on)->startOfDay();
        $amount = round($amount, 2);

        return DB::transaction(function () use ($asset, $on, $amount, $accountId, $note) {
            $a = $this->lock($asset);
            $this->must($a->isActive(), 'This asset is already '.mb_strtolower(FixedAsset::STATES[$a->status][0]).'.');
            $this->must(! $on->isFuture() && $on->gte($a->book_date), 'Choose a date between '.$a->book_date->format('d M Y').' and today.');
            $this->must($amount >= 0, 'The price cannot be negative.');
            $this->must($amount == 0.0 || Account::postable()->where('is_cash_bank', true)->whereKey($accountId ?? 0)->exists(), 'Choose the account the money went to.');
            $this->catchUp($a, $on->copy()->startOfMonth()->subMonth());
            $a->refresh();

            $gain = round($amount - $a->bookValue(), 2);
            $lines = [
                ['account' => $this->coa->get('accumulated_depreciation'), 'debit' => $a->accumulated, 'memo' => $a->asset_no],
                ['account' => $this->coa->get('fixed_assets'), 'credit' => $a->cost, 'memo' => $a->asset_no],
            ];
            if ($amount > 0) {
                $lines[] = ['account' => $accountId, 'debit' => $amount, 'memo' => $a->asset_no];
            }
            if ($gain != 0.0) {
                $lines[] = $gain > 0 ? ['account' => $this->coa->get('asset_gain'), 'credit' => $gain] : ['account' => $this->coa->get('asset_loss'), 'debit' => -$gain];
            }
            $this->post($on, $lines, $a, 'asset.disposed', ($amount > 0 ? 'Sold ' : 'Written off ').$a->asset_no.' — '.$a->name, $a);
            $a->update(['status' => $amount > 0 ? FixedAsset::SOLD : FixedAsset::WRITTEN_OFF, 'disposed_on' => $on, 'disposal_amount' => $amount,
                'note' => mb_substr(trim($a->note.($note ? "\n".$note : '')), 0, 1000) ?: null]);

            return $a;
        });
    }

    public function undoDispose(FixedAsset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $a = $this->lock($asset);
            $this->must(! $a->isActive(), 'This asset is in use.');
            $this->reverse($a, 'asset.disposed', 'Sale or write-off undone');
            $a->update(['status' => FixedAsset::ACTIVE, 'disposed_on' => null, 'disposal_amount' => null]);
        });
    }

    /** ভুল করে তোলা সম্পদ: সব এন্ট্রি উল্টে (খাতায় থাকে) সম্পদটা মোছা */
    public function remove(FixedAsset $asset): void
    {
        DB::transaction(function () use ($asset) {
            $a = $this->lock($asset);
            $why = 'Asset '.$a->asset_no.' removed (entered by mistake)';
            $this->reverse($a, 'asset.disposed', $why);
            $a->payments->each(fn ($p) => $this->reverse($p, 'asset.supplier_paid', $why));
            $a->depreciations->each(fn ($d) => $this->reverse($d, 'asset.depreciation', $why));
            $this->reverse($a, 'asset.bought', $why);
            $a->delete();
        });
    }

    /** মাসের অবচয় আগের মাসেরই থাকে — তাই মূল তারিখেই উল্টো (লক থাকলে লকের পরদিন) */
    private function reverse($source, string $event, string $why): void
    {
        $e = $this->ledger->find($source, $event);
        if ($e && ! $e->is_reversed) {
            $this->ledger->reverse($e, $why, $e->entry_date);
            $e->update(['source_event' => $event.'#'.$e->id]);
        }
    }

    /** @return array{owned: Collection, gone: Collection, from: Carbon} তারিখে খাতার অবস্থা + এই অর্থবছরে বিক্রি/বাতিল */
    public function register(CarbonInterface|string $on): array
    {
        $on = Carbon::parse($on)->startOfDay();
        $from = AccountingReports::fiscalYearStart($on);
        $all = FixedAsset::with(['employee:id,name', 'supplier:id,name', 'branch:id,name'])->withSum(['depreciations as dep_sum' => fn ($q) => $q->where('month', '<=', $on->copy()->addDay()->startOfMonth()->subMonth())], 'amount')
            ->where('book_date', '<=', $on)->orderBy('category')->orderBy('id')->get();
        $row = function (FixedAsset $a) {
            $acc = round($a->opening_depreciation + (float) $a->dep_sum, 2);

            return (object) ['asset' => $a, 'accumulated' => $acc, 'value' => round($a->cost - $acc, 2),
                'result' => $a->disposed_on ? round((float) $a->disposal_amount - ($a->cost - $a->accumulated), 2) : null];
        };

        return ['from' => $from, 'owned' => $all->filter(fn ($a) => ! $a->disposed_on || $a->disposed_on->gt($on))->map($row)->values(),
            'gone' => $all->filter(fn ($a) => $a->disposed_on && $a->disposed_on->betweenIncluded($from, $on))->map($row)->values()];
    }

    private function post(CarbonInterface|string $on, array $lines, $source, string $event, string $text, FixedAsset $a): void
    {
        $this->ledger->post($on, $lines, ['type' => 'auto', 'source' => $source, 'event' => $event, 'narration' => $text, 'branch_id' => $a->branch_id]);
    }

    private function lock(FixedAsset $a): FixedAsset
    {
        return FixedAsset::withoutGlobalScope('branch')->lockForUpdate()->findOrFail($a->id);
    }

    private function must(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new RuntimeException($message);
        }
    }
}
