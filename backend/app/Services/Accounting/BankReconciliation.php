<?php

namespace App\Services\Accounting;

use App\Models\Account;
use App\Models\BankLineMatch;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\User;
use App\Services\Settings\SettingsRepository;
use App\Support\Branches;
use App\Support\Modules;
use App\Sync\Node;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Bank reconciliation (plan.md §১৪.ট-৯): স্টেটমেন্ট আপলোড → নিজে থেকে মিল (একই টাকা, ±৩ দিন) → বাকিগুলো হাতে বা নতুন এন্ট্রি।
 * একটা ব্যাংক হিসাব সব শাখার, তাই এখানে সব শাখার এন্ট্রি দেখা হয় (শাখা-বাছাই খাটে না)।
 */
class BankReconciliation
{
    public const MODULE = 'bank_recon';
    public const DAYS = 3;
    /** হাতে মেলানোর তালিকায় কত দিন আগে-পরের এন্ট্রি */
    public const REACH = 60;

    public function __construct(private Ledger $ledger, private ChartOfAccounts $coa, private SettingsRepository $settings) {}

    public static function on(): bool
    {
        return Modules::enabled(self::MODULE) && AutoPoster::on() && ! Node::isLocal();
    }

    /** ব্যাংক, বিকাশ, নগদ (হাতের ক্যাশ নয়) @return array<int, string> */
    public function accounts(): array
    {
        $this->coa->ensure();

        return Account::postable()->where('is_cash_bank', true)
            ->where(fn ($q) => $q->whereNull('system_key')->orWhere(fn ($w) => $w->where('system_key', '!=', 'cash')->where('system_key', 'not like', 'branch_cash:%')))
            ->orderByRaw("system_key = 'bank' desc")->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->name])->all();
    }

    // ---------- ফাইল পড়া

    /**
     * কোন কলামে কী — আগের বার যা বাছা হয়েছিল (শিরোনাম একই থাকলে), নয়তো শিরোনাম দেখে অনুমান।
     *
     * @return array{header:int, date:?int, desc:?int, out:?int, in:?int, amount:?int, type:?int, balance:?int, order:string}
     */
    public function guess(Account $a, array $rows): array
    {
        $words = [
            'date' => ['transaction date', 'txn date', 'trans date', 'posting date', 'date'],
            'desc' => ['description', 'particulars', 'narration', 'details', 'remarks', 'reference', 'transaction'],
            'out' => ['withdrawal', 'withdraw', 'debit', 'paid out', 'money out', 'dr'],
            'in' => ['deposit', 'credit', 'paid in', 'money in', 'cr'],
            'amount' => ['amount'],
            'type' => ['dr/cr', 'cr/dr', 'debit/credit', 'type'],
            'balance' => ['running balance', 'closing balance', 'balance'],
        ];
        $best = ['header' => 0, 'score' => -1, 'map' => []];
        foreach (array_slice($rows, 0, 25, true) as $i => $r) {
            $map = [];
            $low = array_map(fn ($c) => mb_strtolower($c), $r);
            foreach (['date', 'type', 'balance', 'out', 'in', 'amount', 'desc'] as $k) {
                foreach ($words[$k] as $w) {
                    foreach ($low as $c => $text) {
                        if (! isset($map[$k]) && mb_strlen($text) <= 40 && ! in_array($c, $map, true) && preg_match('/(^|[^a-z])'.preg_quote($w, '/').'s?([^a-z]|$)/', $text)) {
                            $map[$k] = $c;
                        }
                    }
                }
            }
            $score = isset($map['date']) ? count($map) : 0;
            if ($score > $best['score']) {
                $best = ['header' => $i, 'score' => $score, 'map' => $map];
            }
        }
        $map = $best['map'] + array_fill_keys(array_keys($words), null);
        if ($map['out'] !== null && $map['in'] !== null) {
            $map['amount'] = $map['type'] = null;
        }
        $guess = ['header' => $best['header']] + $map;

        $old = json_decode((string) $this->settings->get($this->mapKey($a)), true);
        if (is_array($old) && ($old['head'] ?? null) === $this->headKey($rows, $guess['header'])) {
            $guess = array_intersect_key($old['map'], $guess) + $guess;
        }

        return $guess + ['order' => $old['map']['order'] ?? $this->order($rows, $guess)];
    }

    private function mapKey(Account $a): string
    {
        return 'bank_recon.map.'.$a->id;
    }

    private function headKey(array $rows, int $header): string
    {
        return mb_strtolower(implode('|', $rows[$header] ?? []));
    }

    /** 03/04/2026: বাংলাদেশে দিন আগে; মাঝের সংখ্যা কোথাও ১২-র বেশি হলে মাস আগে */
    private function order(array $rows, array $map): string
    {
        foreach ($map['date'] === null ? [] : array_slice($rows, $map['header'] + 1) as $r) {
            if (preg_match('#^\d{1,2}[/.\-](\d{1,2})[/.\-]\d{2,4}#', $r[$map['date']] ?? '', $m) && (int) $m[1] > 12) {
                return 'mdy';
            }
        }

        return 'dmy';
    }

    public static function date(string $v, string $order = 'dmy'): ?Carbon
    {
        $v = trim($v);
        try {
            if (preg_match('#^(\d{4})[/.\-](\d{1,2})[/.\-](\d{1,2})#', $v, $m)) {
                [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            } elseif (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4}|\d{2})(\D|$)#', $v, $m)) {
                $y = (int) $m[3] + (strlen($m[3]) === 2 ? 2000 : 0);
                [$d, $mo] = $order === 'mdy' ? [(int) $m[2], (int) $m[1]] : [(int) $m[1], (int) $m[2]];
            } elseif (preg_match('/^\d{5}(\.\d+)?$/', $v)) { // Excel-এর তারিখ সংখ্যা হিসেবে
                return Carbon::create(1899, 12, 30)->addDays((int) $v);
            } elseif (preg_match('/^\d{1,2}[\s\-]?[a-z]{3,9}[\s\-,]*\d{2,4}|^[a-z]{3,9}\s+\d{1,2},?\s+\d{4}/i', $v, $m)) {
                $c = Carbon::parse(preg_replace('/^(\d{1,2})[\s\-]?([a-z]{3,9})[\s\-,]*(\d{2})$/i', '$1 $2 20$3', $m[0]));
                [$y, $mo, $d] = [$c->year, $c->month, $c->day];
            } else {
                return null;
            }

            return checkdate($mo, $d, $y) && $y >= 2000 && $y <= 2100 ? Carbon::create($y, $mo, $d) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** "1,234.50", "(500)", "-500", "500.00 Dr", "৳ 500" → সংখ্যা; লেখা হলে null */
    public static function number(?string $v): ?float
    {
        $v = trim((string) $v);
        if ($v === '' || ! preg_match('/\d/', $v)) {
            return null;
        }
        $neg = (bool) preg_match('/^\(.*\)$|-|(^|[^a-z])dr\.?$/i', $v);
        $n = preg_replace('/^(bdt|tk\.?|৳)|[\s,()\-+]|(bdt|tk\.?|৳|dr\.?|cr\.?)$/iu', '', preg_replace('/\s+/', '', $v));
        $n = preg_replace('/(dr|cr)\.?$/i', '', $n);

        return is_numeric($n) ? round((float) $n * ($neg ? -1 : 1), 2) : null;
    }

    /** @return array{lines: array<int, array{date:string, desc:string, amount:float}>, skipped:int, closing:?float} */
    public function parse(array $rows, array $map): array
    {
        $col = fn (array $r, string $k) => ($map[$k] ?? null) === null || $map[$k] === '' ? null : ($r[(int) $map[$k]] ?? null);
        $lines = [];
        $skipped = 0;
        foreach (array_slice($rows, (int) $map['header'] + 1) as $r) {
            $date = self::date((string) $col($r, 'date'), $map['order'] ?? 'dmy');
            if (($map['amount'] ?? null) !== null && $map['amount'] !== '') {
                $amt = self::number($col($r, 'amount'));
                $type = mb_strtolower(trim((string) $col($r, 'type')));
                if ($amt !== null && preg_match('/^(dr|debit|withdr|out|sent|send|pay|cash out|charge)/', $type)) { // আলাদা Dr/Cr কলাম
                    $amt = -abs($amt);
                }
            } else {
                $out = self::number($col($r, 'out'));
                $in = self::number($col($r, 'in'));
                $amt = $out === null && $in === null ? null : round(abs((float) $in) - abs((float) $out), 2);
            }
            if (! $date || ! $amt) {
                $skipped++; // মোট, আগের জের, ফাঁকা সারি

                continue;
            }
            $lines[] = ['date' => $date->toDateString(), 'desc' => mb_substr((string) $col($r, 'desc'), 0, 500), 'amount' => $amt, 'balance' => self::number($col($r, 'balance'))];
        }
        $closing = null;
        if ($lines) {
            $newestFirst = $lines[0]['date'] > $lines[count($lines) - 1]['date'];
            $closing = ($newestFirst ? $lines[0] : $lines[count($lines) - 1])['balance'];
        }

        return ['lines' => $lines, 'skipped' => $skipped, 'closing' => $closing];
    }

    /** @return array{statement: BankStatement, added: int, repeated: int, matched: int} */
    public function import(Account $a, array $rows, array $map, ?float $closing, string $file, ?User $by): array
    {
        if (($map['date'] ?? '') === '' || $map['date'] === null) {
            throw new RuntimeException('Choose the date column.');
        }
        $set = fn (string $k) => ($map[$k] ?? null) !== null && $map[$k] !== '';
        if (! $set('amount') && ! $set('out') && ! $set('in')) {
            throw new RuntimeException('Choose the amount column, or the money out and money in columns.');
        }
        $p = $this->parse($rows, $map);
        if (! $p['lines']) {
            throw new RuntimeException('No transaction was found. Check the date and amount columns.');
        }
        $dates = array_column($p['lines'], 'date');

        $result = DB::transaction(function () use ($a, $p, $dates, $closing, $file, $by) {
            Account::lockForUpdate()->find($a->id); // একসাথে দুবার আপলোড ঠেকাতে
            // আগের স্টেটমেন্টের সাথে দিন মিলে গেলে একই লাইন আবার নয় (একই দিনে সত্যিই দুটো একই লাইন থাকলে দুটোই থাকে)
            $have = BankStatementLine::where('account_id', $a->id)->whereBetween('line_date', [min($dates), max($dates)])->get()
                ->countBy(fn ($l) => $l->line_date->toDateString().'|'.number_format($l->amount, 2, '.', '').'|'.$l->description)->all();
            $st = BankStatement::create(['account_id' => $a->id, 'date_from' => min($dates), 'date_to' => max($dates), 'closing_balance' => $closing ?? $p['closing'],
                'file_name' => mb_substr($file, 0, 191), 'created_by' => $by?->id]);
            $new = [];
            foreach ($p['lines'] as $l) {
                $k = $l['date'].'|'.number_format($l['amount'], 2, '.', '').'|'.$l['desc'];
                if (($have[$k] ?? 0) > 0) {
                    $have[$k]--;

                    continue;
                }
                $new[] = ['bank_statement_id' => $st->id, 'account_id' => $a->id, 'line_date' => $l['date'], 'description' => $l['desc'], 'amount' => $l['amount']];
            }
            if (! $new && ($closing ?? $p['closing']) === null) {
                throw new RuntimeException('Every line of this file is already here.');
            }
            foreach (array_chunk($new, 500) as $chunk) {
                BankStatementLine::insert($chunk);
            }

            return ['statement' => $st, 'added' => count($new), 'repeated' => count($p['lines']) - count($new)];
        });
        $keep = array_intersect_key($map, array_flip(['header', 'date', 'desc', 'out', 'in', 'amount', 'type', 'balance', 'order']));
        $this->settings->set($this->mapKey($a), json_encode(['head' => $this->headKey($rows, (int) $map['header']), 'map' => $keep]));

        return $result + ['matched' => $this->autoMatch($a, $by)];
    }

    public function deleteStatement(BankStatement $s): void
    {
        $s->delete(); // লাইন আর মিল DB-তে cascade; খাতার এন্ট্রি থাকে
    }

    // ---------- মিল

    /** যোগফল আর না মিললে (খাতার এন্ট্রি বদলানো/মোছা হয়েছে) মিল ভেঙে দেয় */
    private function heal(Account $a): void
    {
        $bad = DB::table('bank_line_matches as m')->join('bank_statement_lines as b', 'b.id', '=', 'm.bank_statement_line_id')->join('journal_lines as l', 'l.id', '=', 'm.journal_line_id')
            ->where('b.account_id', $a->id)->groupBy('b.id', 'b.amount')->havingRaw('abs(sum(l.debit - l.credit) - b.amount) > 0.009')->pluck('b.id');
        if ($bad->isNotEmpty()) {
            BankLineMatch::whereIn('bank_statement_line_id', $bad)->delete();
        }
    }

    /** ব্যাংকে আছে, খাতায় মেলেনি @return Collection<int, BankStatementLine> */
    public function bankOpen(Account $a): Collection
    {
        $this->heal($a);

        return BankStatementLine::where('account_id', $a->id)->doesntHave('matches')->orderBy('line_date')->orderBy('id')->get();
    }

    /**
     * খাতায় আছে, ব্যাংকে মেলেনি (amount = debit − credit)। উল্টে দেয়া এন্ট্রি আর তার উল্টো — দুটোই তালিকায় থাকলে বাদ (যোগফল শূন্য)।
     *
     * @return Collection<int, object{id:int, entry_id:int, entry_no:string, date:string, text:string, amount:float}>
     */
    public function bookOpen(Account $a, string $from, string $to): Collection
    {
        $rows = DB::table('journal_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')->where('l.account_id', $a->id)
            ->whereBetween('e.entry_date', [$from, $to])->whereNotExists(fn ($q) => $q->from('bank_line_matches as m')->whereColumn('m.journal_line_id', 'l.id'))
            ->orderBy('e.entry_date')->orderBy('l.id')
            ->get(['l.id', 'e.id as entry_id', 'e.entry_no', 'e.entry_date', 'e.narration', 'e.reversal_of_id', 'l.memo', 'l.debit', 'l.credit']);
        $ids = $rows->pluck('entry_id')->flip();
        $pair = $rows->filter(fn ($r) => $r->reversal_of_id && $ids->has($r->reversal_of_id))->flatMap(fn ($r) => [$r->entry_id, $r->reversal_of_id])->flip();

        return $rows->reject(fn ($r) => $pair->has($r->entry_id))->map(fn ($r) => (object) [
            'id' => (int) $r->id, 'entry_id' => (int) $r->entry_id, 'entry_no' => $r->entry_no, 'date' => Carbon::parse($r->entry_date)->toDateString(),
            'text' => trim($r->narration.($r->memo && ! str_contains((string) $r->narration, (string) $r->memo) ? ' ('.$r->memo.')' : '')), 'amount' => round($r->debit - $r->credit, 2),
        ])->values();
    }

    /** একই টাকা, ±৩ দিন; একাধিক হলে তারিখে সবচেয়ে কাছের জোড়া আগে */
    public function autoMatch(Account $a, ?User $by): int
    {
        return DB::transaction(function () use ($a, $by) {
            Account::lockForUpdate()->find($a->id);
            $bank = $this->bankOpen($a);
            if ($bank->isEmpty()) {
                return 0;
            }
            $book = $this->bookOpen($a, $bank->min('line_date')->copy()->subDays(self::DAYS)->toDateString(), $bank->max('line_date')->copy()->addDays(self::DAYS)->toDateString())
                ->groupBy(fn ($l) => number_format($l->amount, 2, '.', ''));
            $pairs = [];
            foreach ($bank as $b) {
                foreach ($book->get(number_format($b->amount, 2, '.', ''), []) as $l) {
                    $gap = (int) abs($b->line_date->diffInDays(Carbon::parse($l->date)));
                    if ($gap <= self::DAYS) {
                        $pairs[] = [$gap, $b->id, $l->id];
                    }
                }
            }
            sort($pairs);
            $usedBank = $usedBook = [];
            foreach ($pairs as [, $b, $l]) {
                if (isset($usedBank[$b]) || isset($usedBook[$l])) {
                    continue;
                }
                $usedBank[$b] = $usedBook[$l] = true;
                BankLineMatch::create(['bank_statement_line_id' => $b, 'journal_line_id' => $l, 'is_auto' => true, 'created_by' => $by?->id]);
            }

            return count($usedBank);
        });
    }

    /** হাতে মেলানোর তালিকা: একই টাকা আগে, তারপর তারিখে কাছে */
    public function candidates(BankStatementLine $b): Collection
    {
        return $this->bookOpen(Account::findOrFail($b->account_id), $b->line_date->copy()->subDays(self::REACH)->toDateString(), $b->line_date->copy()->addDays(self::REACH)->toDateString())
            ->sortBy(fn ($l) => [abs($l->amount - $b->amount) < 0.01 ? 0 : 1, $l->amount * $b->amount > 0 ? 0 : 1, abs($b->line_date->diffInDays(Carbon::parse($l->date)))])->take(80)->values();
    }

    /**
     * হাতে মেলানো: খাতার এক বা একাধিক লাইন। যোগফল কম-বেশি হলে $diffAccount দিলে পার্থক্যটা ওই হিসাবে এন্ট্রি (যেমন গেটওয়ে ফি কেটে জমা)।
     *
     * @param  array<int, int>  $lineIds
     */
    public function match(BankStatementLine $b, array $lineIds, ?int $diffAccount, ?User $by): void
    {
        DB::transaction(function () use ($b, $lineIds, $diffAccount, $by) {
            $b = $this->open($b);
            $lines = JournalLine::where('account_id', $b->account_id)->whereKey($lineIds)->get();
            if ($lines->isEmpty() || $lines->count() !== count(array_unique($lineIds))) {
                throw new RuntimeException('Choose the entries that make this amount.');
            }
            if (BankLineMatch::whereIn('journal_line_id', $lines->modelKeys())->exists()) {
                throw new RuntimeException('One of these entries is already matched. Refresh the page.');
            }
            $diff = round($b->amount - $lines->sum(fn ($l) => $l->debit - $l->credit), 2);
            $ids = $lines->modelKeys();
            if ($diff != 0.0) {
                if (! $diffAccount) {
                    throw new RuntimeException('The chosen entries differ from the bank by ৳'.number_format(abs($diff), 2).'. Choose other entries, or an account for the difference.');
                }
                $ids[] = $this->voucher($b, $diff, $diffAccount, 'Difference — '.$b->description, $by);
            }
            foreach ($ids as $id) {
                BankLineMatch::create(['bank_statement_line_id' => $b->id, 'journal_line_id' => $id, 'created_by' => $by?->id]);
            }
        });
    }

    public function unmatch(BankStatementLine $b): void
    {
        $b->matches()->delete();
    }

    /** খাতায় নেই এমন লাইন (চার্জ, সুদ, অন্য কিছু) → ভাউচার, আর সাথে সাথে মিল */
    public function record(BankStatementLine $b, int $accountId, ?string $text, ?User $by): JournalEntry
    {
        return DB::transaction(function () use ($b, $accountId, $text, $by) {
            $b = $this->open($b);
            $id = $this->voucher($b, $b->amount, $accountId, $text ?: $b->description, $by);
            BankLineMatch::create(['bank_statement_line_id' => $b->id, 'journal_line_id' => $id, 'created_by' => $by?->id]);

            return JournalLine::findOrFail($id)->entry()->withoutGlobalScope('branch')->firstOrFail();
        });
    }

    /** এক ক্লিক: বেরিয়েছে = ব্যাংক চার্জ, ঢুকেছে = ব্যাংকের সুদ */
    public function quick(BankStatementLine $b, ?User $by): JournalEntry
    {
        return $this->record($b, $this->coa->get($b->amount < 0 ? 'bank_charges' : 'bank_interest')->id, $b->description, $by);
    }

    private function open(BankStatementLine $b): BankStatementLine
    {
        $b = BankStatementLine::lockForUpdate()->findOrFail($b->id);
        if ($b->matches()->exists()) {
            throw new RuntimeException('This line is already matched. Refresh the page.');
        }

        return $b;
    }

    /** ভাউচার বসিয়ে ব্যাংকের দিকের লাইনের id */
    private function voucher(BankStatementLine $b, float $amount, int $accountId, ?string $text, ?User $by): int
    {
        if ($accountId === $b->account_id) {
            throw new RuntimeException('Choose another account.');
        }
        $v = abs($amount);
        $in = $amount > 0;
        $entry = $this->ledger->post($b->line_date, [
            ['account' => $b->account_id, 'debit' => $in ? $v : 0, 'credit' => $in ? 0 : $v],
            ['account' => $accountId, 'debit' => $in ? 0 : $v, 'credit' => $in ? $v : 0],
        ], ['type' => Account::whereKey($accountId)->value('is_cash_bank') ? 'contra' : ($in ? 'receipt' : 'payment'), 'narration' => $text ?: 'From the bank statement', 'created_by' => $by?->id]);

        return $entry->lines->firstWhere('account_id', $b->account_id)->id;
    }

    // ---------- সারাংশ

    /**
     * খাতা বনাম ব্যাংক, শেষ স্টেটমেন্টের তারিখে। gap = মেলেনি এমন লাইন দিয়ে যা বোঝানো যায় না (সাধারণত শুরুর ব্যালান্স)।
     *
     * @return array{from:?string, to:?string, bank:?float, book:float, bank_open:Collection, book_open:Collection, gap:?float}
     */
    public function summary(Account $a): array
    {
        return Branches::withoutFilter(function () use ($a) {
            $last = BankStatement::where('account_id', $a->id)->orderByDesc('date_to')->orderByDesc('id')->first();
            if (! $last) {
                return ['from' => null, 'to' => null, 'bank' => null, 'book' => $this->ledger->balance($a), 'bank_open' => collect(), 'book_open' => collect(), 'gap' => null];
            }
            $from = Carbon::parse(BankStatement::where('account_id', $a->id)->min('date_from'))->toDateString();
            $to = $last->date_to->toDateString();
            $bankOpen = $this->bankOpen($a);
            $bookOpen = $this->bookOpen($a, $from, $to);
            $book = $this->ledger->balance($a, $to);
            $bank = $last->closing_balance;

            return ['from' => $from, 'to' => $to, 'bank' => $bank, 'book' => $book, 'bank_open' => $bankOpen, 'book_open' => $bookOpen,
                'gap' => $bank === null ? null : round(($bank - $bankOpen->sum('amount')) - ($book - $bookOpen->sum('amount')), 2)];
        });
    }
}
