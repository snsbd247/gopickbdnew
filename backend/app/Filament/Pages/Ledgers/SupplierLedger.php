<?php

namespace App\Filament\Pages\Ledgers;

use App\Filament\Support\ModuleAccess;
use App\Models\Supplier;
use App\Services\Ledger\PartyLedger;

/** সাপ্লায়ার লেজার: কবে কত মাল কেনা, কত টাকা দেয়া, কত বাকি */
class SupplierLedger extends PartyLedgerPage
{
    use ModuleAccess;

    public const MODULE = 'purchases';

    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationLabel = 'Supplier ledger';
    protected static ?string $title = 'Supplier ledger';
    protected static ?string $slug = 'suppliers/ledger';

    public function mount(): void
    {
        parent::mount();
        $this->party ??= Supplier::orderBy('name')->value('id');
    }

    public function partyLabel(): string
    {
        return 'Supplier';
    }

    public function partyOptions(): array
    {
        return Supplier::orderBy('name')->pluck('name', 'id')->all();
    }

    public function partyName(): ?string
    {
        return $this->party ? Supplier::find($this->party)?->name : null;
    }

    public function ledger(): array
    {
        $s = $this->party ? Supplier::find($this->party) : null;

        return $s ? app(PartyLedger::class)->supplier($s, $this->from, $this->to) : [];
    }

    public function balanceHint(float $v): string
    {
        return $v > 0 ? 'You owe the supplier' : ($v < 0 ? 'Supplier owes you (advance)' : 'Settled');
    }
}
