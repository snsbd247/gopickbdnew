<?php

namespace App\Filament\Pages;

use App\Filament\Support\Ui;
use App\Models\Account;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Services\Accounting\BankReconciliation as Recon;
use App\Support\Branches;
use App\Support\Permissions;
use App\Support\SheetReader;
use Filament\Actions\Action;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Livewire\WithFileUploads;
use RuntimeException;

/** Accounts → Bank reconciliation (মডিউল bank_recon): স্টেটমেন্ট আপলোড, কলাম মেলানো, অটো ও হাতে মিল, বাকি লাইনের এন্ট্রি */
class BankReconciliation extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-scale';
    protected static ?string $title = 'Bank reconciliation';
    protected static ?string $slug = 'accounting/bank-reconciliation';
    protected static string $view = 'filament.pages.bank-reconciliation';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?int $account = null;

    public $file = null;

    /** কলাম মেলানো: ['header', 'date', 'desc', 'out', 'in', 'amount', 'type', 'balance', 'order', 'mode'] */
    public array $map = [];

    public ?string $closing = null;

    private ?array $rows = null;

    private ?array $sum = null;

    public static function canAccess(): bool
    {
        // ব্যাংক হিসাবে সব শাখার লেনদেন থাকে — শুধু এক শাখার স্টাফ নয়
        return Recon::on() && Permissions::canOpen(static::class) && (! Branches::enabled() || Branches::canSeeAll(auth()->user()));
    }

    public function canWork(): bool
    {
        return static::canAccess() && Permissions::can('bank_recon', 'edit');
    }

    public function mount(): void
    {
        $this->checkAccount();
    }

    public function updatedAccount(): void
    {
        $this->checkAccount();
        $this->cancelUpload();
    }

    private function checkAccount(): void
    {
        $ids = array_keys($this->accounts());
        if (! in_array((int) $this->account, $ids, true)) {
            $this->account = $ids[0] ?? null;
        }
    }

    public function accounts(): array
    {
        return app(Recon::class)->accounts();
    }

    private function acc(): Account
    {
        abort_unless($this->account && array_key_exists($this->account, $this->accounts()), 404);

        return Account::findOrFail($this->account);
    }

    // ---------- আপলোড

    public function updatedFile(): void
    {
        abort_unless($this->canWork(), 403);
        $this->resetErrorBag();
        $this->validate(['file' => ['required', 'file', 'max:5120', 'extensions:csv,txt,xlsx']], ['file.extensions' => 'Use a CSV or Excel (.xlsx) file.', 'file.max' => 'The file is larger than 5 MB.']);
        try {
            $g = app(Recon::class)->guess($this->acc(), $this->fileRows());
        } catch (RuntimeException $e) {
            $this->file = null;
            $this->addError('file', $e->getMessage());

            return;
        }
        $this->map = array_map(fn ($v) => $v === null ? '' : (string) $v, $g) + ['mode' => $g['amount'] !== null ? 'one' : 'two'];
        $c = app(Recon::class)->parse($this->fileRows(), $this->cleanMap())['closing'];
        $this->closing = $c === null ? null : (string) $c;
    }

    /** @return array<int, array<int, string>> */
    private function fileRows(): array
    {
        return $this->rows ??= $this->file ? SheetReader::rows($this->file->getRealPath(), $this->file->getClientOriginalExtension()) : [];
    }

    private function cleanMap(): array
    {
        $m = $this->map;
        foreach (($m['mode'] ?? 'two') === 'one' ? ['out', 'in'] : ['amount', 'type'] as $k) {
            $m[$k] = null;
        }
        foreach (['date', 'desc', 'out', 'in', 'amount', 'type', 'balance'] as $k) {
            $m[$k] = is_numeric($m[$k] ?? null) ? min(SheetReader::MAX_COLS, max(0, (int) $m[$k])) : null;
        }
        $m['header'] = max(0, (int) ($m['header'] ?? 0));
        $m['order'] = ($m['order'] ?? 'dmy') === 'mdy' ? 'mdy' : 'dmy';

        return $m;
    }

    /** কলাম মেলানোর পর্দার তথ্য */
    public function preview(): ?array
    {
        if (! $this->file || ! $this->map) {
            return null;
        }
        $rows = $this->fileRows();
        $m = $this->cleanMap();
        $width = max(array_map('count', array_slice($rows, 0, 50)) ?: [0]);
        $cols = [];
        for ($i = 0; $i < $width; $i++) {
            $sample = collect(array_slice($rows, $m['header'] + 1, 20))->pluck($i)->filter(fn ($v) => (string) $v !== '')->first();
            $cols[$i] = ($rows[$m['header']][$i] ?? '') ?: 'Column '.($i + 1);
            $cols[$i] = mb_strimwidth($cols[$i], 0, 34, '…').($sample ? ' — '.mb_strimwidth((string) $sample, 0, 24, '…') : '');
        }
        $p = app(Recon::class)->parse($rows, $m);
        $l = collect($p['lines']);

        return ['cols' => $cols, 'lines' => $l->take(5), 'count' => $l->count(), 'in' => $l->where('amount', '>', 0)->sum('amount'), 'out' => -$l->where('amount', '<', 0)->sum('amount'),
            'from' => $l->min('date'), 'to' => $l->max('date'), 'name' => $this->file->getClientOriginalName(), 'full' => count($rows) >= SheetReader::MAX_ROWS];
    }

    public function cancelUpload(): void
    {
        $this->file = $this->closing = null;
        $this->map = [];
        $this->resetErrorBag();
    }

    public function import(): void
    {
        abort_unless($this->canWork() && $this->file, 403);
        try {
            $r = app(Recon::class)->import($this->acc(), $this->fileRows(), $this->cleanMap(), is_numeric($this->closing) ? round((float) $this->closing, 2) : null, $this->file->getClientOriginalName(), auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();

            return;
        }
        $this->cancelUpload();
        Notification::make()->title($r['added'].' lines added, '.$r['matched'].' matched')->body($r['repeated'] ? $r['repeated'].' lines were already here and were left out.' : null)->success()->send();
    }

    // ---------- মিল

    public function auto(): void
    {
        abort_unless($this->canWork(), 403);
        $n = app(Recon::class)->autoMatch($this->acc(), auth()->user());
        Notification::make()->title($n ? $n.' matched' : 'Nothing new to match')->success()->send();
    }

    private function line(int|string|null $id): BankStatementLine
    {
        return BankStatementLine::where('account_id', $this->acc()->id)->findOrFail($id);
    }

    public function quick(int $id): void
    {
        abort_unless($this->canWork(), 403);
        $this->run(fn (Recon $s) => $s->quick($this->line($id), auth()->user()), 'Saved in the books and matched');
    }

    public function unmatch(int $id): void
    {
        abort_unless($this->canWork(), 403);
        $this->run(fn (Recon $s) => $s->unmatch($this->line($id)), 'Match removed');
    }

    public function matchAction(): Action
    {
        return Action::make('match')->visible(fn () => $this->canWork())->modalWidth('3xl')->modalSubmitActionLabel('Match')
            ->modalHeading('Match with your books')->modalDescription(function (array $arguments) {
                $b = $this->line($arguments['line'] ?? 0);

                return $b->line_date->format('d M Y').' · '.$b->description.' · '.self::signed($b->amount);
            })
            ->fillForm(function (array $arguments) {
                $b = $this->line($arguments['line'] ?? 0);
                $first = app(Recon::class)->candidates($b)->first();

                return ['lines' => $first && abs($first->amount - $b->amount) < 0.01 ? [(string) $first->id] : []];
            })
            ->form(fn (array $arguments) => [
                Forms\Components\CheckboxList::make('lines')->label('Entries in your books, not matched yet')->required()->searchable()
                    ->options(app(Recon::class)->candidates($this->line($arguments['line'] ?? 0))->mapWithKeys(fn ($l) => [$l->id => self::signed($l->amount).' · '.Carbon::parse($l->date)->format('d M Y').' · '.$l->entry_no.' · '.mb_strimwidth($l->text, 0, 90, '…')]))
                    ->noSearchResultsMessage('No entry found.')->helperText('You can tick more than one if the bank put them together. Same amounts come first.'),
                Forms\Components\Select::make('diff')->label('If the total is different, put the difference in')->options(fn () => $this->otherAccounts())->searchable()->placeholder('It must be equal')
                    ->helperText('For example Bank charges, when the bank kept a fee.'),
            ])
            ->action(fn (array $arguments, array $data) => $this->run(fn (Recon $s) => $s->match($this->line($arguments['line']), array_map('intval', $data['lines']), $data['diff'] ? (int) $data['diff'] : null, auth()->user()), 'Matched', true));
    }

    public function entryAction(): Action
    {
        return Action::make('entry')->visible(fn () => $this->canWork())->modalSubmitActionLabel('Save and match')
            ->modalHeading('Put it in the books')->modalDescription(function (array $arguments) {
                $b = $this->line($arguments['line'] ?? 0);

                return $b->line_date->format('d M Y').' · '.self::signed($b->amount).($b->amount > 0 ? ' came in' : ' went out');
            })
            ->fillForm(fn (array $arguments) => ['text' => $this->line($arguments['line'] ?? 0)->description])
            ->form(fn (array $arguments) => [
                Forms\Components\Select::make('account_id')->label($this->line($arguments['line'] ?? 0)->amount > 0 ? 'Where did it come from?' : 'What was it for?')->options(fn () => $this->otherAccounts())->searchable()->required(),
                Forms\Components\TextInput::make('text')->label('Note')->maxLength(300),
            ])
            ->action(fn (array $arguments, array $data) => $this->run(fn (Recon $s) => $s->record($this->line($arguments['line']), (int) $data['account_id'], $data['text'] ?? null, auth()->user()), 'Saved in the books and matched', true));
    }

    public function deleteStatementAction(): Action
    {
        return Action::make('deleteStatement')->visible(fn () => $this->canWork())->requiresConfirmation()->color('danger')->modalHeading('Delete this statement?')
            ->modalDescription('Its lines and matches go away. Entries in your books stay.')->modalSubmitActionLabel('Delete')
            ->action(fn (array $arguments) => $this->run(fn (Recon $s) => $s->deleteStatement(BankStatement::where('account_id', $this->acc()->id)->findOrFail($arguments['id'])), 'Statement deleted'));
    }

    private function otherAccounts(): array
    {
        return Account::postable()->whereKeyNot($this->account)->orderBy('code')->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();
    }

    private function run(callable $fn, string $ok, bool $modal = false): void
    {
        try {
            $fn(app(Recon::class));
            Notification::make()->title($ok)->success()->send();
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->persistent()->send();
            if ($modal) {
                throw new Halt;
            }
        }
    }

    // ---------- দেখানো

    public static function signed(float $v): string
    {
        return ($v < 0 ? '− ' : '+ ').self::money(abs($v));
    }

    /** ব্যাংকের হিসাবে পয়সাও মেলে — তাই দুই ঘর দশমিক (Ui::money পয়সা ফেলে দেয়) */
    public static function money(float $v): string
    {
        $v = round($v, 2);
        $whole = floor(abs($v) + 0.00001);

        return ($v < 0 ? '− ' : '').Ui::money($whole).substr(number_format(abs($v) - $whole, 2), 1);
    }

    public function summary(): array
    {
        return $this->sum ??= $this->account ? app(Recon::class)->summary($this->acc()) : [];
    }

    public function statements(): Collection
    {
        return BankStatement::where('account_id', $this->account)->withCount('lines')->with('creator:id,name')->orderByDesc('date_to')->orderByDesc('id')->limit(24)->get();
    }

    public function matched(): Collection
    {
        return BankStatementLine::where('account_id', $this->account)->has('matches')->with(['matches.journalLine.entry' => fn ($q) => $q->withoutGlobalScope('branch')])->orderByDesc('line_date')->orderByDesc('id')->limit(100)->get();
    }
}
