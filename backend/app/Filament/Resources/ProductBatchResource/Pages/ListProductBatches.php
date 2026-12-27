<?php

namespace App\Filament\Resources\ProductBatchResource\Pages;

use App\Filament\Resources\ProductBatchResource;
use App\Filament\Support\NrListPage;
use App\Models\ProductBatch;
use App\Models\Warehouse;
use App\Services\Inventory\Batches;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListProductBatches extends ListRecords
{
    use NrListPage;

    protected static string $resource = ProductBatchResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Batches & expiry', 'subtitle' => 'Batches from purchases — oldest expiry is sold first. Sell or clear items before they expire.', 'icon' => 'heroicon-o-calendar-days', 'unit' => 'batches', 'search' => 'Search batch or product...'];
    }

    public function nrButtons(): array
    {
        return \App\Support\Permissions::can('batches', 'edit')
            ? [['label' => Batches::blocksExpired() ? 'Expired sale: blocked' : 'Expired sale: allowed', 'icon' => 'heroicon-o-shield-check', 'action' => 'expirySetting', 'solid' => true]] : [];
    }

    public function expirySettingAction(): \Filament\Actions\Action
    {
        return \Filament\Actions\Action::make('expirySetting')->label('Selling expired stock')
            ->modalDescription('When this is on, the shop and the website cannot sell pieces from a batch that has passed its expiry date. First check the "Expired" list: a wrong number there would stop a sale.')
            ->fillForm(fn () => ['block' => Batches::blocksExpired()])
            ->form([\Filament\Forms\Components\Toggle::make('block')->label('Do not sell expired stock')])
            ->authorize(fn () => \App\Support\Permissions::can('batches', 'edit'))
            ->action(function (array $data) {
                app(\App\Services\Settings\SettingsRepository::class)->set(Batches::BLOCK, $data['block'] ? '1' : '0');
                \Filament\Notifications\Notification::make()->title($data['block'] ? 'Expired stock can no longer be sold' : 'Expired stock can be sold')->success()->send();
            });
    }

    private function live(): Builder
    {
        return ProductBatch::where('qty_left', '>', 0);
    }

    public function nrCards(): array
    {
        $today = now()->toDateString();
        $soon = now()->addDays(ProductBatchResource::SOON_DAYS)->toDateString();

        return [
            ['Batches in stock', $this->live()->count(), 'pink', 'heroicon-o-calendar-days', 'live'],
            ['Expired', $this->live()->whereNotNull('expiry_date')->where('expiry_date', '<', $today)->count(), 'red', 'heroicon-o-x-circle', 'expired'],
            ['Expire in 30 days', $this->live()->whereBetween('expiry_date', [$today, $soon])->count(), 'amber', 'heroicon-o-exclamation-triangle', 'soon'],
            ['Do not match stock', ProductBatch::whereIn('id', Batches::mismatched())->count(), 'blue', 'heroicon-o-scale', 'mismatch'],
            ['Units expired', (int) $this->live()->whereNotNull('expiry_date')->where('expiry_date', '<', $today)->sum('qty_left'), 'purple', 'heroicon-o-cube', 'expired'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        $q->where('qty_left', '>', 0);

        return match ($card) {
            'expired' => $q->whereNotNull('expiry_date')->where('expiry_date', '<', now()->toDateString()),
            'mismatch' => $q->whereIn('id', Batches::mismatched()),
            'soon' => $q->whereBetween('expiry_date', [now()->toDateString(), now()->addDays(ProductBatchResource::SOON_DAYS)->toDateString()]),
            default => $q,
        };
    }

    public function nrFilters(): array
    {
        return [
            'state' => ['In stock only', ['all' => 'Include finished batches']],
            'warehouse' => ['All warehouses', Warehouse::options()],
        ];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('state') !== 'all', fn ($q) => $q->where('qty_left', '>', 0));
        $q->when($this->fv('warehouse'), fn ($q, $v) => $q->where('warehouse_id', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['batch_no'];
    }

    public function nrSearchQuery(Builder $q, string $like): void
    {
        $q->where(fn ($w) => $w->where('batch_no', 'like', $like)->orWhereHas('product', fn ($p) => \App\Support\ProductSearch::apply($p, stripslashes(trim($like, '%')))));
    }
}
