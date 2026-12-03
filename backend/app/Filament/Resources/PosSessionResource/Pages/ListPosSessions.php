<?php

namespace App\Filament\Resources\PosSessionResource\Pages;

use App\Filament\Resources\PosSessionResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\Ui;
use App\Models\OrderPayment;
use App\Models\PosSession;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListPosSessions extends ListRecords
{
    use NrListPage;

    protected static string $resource = PosSessionResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'POS shifts', 'subtitle' => 'Every cashier shift: sales, cash counted and the difference. Print the Z-report.', 'icon' => 'heroicon-o-clock', 'unit' => 'shifts', 'search' => ''];
    }

    public function nrButtons(): array
    {
        return [['label' => 'Open POS', 'icon' => 'heroicon-o-calculator', 'url' => \App\Filament\Pages\Pos\PointOfSale::getUrl(), 'solid' => true]];
    }

    public function nrCards(): array
    {
        $today = OrderPayment::whereNotNull('pos_session_id')->where('created_at', '>=', now()->startOfDay());

        return [
            ['Open now', PosSession::whereNull('closed_at')->count(), 'green', 'heroicon-o-lock-open', 'open'],
            ['Shifts today', PosSession::where('opened_at', '>=', now()->startOfDay())->count(), 'blue', 'heroicon-o-clock', 'today'],
            ['Cash today', Ui::money((clone $today)->where('method', 'cash')->sum('amount')), 'pink', 'heroicon-o-banknotes', null],
            ['Taken today', Ui::money((clone $today)->sum('amount')), 'purple', 'heroicon-o-currency-bangladeshi', null],
            ['Short shifts', PosSession::where('difference', '<', 0)->count(), 'red', 'heroicon-o-exclamation-triangle', 'short'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'open' => $q->whereNull('closed_at'),
            'today' => $q->where('opened_at', '>=', now()->startOfDay()),
            'short' => $q->where('difference', '<', 0),
            default => $q,
        };
    }
}
