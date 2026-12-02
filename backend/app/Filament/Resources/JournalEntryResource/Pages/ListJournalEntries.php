<?php

namespace App\Filament\Resources\JournalEntryResource\Pages;

use App\Filament\Resources\JournalEntryResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\JournalEntry;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListJournalEntries extends ListRecords
{
    use NrListPage;

    protected static string $resource = JournalEntryResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Vouchers', 'subtitle' => 'Journal, payment, receipt and contra vouchers — plus automatic entries from orders, payments and purchases', 'icon' => 'heroicon-o-document-text', 'unit' => 'entries', 'search' => 'Search voucher no. or narration...'];
    }

    public function nrButtons(): array
    {
        $new = fn (string $type, string $label, string $icon, bool $solid = false) => ['label' => $label, 'icon' => $icon, 'url' => JournalEntryResource::getUrl('create', ['type' => $type]), 'solid' => $solid];

        return [
            ['label' => 'Accounts', 'icon' => 'heroicon-o-book-open', 'url' => \App\Filament\Resources\AccountResource::getUrl()],
            $new('payment', 'Payment', 'heroicon-o-arrow-up-tray'),
            $new('receipt', 'Receipt', 'heroicon-o-arrow-down-tray'),
            $new('contra', 'Contra', 'heroicon-o-arrows-right-left'),
            $new('journal', 'Journal', 'heroicon-o-plus', true),
        ];
    }

    public function nrCards(): array
    {
        $m0 = now()->startOfMonth()->toDateString();
        $count = fn (?string $type = null) => JournalEntry::where('entry_date', '>=', $m0)->when($type, fn ($q) => $q->where('type', $type))->count();

        return [
            ['Entries (month)', $count(), 'pink', 'heroicon-o-document-text', 'month'],
            ['Payments', $count('payment'), 'red', 'heroicon-o-arrow-up-tray', 'payment'],
            ['Receipts', $count('receipt'), 'green', 'heroicon-o-arrow-down-tray', 'receipt'],
            ['Contra', $count('contra'), 'blue', 'heroicon-o-arrows-right-left', 'contra'],
            ['Automatic', $count('auto'), 'purple', 'heroicon-o-bolt', 'auto'],
            ['Value (month)', Ui::money((float) JournalEntry::where('entry_date', '>=', $m0)->whereNull('reversal_of_id')->sum('total')), 'amber', 'heroicon-o-banknotes', null],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return $card === 'month' ? $q->where('entry_date', '>=', now()->startOfMonth()->toDateString())
            : $q->where('type', $card)->where('entry_date', '>=', now()->startOfMonth()->toDateString());
    }

    public function nrFilters(): array
    {
        return [
            'type' => ['All types', JournalEntry::TYPES],
            'date' => ['Any time', ['today' => 'Today', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'Last 12 months']],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('type'), fn ($q, $v) => $q->where('type', $v));
        [$from, $to] = match ($this->fv('date')) {
            'today' => [now()->startOfDay(), now()],
            'month' => [now()->startOfMonth(), now()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            'year' => [now()->subYear(), now()],
            default => [null, null],
        };
        $q->when($from, fn ($q) => $q->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()]));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['entry_no', 'narration'];
    }
}
