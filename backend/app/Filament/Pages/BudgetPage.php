<?php

namespace App\Filament\Pages;

use App\Services\Budget\Budgets;
use App\Support\Permissions;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Url;
use RuntimeException;

/** মাসের বাজেট: খাত ধরে সীমা, আসল খরচ, বাকি (মডিউল budgets) */
class BudgetPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chart-pie';
    protected static ?string $title = 'Budget';
    protected static ?string $slug = 'budget';
    protected static string $view = 'filament.budget.page';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public string $month = '';

    /** @var array<int|string, mixed> */
    public array $limits = [];

    public static function canAccess(): bool
    {
        return Budgets::on() && Permissions::canOpen(static::class);
    }

    public function mount(): void
    {
        $this->load();
    }

    public function updatedMonth(): void
    {
        $this->load();
    }

    private function load(): void
    {
        $this->month = preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->month) ? $this->month : now()->format('Y-m');
        $this->limits = app(Budgets::class)->rows($this->at())->mapWithKeys(fn ($r) => [$r['account']->id => $r['limit'] > 0 ? rtrim(rtrim(number_format($r['limit'], 2, '.', ''), '0'), '.') : ''])->all();
    }

    public function at(): CarbonImmutable
    {
        return Budgets::month((preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->month) ? $this->month : now()->format('Y-m')).'-01');
    }

    public function step(int $by): void
    {
        $this->month = $this->at()->addMonths($by > 0 ? 1 : -1)->format('Y-m');
        $this->load();
    }

    public function save(): void
    {
        abort_unless(static::canAccess() && Permissions::can('budgets', 'edit'), 403);
        try {
            app(Budgets::class)->save($this->at(), $this->limits, auth()->user());
        } catch (RuntimeException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();

            return;
        }
        $this->load();
        Notification::make()->title('Budget saved')->success()->send();
    }

    public function copyLast(): void
    {
        abort_unless(static::canAccess() && Permissions::can('budgets', 'edit'), 403);
        $n = app(Budgets::class)->copyLast($this->at(), auth()->user());
        $this->load();
        Notification::make()->title($n ? $n.' limits copied from last month' : 'Last month has no limits to copy')->{$n ? 'success' : 'warning'}()->send();
    }
}
