<?php

namespace App\Filament\Resources\PosTerminalResource\Pages;

use App\Filament\Resources\PosTerminalResource;
use App\Filament\Support\NrListPage;
use App\Models\PosSession;
use App\Models\PosTerminal;
use Filament\Resources\Pages\ManageRecords;
use Illuminate\Database\Eloquent\Builder;

class ManagePosTerminals extends ManageRecords
{
    use NrListPage;

    protected static string $resource = PosTerminalResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'POS counters', 'subtitle' => 'Each counter sells from one shop’s stock. A cashier opens a shift on a counter.', 'icon' => 'heroicon-o-computer-desktop', 'unit' => 'counters', 'search' => 'Search counter...'];
    }

    public function nrCards(): array
    {
        return [
            ['Counters', PosTerminal::count(), 'pink', 'heroicon-o-computer-desktop', null],
            ['Active', PosTerminal::where('is_active', true)->count(), 'green', 'heroicon-o-check-circle', 'active'],
            ['Open now', PosSession::whereNull('closed_at')->count(), 'blue', 'heroicon-o-lock-open', 'open'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'active' => $q->where('is_active', true),
            'open' => $q->whereHas('sessions', fn ($s) => $s->whereNull('closed_at')),
            default => $q,
        };
    }

    public function nrSearchColumns(): array
    {
        return ['name'];
    }
}
