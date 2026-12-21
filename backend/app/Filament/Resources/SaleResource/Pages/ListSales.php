<?php

namespace App\Filament\Resources\SaleResource\Pages;

use App\Filament\Resources\SaleResource;
use App\Models\Order;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListSales extends ListRecords
{
    protected static string $resource = SaleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('pos')->label('Open POS')->icon('heroicon-o-calculator')->color('gray')
                ->visible(fn () => \App\Services\Pos\PosService::on() && \App\Support\Permissions::can('pos'))
                ->url(fn () => \App\Filament\Pages\Pos\PointOfSale::getUrl()),
            Actions\CreateAction::make()->label('New sale')->icon('heroicon-o-plus'),
        ];
    }

    public function getTabs(): array
    {
        $c = SaleResource::getEloquentQuery()->selectRaw('source, count(*) c')->groupBy('source')->pluck('c', 'source');
        $tab = fn (string $label, ?string $src) => Tab::make($label.' ('.number_format((int) ($src ? ($c[$src] ?? 0) : $c->sum())).')')
            ->modifyQueryUsing(fn (Builder $query) => $src ? $query->where('orders.source', $src) : $query);

        return [
            'all' => $tab('All', null),
            'sales' => $tab('Sales', Order::SOURCE_STORE),
            'pos' => $tab('POS sales', Order::SOURCE_POS),
        ];
    }
}
