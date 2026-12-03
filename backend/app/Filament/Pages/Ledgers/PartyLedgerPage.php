<?php

namespace App\Filament\Pages\Ledgers;

use Filament\Pages\Page;
use Livewire\Attributes\Url;

/** কাস্টমার/সাপ্লায়ার লেজারের সাধারণ অংশ: পার্টি বাছাই, তারিখ, প্রিসেট, প্রিন্ট */
abstract class PartyLedgerPage extends Page
{
    protected static string $view = 'filament.pages.party-ledger';
    protected static bool $shouldRegisterNavigation = false;

    #[Url]
    public ?int $party = null;

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public string $find = '';

    /** পার্টির নাম (প্রিন্ট আর হেডারে) */
    abstract public function partyLabel(): string;

    /** @return array<int,string> */
    abstract public function partyOptions(): array;

    abstract public function partyName(): ?string;

    abstract public function ledger(): array;

    /** ব্যালান্সের মানে (ধনাত্মক/ঋণাত্মক) */
    abstract public function balanceHint(float $v): string;

    public function mount(): void
    {
        $this->from ??= now()->startOfYear()->toDateString();
        $this->to ??= now()->toDateString();
    }

    public function preset(string $p): void
    {
        [$f, $t] = match ($p) {
            'month' => [now()->startOfMonth(), now()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'year' => [now()->startOfYear(), now()],
            default => [now()->subYears(20)->startOfYear(), now()], // সব সময়
        };
        $this->from = $f->toDateString();
        $this->to = $t->toDateString();
    }
}
