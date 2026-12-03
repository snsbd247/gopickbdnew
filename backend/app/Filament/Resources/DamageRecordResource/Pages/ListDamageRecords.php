<?php

namespace App\Filament\Resources\DamageRecordResource\Pages;

use App\Filament\Resources\DamageRecordResource;
use App\Filament\Support\NrListPage;
use App\Filament\Support\StockItemSelect;
use App\Filament\Support\Ui;
use App\Models\DamageRecord;
use App\Services\Returns\ReturnService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

class ListDamageRecords extends ListRecords
{
    use NrListPage;

    protected static string $resource = DamageRecordResource::class;

    public function nrMeta(): array
    {
        return ['title' => 'Damaged stock', 'subtitle' => 'Broken, stained, expired or lost items — removed from stock and booked as a loss', 'icon' => 'heroicon-o-exclamation-triangle', 'unit' => 'records', 'search' => 'Search damage no...'];
    }

    public function nrButtons(): array
    {
        return [
            ['label' => 'Returns', 'icon' => 'heroicon-o-arrow-uturn-left', 'url' => \App\Filament\Resources\ReturnRequestResource::getUrl()],
            ['label' => 'Record damage', 'icon' => 'heroicon-o-plus', 'action' => 'recordDamage', 'solid' => true],
        ];
    }

    public function recordDamageAction(): Action
    {
        return Action::make('recordDamage')->label('Record damage')->form(DamageRecordResource::recordForm())
            ->action(function (array $data) {
                [$pid, $vid] = StockItemSelect::parse($data['item'] ?? null);
                try {
                    app(ReturnService::class)->recordDamage($pid, $vid, (int) $data['warehouse_id'], \App\Support\Qty::forProduct(\App\Models\Product::find($pid), $data['qty']), $data['reason'],
                        $data['note'] ?? null, $data['photo'] ?? null, $data['status'], auth()->user());
                    Notification::make()->title('Damage recorded — removed from stock')->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();
                }
            });
    }

    public function nrCards(): array
    {
        $m0 = now()->startOfMonth();
        $loss = fn ($q) => $q->get()->sum(fn (DamageRecord $d) => $d->loss());

        return [
            ['This month', DamageRecord::where('created_at', '>=', $m0)->count(), 'pink', 'heroicon-o-exclamation-triangle', 'month'],
            ['Loss (month)', Ui::money($loss(DamageRecord::where('created_at', '>=', $m0))), 'red', 'heroicon-o-arrow-trending-down', 'month'],
            ['At repair', DamageRecord::where('status', 'repair')->count(), 'amber', 'heroicon-o-wrench-screwdriver', 'repair'],
            ['To supplier', DamageRecord::where('status', 'to_supplier')->count(), 'blue', 'heroicon-o-truck', 'to_supplier'],
            ['Recovered', Ui::money((float) DamageRecord::where('resolved_at', '>=', $m0)->sum('recovered')), 'green', 'heroicon-o-banknotes', null],
            ['From returns', DamageRecord::where('source', 'return')->where('created_at', '>=', $m0)->count(), 'purple', 'heroicon-o-arrow-uturn-left', 'return'],
        ];
    }

    public function nrScope(Builder $q, string $card): Builder
    {
        return match ($card) {
            'month' => $q->where('created_at', '>=', now()->startOfMonth()),
            'return' => $q->where('source', 'return')->where('created_at', '>=', now()->startOfMonth()),
            default => $q->where('status', $card),
        };
    }

    public function nrFilters(): array
    {
        return ['status' => ['All statuses', DamageRecord::STATUSES], 'reason' => ['All reasons', DamageRecord::REASONS]];
    }

    public function nrApply(Builder $q): Builder
    {
        $q->when($this->fv('status'), fn ($q, $v) => $q->where('status', $v));
        $q->when($this->fv('reason'), fn ($q, $v) => $q->where('reason', $v));

        return $q;
    }

    public function nrSearchColumns(): array
    {
        return ['damage_no'];
    }
}
