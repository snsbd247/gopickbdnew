<?php

namespace App\Filament\Support;

use App\Services\Ledger\PartyLedger;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;

/**
 * কাস্টমার/সাপ্লায়ার প্রোফাইলের "Statement" ট্যাব (v1.36.0): তারিখ বাছাই, শুরুর ব্যালান্স, প্রতিটা লাইনের পরের ব্যালান্স,
 * Print / PDF (A4) আর Excel (CSV) ডাউনলোড। হিসাব PartyLedger থেকে — Ledger পেজের সাথে একই।
 */
abstract class StatementTab extends RelationManager
{
    protected static string $view = 'filament.party.statement-tab';

    protected static ?string $title = 'Statement';

    protected static ?string $icon = 'heroicon-o-document-chart-bar';

    public string $from = '';

    public string $to = '';

    /** customer | supplier */
    abstract public static function partyType(): string;

    public function mount(): void
    {
        $this->from = now()->startOfYear()->toDateString();
        $this->to = now()->toDateString();
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([]);
    }

    public function statement(): array
    {
        $from = $this->from ?: now()->startOfYear()->toDateString();
        $to = $this->to ?: now()->toDateString();
        $l = app(PartyLedger::class);

        return static::partyType() === 'supplier' ? $l->supplier($this->getOwnerRecord(), $from, $to) : $l->customer($this->getOwnerRecord(), $from, $to);
    }

    public function link(?string $format = null): string
    {
        return route('admin.statement', array_filter(['type' => static::partyType(), 'id' => $this->getOwnerRecord()->getKey(),
            'from' => $this->from, 'to' => $this->to, 'format' => $format]));
    }
}
