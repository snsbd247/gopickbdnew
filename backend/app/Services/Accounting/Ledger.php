<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Services\Settings\SettingsRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ডাবল-এন্ট্রি পোস্টিং ইঞ্জিন (ফেজ ১০)।
 * - প্রতিটা এন্ট্রিতে ডেবিট = ক্রেডিট, শূন্য নয়, গ্রুপ/বন্ধ হিসাবে নয়।
 * - লক তারিখ (`accounting.lock_date`) বা তার আগে কোনো এন্ট্রি/বদল/মোছা নয় — ভুল ঠিক হয় উল্টো এন্ট্রিতে।
 * - অটো-এন্ট্রি (source + event) একবারই হয় — দুবার ডাকলে আগেরটা ফেরত দেয়।
 */
class Ledger
{
    public const LOCK_KEY = 'accounting.lock_date';

    public function __construct(private SettingsRepository $settings) {}

    public function lockDate(): ?Carbon
    {
        $d = $this->settings->get(self::LOCK_KEY);

        return $d ? Carbon::parse($d)->endOfDay() : null;
    }

    public function isLocked(CarbonInterface|string $date): bool
    {
        $lock = $this->lockDate();

        return $lock !== null && Carbon::parse($date)->startOfDay()->lte($lock);
    }

    /**
     * @param  array<int, array{account: Account|int, debit?: float|string|null, credit?: float|string|null, memo?: ?string, supplier_id?: ?int, customer_id?: ?int}>  $lines
     * @param  array{type?: string, narration?: ?string, source?: ?Model, event?: ?string, created_by?: ?int, reversal_of_id?: ?int}  $meta
     */
    public function post(CarbonInterface|string $date, array $lines, array $meta = []): JournalEntry
    {
        $date = Carbon::parse($date)->startOfDay();
        $source = $meta['source'] ?? null;
        $event = $meta['event'] ?? null;

        if ($source && $event && ($existing = $this->find($source, $event))) {
            return $existing;
        }
        if ($this->isLocked($date)) {
            if (($meta['type'] ?? null) !== 'auto') {
                throw new AccountingException('The books are locked up to '.$this->lockDate()->toDateString().'. Use a date after that.');
            }
            $date = $this->lockDate()->copy()->addDay()->startOfDay(); // অটো-এন্ট্রি লকের পরের দিনে
        }

        [$clean, $dr] = $this->normalize($lines, $meta['type'] ?? 'journal');

        return DB::transaction(function () use ($date, $clean, $meta, $source, $event, $dr) {
            $entry = JournalEntry::create([
                'entry_no' => $this->nextNumber($meta['type'] ?? 'journal', $date),
                'entry_date' => $date,
                'type' => $meta['type'] ?? 'journal',
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'source_event' => $event,
                'narration' => isset($meta['narration']) ? mb_substr((string) $meta['narration'], 0, 500) : null,
                'total' => round($dr, 2),
                'reversal_of_id' => $meta['reversal_of_id'] ?? null,
                // শাখা: উৎসের (অর্ডার/শিফট/খরচ...) শাখা, না থাকলে বর্তমান শাখা (Multi-branch)
                'branch_id' => $meta['branch_id'] ?? \App\Support\Branches::of($source) ?? \App\Support\Branches::currentId(),
                'created_by' => $meta['created_by'] ?? auth()->id(),
            ]);
            $entry->lines()->createMany($clean);

            return $entry->load('lines');
        });
    }

    /**
     * লাইন যাচাই: ঋণাত্মক নয়, এক লাইনে দুদিক নয়, সক্রিয় হিসাব, ডেবিট = ক্রেডিট, আর ভাউচারের ধরনের নিয়ম।
     *
     * @return array{0: array<int, array>, 1: float}
     */
    public function normalize(array $lines, string $type = 'journal'): array
    {
        $clean = [];
        $dr = 0.0;
        $cr = 0.0;
        $cashDr = $cashCr = $nonCash = 0;
        foreach ($lines as $l) {
            $d = round((float) ($l['debit'] ?? 0), 2);
            $c = round((float) ($l['credit'] ?? 0), 2);
            if ($d < 0 || $c < 0) {
                throw new AccountingException('Debit and credit cannot be negative.');
            }
            if ($d == 0.0 && $c == 0.0) {
                continue; // শূন্য লাইন বাদ
            }
            if ($d > 0 && $c > 0) {
                throw new AccountingException('A line cannot have both debit and credit.');
            }
            $acc = $l['account'] instanceof Account ? $l['account'] : Account::find($l['account'] ?? null);
            if (! $acc || $acc->is_group || ! $acc->is_active) {
                throw new AccountingException('Choose an active (non-group) account on every line.');
            }
            $acc->is_cash_bank ? ($d > 0 ? $cashDr++ : $cashCr++) : $nonCash++;
            $clean[] = [
                'account_id' => $acc->id, 'debit' => $d, 'credit' => $c, 'memo' => $l['memo'] ?? null,
                'supplier_id' => $l['supplier_id'] ?? null, 'customer_id' => $l['customer_id'] ?? null,
            ];
            $dr += $d;
            $cr += $c;
        }
        if (count($clean) < 2 || $dr <= 0) {
            throw new AccountingException('An entry needs at least one debit and one credit line.');
        }
        if (abs($dr - $cr) > 0.009) {
            throw new AccountingException(sprintf('Debit (%.2f) and credit (%.2f) must be equal.', $dr, $cr));
        }
        match ($type) {
            'payment' => $cashCr > 0 || throw new AccountingException('A payment voucher must pay out of a cash / bKash / bank account (credit side).'),
            'receipt' => $cashDr > 0 || throw new AccountingException('A receipt voucher must receive into a cash / bKash / bank account (debit side).'),
            'contra' => $nonCash === 0 || throw new AccountingException('A contra voucher can only move money between cash / bKash / bank accounts.'),
            default => null,
        };

        return [$clean, round($dr, 2)];
    }

    /** হাতে দেয়া ভাউচার বদলানো (লক তারিখের আগে নয়, অটো-এন্ট্রি নয়) */
    public function update(JournalEntry $entry, CarbonInterface|string $date, array $lines, ?string $narration): JournalEntry
    {
        $this->assertEditable($entry);
        $date = Carbon::parse($date)->startOfDay();
        if ($this->isLocked($date)) {
            throw new AccountingException('The books are locked up to '.$this->lockDate()->toDateString().'.');
        }
        [$clean, $dr] = $this->normalize($lines, $entry->type);

        return DB::transaction(function () use ($entry, $date, $clean, $dr, $narration) {
            $entry->lines()->delete();
            $entry->lines()->createMany($clean);
            $entry->update(['entry_date' => $date, 'narration' => $narration ? mb_substr($narration, 0, 500) : null, 'total' => $dr]);

            return $entry->load('lines');
        });
    }

    public function delete(JournalEntry $entry): void
    {
        $this->assertEditable($entry);
        $entry->delete();
    }

    public function assertEditable(JournalEntry $entry): void
    {
        if (! $entry->isManual()) {
            throw new AccountingException('Automatic entries change only through their order, payment or purchase.');
        }
        if ($entry->is_reversed || $entry->reversal_of_id) {
            throw new AccountingException('Reversed entries cannot be changed.');
        }
        if ($this->isLocked($entry->entry_date)) {
            throw new AccountingException('This entry is in a locked period (up to '.$this->lockDate()->toDateString().'). Post a correcting entry instead.');
        }
    }

    public function find(Model $source, string $event): ?JournalEntry
    {
        return JournalEntry::withoutGlobalScope('branch')->where('source_type', $source->getMorphClass())->where('source_id', $source->getKey())
            ->where('source_event', $event)->first();
    }

    /** উল্টো এন্ট্রি (লক থাকলে আজকের তারিখে) */
    public function reverse(JournalEntry $entry, ?string $reason = null, CarbonInterface|string|null $date = null): JournalEntry
    {
        if ($entry->is_reversed) {
            return $entry->reversal()->firstOrFail();
        }
        $date = Carbon::parse($date ?? now());
        if ($date->lt($entry->entry_date)) {
            $date = Carbon::parse($entry->entry_date);
        }
        if ($this->isLocked($date)) {
            $date = $this->lockDate()->copy()->addDay();
        }

        return DB::transaction(function () use ($entry, $reason, $date) {
            $rev = $this->post($date, $entry->lines->map(fn ($l) => [
                'account' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo,
                'supplier_id' => $l->supplier_id, 'customer_id' => $l->customer_id,
            ])->all(), [
                'type' => $entry->type === 'auto' ? 'auto' : 'journal',
                'narration' => 'Reversal of '.$entry->entry_no.($reason ? ' — '.$reason : ''),
                'source' => $entry->source_type ? $entry->source : null,
                'event' => $entry->source_event ? $entry->source_event.'.rev'.$entry->id : null,
                'reversal_of_id' => $entry->id,
                'branch_id' => $entry->branch_id,
            ]);
            $entry->update(['is_reversed' => true]);

            return $rev;
        });
    }

    /** source+event-এর এন্ট্রি থাকলে উল্টে দেয় (যেমন ডেলিভারির পর রিটার্ন, COD "Undo")। $sameDate: মূল এন্ট্রির তারিখেই (ভুল সংশোধন — অন্য মাসে গড়ায় না) */
    public function reverseFor(Model $source, string $event, ?string $reason = null, bool $sameDate = false): ?JournalEntry
    {
        $e = $this->find($source, $event);
        if (! $e || $e->is_reversed) {
            return null;
        }
        $rev = $this->reverse($e, $reason, $sameDate ? $e->entry_date : null);
        // আবার একই ঘটনা ঘটলে (যেমন আবার ডেলিভারি) নতুন এন্ট্রি যেন হয় — পুরোনোটার event নাম বদলে রাখি
        $e->update(['source_event' => $event.'#'.$e->id]);

        return $rev;
    }

    public function nextNumber(string $type, CarbonInterface $date): string
    {
        $prefix = match ($type) {
            'payment' => 'PV', 'receipt' => 'RV', 'contra' => 'CV', 'auto' => 'AJ', 'opening' => 'OB', 'closing' => 'CL', default => 'JV',
        };
        $base = $prefix.'-'.\App\Sync\Node::tag().$date->format('ym').'-'; // শাখার PC-তে শাখার কোড (অফলাইন সিংক — নম্বর কখনো মেলে না)
        $last = JournalEntry::withoutGlobalScope('branch')->where('entry_no', 'like', $base.'%')->lockForUpdate()
            ->orderByRaw('length(entry_no) desc, entry_no desc')->value('entry_no'); // লেখা হিসেবে সাজালে 9999-এর পর 10000 আগে পড়ে, নম্বর আটকে যায়
        $n = $last ? ((int) substr($last, strlen($base))) + 1 : 1;

        return $base.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /**
     * সব হিসাবের ডেবিট/ক্রেডিট যোগফল এক কুয়েরিতে।
     *
     * @return array<int, array{d: float, c: float}>
     */
    public function totals(CarbonInterface|string|null $to = null, CarbonInterface|string|null $from = null, bool $withClosing = true): array
    {
        $q = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->when(! $withClosing, fn ($q) => $q->where('e.type', '!=', 'closing')); // লাভ-ক্ষতি: বছর বন্ধের এন্ট্রি বাদ
        \App\Support\Branches::apply($q, 'e.branch_id'); // শাখা বাছা থাকলে শুধু সেই শাখার হিসাব
        if ($from) {
            $q->where('e.entry_date', '>=', Carbon::parse($from)->toDateString());
        }
        if ($to) {
            $q->where('e.entry_date', '<=', Carbon::parse($to)->toDateString());
        }

        return $q->groupBy('l.account_id')->selectRaw('l.account_id, sum(l.debit) as d, sum(l.credit) as c')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->account_id => ['d' => (float) $r->d, 'c' => (float) $r->c]])->all();
    }

    /** totals() থেকে একটা হিসাবের স্বাভাবিক-দিকের ব্যালেন্স */
    public static function natural(Account $a, array $totals): float
    {
        $t = $totals[$a->id] ?? ['d' => 0.0, 'c' => 0.0];

        return round($a->isDebitNature() ? $t['d'] - $t['c'] : $t['c'] - $t['d'], 2);
    }

    /** একটা হিসাবের ব্যালেন্স (স্বাভাবিক দিকে ধনাত্মক) */
    public function balance(Account $a, CarbonInterface|string|null $to = null, CarbonInterface|string|null $from = null): float
    {
        $q = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('l.account_id', $a->id);
        \App\Support\Branches::apply($q, 'e.branch_id');
        if ($from) {
            $q->where('e.entry_date', '>=', Carbon::parse($from)->toDateString());
        }
        if ($to) {
            $q->where('e.entry_date', '<=', Carbon::parse($to)->toDateString());
        }
        $r = $q->selectRaw('coalesce(sum(l.debit),0) as d, coalesce(sum(l.credit),0) as c')->first();

        return round($a->isDebitNature() ? $r->d - $r->c : $r->c - $r->d, 2);
    }
}
